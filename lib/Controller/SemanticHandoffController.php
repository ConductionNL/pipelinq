<?php

/**
 * Pipelinq SemanticHandoffController.
 *
 * HTTP surface for pipelinq's emit side of the ADR-051 semantic-object-handoff
 * chains: convert a request into a case (`ns#Case`) and send an active contract
 * to invoicing (`ns#Invoice`). Both are kind-addressed — the target app is
 * resolved by OpenRegister from the declared `x-openregister-handoff` entry, so
 * no procest/shillinq literal appears here. When no installed app implements the
 * kind the action is unavailable (the frontend hides it and the endpoint refuses
 * cleanly). A failed handoff never mutates the source object.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SemanticHandoffServiceInterface;
use OCA\Pipelinq\Middleware\CrmPrivileged;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Request→Case and Contract→Invoice emit endpoints.
 *
 * Endpoints (all NoAdminRequired):
 *   GET  /api/handoff/request/{id}/availability
 *   POST /api/handoff/request/{id}/convert-to-case
 *   GET  /api/handoff/contract/{id}/availability
 *   POST /api/handoff/contract/{id}/send-to-invoicing
 *
 * ⚠️ There is no per-object "register-RBAC guard" behind these routes — an
 * earlier version of this docblock claimed one and there never was one. A
 * schema that declares no `authorization` block makes OpenRegister's
 * PermissionHandler grant every action to every authenticated user, so the
 * controller is the only layer. The two contract routes therefore authorize
 * explicitly against the contract's `ownerId` via {@see ObjectOwnerAccessPolicy}.
 * The two request routes cannot: the `ticket` schema declares no owner field,
 * so who may act on someone else's ticket is an open product decision (#801).
 *
 * Since unify-ticket-supertype a request is a `ticket` carrying
 * `ticketType: request` — the request endpoints read and write the unified
 * ticket schema (resolved via {@see TicketService}) and refuse any ticket of
 * another subtype. Contracts keep their own `contract` schema.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thin HTTP facade over the
 *  handoff service + the OR object surface.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
 */
class SemanticHandoffController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request        HTTP request.
	 * @param SemanticHandoffServiceInterface $handoffService Whether an implementer of a kind is installed.
	 * @param SemanticHandover                $handover       Converts a request, sends a contract to invoicing.
	 * @param IAppConfig                      $appConfig      App config (case type source, portal name).
	 * @param IUserSession                    $userSession    The session, for the acting user.
	 */
	public function __construct(
		IRequest $request,
		private SemanticHandoffServiceInterface $handoffService,
		private SemanticHandover $handover,
		private IAppConfig $appConfig,
		private IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether the "Convert to case" action is available for a request.
	 *
	 * @param string $id Request UUID.
	 *
	 * @return JSONResponse {available, status, canConvert, caseReference}.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
	 */
	#[NoAdminRequired]
	#[CrmPrivileged(unauthenticated: ['status' => 'unauthorized'], forbidden: ['status' => 'forbidden'])]
	public function requestAvailability(string $id = ''): JSONResponse {
		$request = $this->requestOrRefusal(id: $id);
		if ($request instanceof JSONResponse) {
			return $request;
		}

		return new JSONResponse($this->availability(request: $request));
	}//end requestAvailability()

	/**
	 * The request ticket, or the refusal that answers for it.
	 *
	 * This controller authorises per object further down via
	 * accessPolicy->mayAccess(); the request entry points reach the handoff
	 * surface before any object is resolved, so the privileged-group half of the
	 * same policy is the check available here.
	 *
	 * @param string $id The request ticket id.
	 *
	 * @return array<string, mixed>|JSONResponse The ticket, or a 401, 403 or 404.
	 */
	private function requestOrRefusal(string $id): array|JSONResponse {
		$request = $this->handover->loadRequestTicket(id: $id);
		if ($request === null) {
			return new JSONResponse(['status' => 'not-found'], Http::STATUS_NOT_FOUND);
		}

		return $request;
	}//end requestOrRefusal()

	/**
	 * The acting user and the contract they may act on, or the refusal that answers for it.
	 *
	 * Authorizes BEFORE any status gate: a stranger must not be able to
	 * distinguish "not yours" from "not active" on someone else's contract.
	 *
	 * @param string $id The contract id.
	 *
	 * @return array{uid: string, contract: array<string, mixed>}|JSONResponse The actor and contract, or a 401, 403 or 404.
	 */
	private function contractActorOrRefusal(string $id): array|JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($uid === '') {
			return new JSONResponse(['status' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$contract = $this->handover->loadContract(id: $id);
		if ($contract === null) {
			return new JSONResponse(['status' => 'not-found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->handover->mayActOnContract(uid: $uid, contract: $contract) === false) {
			return new JSONResponse(['status' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return ['uid' => $uid, 'contract' => $contract];
	}//end contractActorOrRefusal()

	/**
	 * Whether a request can become a case, and where the case types and the portal name come from.
	 *
	 * @param array<string, mixed> $request The request ticket.
	 *
	 * @return array<string, mixed>
	 */
	private function availability(array $request): array {
		$available = $this->handoffService->hasImplementer(kindUri: SemanticHandover::KIND_CASE);
		$status = (string)($request['status'] ?? '');

		return [
			'available' => $available,
			'status' => $status,
			'canConvert' => ($available === true && $status === 'in_progress'),
			'caseReference' => (string)($request['caseReference'] ?? ''),
			'caseTypeSource' => $this->caseTypeSource(),
			'portalName' => $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'portal_name', default: ''),
		];
	}//end availability()

	/**
	 * The register and schema the case types are read from.
	 *
	 * @return array{register: string, schema: string}
	 */
	private function caseTypeSource(): array {
		return [
			'register' => $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'handoff_case_type_register', default: 'dossiq'),
			'schema' => $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'handoff_case_type_schema', default: 'caseType'),
		];
	}//end caseTypeSource()

	/**
	 * Convert an in-progress request ticket into a case via OR's handoff engine.
	 *
	 * Body params: `caseType` (optional case-type UUID, carried to the case
	 * through the handoff mapping), `keepOpen` (true keeps the request's
	 * status; by default it becomes `converted`) and `informCustomer` (true
	 * answers the customer on the portal with the case number and, once
	 * known, who handles it).
	 *
	 * @param string $id Request-ticket UUID.
	 *
	 * @return JSONResponse The conversion outcome.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 * @spec openspec/specs/request-management/spec.md#requirement-converting-can-tell-the-customer-the-case-number
	 */
	#[NoAdminRequired]
	#[CrmPrivileged(unauthenticated: ['status' => 'unauthorized'], forbidden: ['status' => 'forbidden'])]
	public function convertRequestToCase(string $id = ''): JSONResponse {
		$request = $this->requestOrRefusal(id: $id);
		if ($request instanceof JSONResponse) {
			return $request;
		}

		$result = $this->handover->convert(
			id: $id,
			conversion: [
				'request' => $request,
				'caseType' => (string)$this->request->getParam('caseType', ''),
				'keepOpen' => filter_var($this->request->getParam('keepOpen', false), FILTER_VALIDATE_BOOLEAN),
				'informCustomer' => filter_var($this->request->getParam('informCustomer', false), FILTER_VALIDATE_BOOLEAN),
			]
		);

		return $this->deprecated(
			response: new JSONResponse($result['body'], $result['status']),
			successor: 'ticket/' . rawurlencode($id) . '/actions/convert-to-case'
		);
	}//end convertRequestToCase()

	/**
	 * Whether the "Send to invoicing" action is available for a contract.
	 *
	 * @param string $id Contract UUID.
	 *
	 * @return JSONResponse {available, status, canSend}.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
	 */
	#[NoAdminRequired]
	public function contractAvailability(string $id = ''): JSONResponse {
		$actor = $this->contractActorOrRefusal(id: $id);
		if ($actor instanceof JSONResponse) {
			return $actor;
		}

		['uid' => $uid, 'contract' => $contract] = $actor;

		$available = $this->handoffService->hasImplementer(kindUri: SemanticHandover::KIND_INVOICE);
		$status = (string)($contract['status'] ?? '');

		return new JSONResponse(
			[
				'available' => $available,
				'status' => $status,
				'canSend' => ($available === true && in_array($status, SemanticHandover::INVOICEABLE_STATUSES, true) === true),
			]
		);
	}//end contractAvailability()

	/**
	 * Send an active contract to the invoice implementer via OR's engine.
	 *
	 * @param string $id Contract UUID.
	 *
	 * @return JSONResponse The handoff outcome.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
	 */
	#[NoAdminRequired]
	public function sendContractToInvoicing(string $id = ''): JSONResponse {
		$actor = $this->contractActorOrRefusal(id: $id);
		if ($actor instanceof JSONResponse) {
			return $actor;
		}

		['uid' => $uid, 'contract' => $contract] = $actor;

		$result = $this->handover->invoice(id: $id, uid: $uid, contract: $contract);

		return $this->deprecated(
			response: new JSONResponse($result['body'], $result['status']),
			successor: $this->handover->contractSchema() . '/' . rawurlencode($id) . '/actions/send-to-invoicing'
		);
	}//end sendContractToInvoicing()

	/**
	 * Mark a hand-over route deprecated: the declared action runs the same hand-over.
	 *
	 * @param JSONResponse $response  The route's answer.
	 * @param string       $successor `<schema>/<id>/actions/<key>` under OpenRegister's pipelinq objects.
	 *
	 * @return JSONResponse
	 */
	private function deprecated(JSONResponse $response, string $successor): JSONResponse {
		$response->addHeader('Deprecation', '@1796428800');
		$response->addHeader('Link', '</index.php/apps/openregister/api/objects/pipelinq/' . $successor . '>; rel="successor-version"');

		return $response;
	}//end deprecated()
}//end class
