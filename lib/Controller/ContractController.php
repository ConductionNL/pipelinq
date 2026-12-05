<?php

/**
 * Pipelinq ContractController.
 *
 * Exposes ONLY the app-logic operations that plain OpenRegister CRUD cannot do
 * (ADR-022): guarded lifecycle transitions, contract numbering, successor
 * drafting, and recurring-revenue metrics. Plain contract reads/writes go
 * through OpenRegister directly via the frontend `useObjectStore`.
 *
 * Every mutating endpoint loads the target contract, verifies the caller is the
 * owner or an admin/sales-group member (per-object authorization — no IDOR,
 * ADR-005 Rule 3), then applies the guarded transition.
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
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-lifecycle-management
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContractFiguresServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContractServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RecurringRevenueServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Contract lifecycle + recurring-revenue controller.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-lifecycle-management
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The contract endpoints: lifecycle, revenue, figures and per-object access.
 */
class ContractController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ContractServiceInterface $contractService Contract lifecycle service.
	 * @param RecurringRevenueServiceInterface $revenueService Recurring-revenue service.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param ObjectOwnerAccessPolicy $accessPolicy Per-object owner authorization.
	 * @param ContainerInterface $container The DI container.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ContractFiguresServiceInterface $figuresService Reads a contract's figures.
	 */
	public function __construct(
		IRequest $request,
		private ContractServiceInterface $contractService,
		private RecurringRevenueServiceInterface $revenueService,
		private CrmPrivilegeCheck $privilege,
		private ObjectOwnerAccessPolicy $accessPolicy,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private ContractFiguresServiceInterface $figuresService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Create a contract with an auto-generated unique contractNumber.
	 *
	 * The created contract is owned by the supplied ownerId, defaulting to the
	 * current user. Any authenticated user may create a contract they own.
	 *
	 * @return JSONResponse The created contract or an error.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-lifecycle-management
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		// This controller already authorises per object via
		// $this->accessPolicy->mayAccess() — but create() has no object yet to
		// own, so that check has nothing to test and the method was reachable
		// by any authenticated account. Creating a contract is a CRM
		// capability; the privileged-group half of the same policy is the
		// question that CAN be asked before the object exists.
		$refusal = $this->privilege->refusalAsMessage();
		if ($refusal !== null) {
			return $refusal;
		}

		$uid = $this->privilege->actingUserId();

		$body = $this->request->getParams();
		unset($body['_route']);

		if (trim((string)($body['title'] ?? '')) === '' || trim((string)($body['clientRef'] ?? '')) === '') {
			return new JSONResponse(['message' => 'title and clientRef are required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->saveNewContract(body: $body, uid: $uid);
	}//end create()

	/**
	 * Number, default and save a new contract.
	 *
	 * @param array<string,mixed> $body The validated request body.
	 * @param string              $uid  The acting user.
	 *
	 * @return JSONResponse The created contract or an error.
	 */
	private function saveNewContract(array $body, string $uid): JSONResponse {
		$existing = $this->contractService->loadAll();
		$body['contractNumber'] = $this->contractService->generateContractNumber($existing);
		$body = $this->withContractDefaults(body: $body, uid: $uid);

		$saved = $this->contractService->save($body, null);
		if ($saved === null) {
			return new JSONResponse(['message' => 'Failed to save contract'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($saved, Http::STATUS_CREATED);
	}//end saveNewContract()

	/**
	 * Default the owner to the acting user and the status to draft.
	 *
	 * @param array<string,mixed> $body The request body.
	 * @param string              $uid  The acting user.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/contract-renewal-tracking/spec.md#requirement-a-won-lead-can-be-turned-into-a-numbered-contract
	 */
	private function withContractDefaults(array $body, string $uid): array {
		if (trim((string)($body['ownerId'] ?? '')) === '') {
			$body['ownerId'] = $uid;
		}

		if (trim((string)($body['status'] ?? '')) === '') {
			$body['status'] = 'draft';
		}

		return $this->withTermDefaults(body: $body);
	}//end withContractDefaults()

	/**
	 * Default what a contract made from a won lead does not carry: it starts
	 * today, and its value per interval is the lead's value.
	 *
	 * @param array<string,mixed> $body The request body.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/contract-renewal-tracking/spec.md#requirement-a-won-lead-can-be-turned-into-a-numbered-contract
	 */
	private function withTermDefaults(array $body): array {
		if (trim((string)($body['startDate'] ?? '')) === '') {
			$body['startDate'] = (new DateTimeImmutable('today'))->format('Y-m-d');
		}

		if (isset($body['valuePerInterval']) === false && is_numeric($body['value'] ?? null) === true) {
			$body['valuePerInterval'] = $body['value'];
		}

		return $body;
	}//end withTermDefaults()

	/**
	 * Apply a guarded lifecycle transition to a contract.
	 *
	 * Loads the contract by id, authorizes the caller (owner or privileged
	 * group — no IDOR), validates the transition through ContractService, and
	 * persists it. A won renewal (`renewed`) drafts a successor contract.
	 *
	 * Deprecated: the salesContract schema declares these moves in its
	 * lifecycle, which OpenRegister lists and runs as object actions. This
	 * route stays until the successor draft on `renewed` runs from the
	 * lifecycle as well; it answers with a Deprecation header meanwhile.
	 *
	 * @param string $id The contract UUID.
	 *
	 * @return JSONResponse The updated contract or an error.
	 *
	 * @deprecated Use the salesContract lifecycle through OpenRegister's object actions.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-lifecycle-management
	 */
	#[NoAdminRequired]
	public function transition(string $id): JSONResponse {
		$response = $this->runTransition(id: $id);
		$response->addHeader('Deprecation', 'true');

		return $response;
	}//end transition()

	/**
	 * The transition itself, behind the deprecated route.
	 *
	 * @param string $id The contract UUID.
	 *
	 * @return JSONResponse The updated contract or an error.
	 */
	private function runTransition(string $id): JSONResponse {
		$uid = $this->privilege->actingUserId();
		if ($uid === '') {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$contract = $this->loadContract(id: $id);
		if ($contract === null) {
			return new JSONResponse(['message' => 'Contract not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->isAuthorized(uid: $uid, contract: $contract) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $this->applyTransition(id: $id, contract: $contract);
	}//end runTransition()

	/**
	 * Validate and persist the requested transition on an authorised contract.
	 *
	 * @param string              $id       The contract UUID.
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return JSONResponse The updated contract or an error.
	 */
	private function applyTransition(string $id, array $contract): JSONResponse {
		$newStatus = (string)$this->request->getParam('status', '');
		$reason = (string)$this->request->getParam('cancellationReason', '');

		if ($reason !== '') {
			$contract['cancellationReason'] = $reason;
		}

		try {
			$this->contractService->assertTransitionAllowed($contract, $newStatus, false);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $this->saveTransition(id: $id, contract: $contract, newStatus: $newStatus);
	}//end applyTransition()

	/**
	 * Save the new status; a won renewal also drafts the successor.
	 *
	 * @param string              $id        The contract UUID.
	 * @param array<string,mixed> $contract  The contract.
	 * @param string              $newStatus The allowed new status.
	 *
	 * @return JSONResponse The updated contract or an error.
	 */
	private function saveTransition(string $id, array $contract, string $newStatus): JSONResponse {
		$contract['status'] = $newStatus;
		$saved = $this->contractService->save($contract, $id);
		if ($saved === null) {
			return new JSONResponse(['message' => 'Failed to save contract'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		// A manually-applied `renewed` transition also drafts the successor.
		if ($newStatus === 'renewed') {
			$successor = $this->contractService->buildSuccessorDraft($saved);
			$this->contractService->save($successor, null);
		}

		return new JSONResponse($saved);
	}//end saveTransition()

	/**
	 * The figures a contract's page shows: monthly and annual value, the
	 * notice date, the days to the end and this year's invoicing.
	 *
	 * @param string $id The contract UUID.
	 *
	 * @return JSONResponse The figures.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-a-contract-page-reads-its-figures
	 */
	#[NoAdminRequired]
	public function figures(string $id): JSONResponse {
		$uid = $this->privilege->actingUserId();
		if ($uid === '') {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$contract = $this->loadContract(id: $id);
		if ($contract === null) {
			return new JSONResponse(['message' => 'Contract not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->isAuthorized(uid: $uid, contract: $contract) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(
			$this->figuresService->figures(contract: $contract, today: new DateTimeImmutable('today'))
		);
	}//end figures()

	/**
	 * Recurring-revenue summary (MRR/ARR + counts) for dashboard widgets.
	 *
	 * @return JSONResponse The summary.
	 *
	 * @no-admin-idor-exempt returns tenant-wide aggregate metrics only (MRR/ARR/counts);
	 *                       takes no caller-supplied object id, exposes no per-object data.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-recurring-revenue-roll-up
	 */
	#[NoAdminRequired]
	public function summary(): JSONResponse {
		// Revenue across the whole contract book — no object selector, so
		// there is nothing to own and the only question is whether this caller
		// may see company-wide figures at all.
		$refusal = $this->privilege->refusalAsMessage();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse($this->revenueService->getSummary());
	}//end summary()

	/**
	 * Renewal metrics (rate + churned MRR) for a period.
	 *
	 * @return JSONResponse The renewal metrics.
	 *
	 * @no-admin-idor-exempt returns tenant-wide period aggregates only (renewal rate /
	 *                       churned MRR); takes a date range, not an object id.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-recurring-revenue-roll-up
	 */
	#[NoAdminRequired]
	public function renewalMetrics(): JSONResponse {
		// Same shape as summary(): an instance-wide aggregate with no object
		// selector, so isPrivileged is the only question that can be asked.
		$refusal = $this->privilege->refusalAsMessage();
		if ($refusal !== null) {
			return $refusal;
		}

		$from = (string)$this->request->getParam('from', date('Y-m-d', strtotime('-3 months')));
		$to = (string)$this->request->getParam('to', date('Y-m-d'));

		$contracts = $this->contractService->loadAll();
		return new JSONResponse($this->revenueService->computeRenewalMetrics($contracts, $from, $to));
	}//end renewalMetrics()

	/**
	 * Load a contract object by UUID via OpenRegister.
	 *
	 * @param string $id The UUID.
	 *
	 * @return array<string,mixed>|null The contract, or null when absent/unconfigured.
	 */
	private function loadContract(string $id): ?array {
		[$registerId, $schemaId] = $this->contractService->getRegisterAndSchema();
		if ($registerId === '' || $schemaId === '') {
			return null;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			// Named arguments are load-bearing: ObjectService::find()'s second and
			// third parameters are `?array $_extend` and `bool $files`, so the
			// positional form passed the register id into $_extend and raised a
			// TypeError that the catch below swallowed into a 404 — for the owner
			// as well as for a stranger. See #801.
			$object = $objectService->find(id: $id, options: new ObjectFindOptions(register: $registerId, schema: $schemaId));
			return $this->contractPayload(object: $object);
		} catch (Throwable $e) {
			$this->logger->warning('ContractController: loadContract failed', ['error' => $e->getMessage()]);
			return null;
		}//end try
	}//end loadContract()

	/**
	 * The found contract as an array, or null when nothing was found.
	 *
	 * @param mixed $object The find() answer.
	 *
	 * @return array<string,mixed>|null
	 */
	private function contractPayload(mixed $object): array|null {
		if ($object === null) {
			return null;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return (array)$object;
	}//end contractPayload()

	/**
	 * Per-object authorization: the caller must own the contract or belong to a
	 * privileged group (admin/sales). Prevents IDOR on the transition endpoint.
	 *
	 * @param string $uid The caller user ID.
	 * @param array<string,mixed> $contract The target contract.
	 *
	 * @return bool True when the caller may mutate this contract.
	 */
	private function isAuthorized(string $uid, array $contract): bool {
		return $this->accessPolicy->mayAccess(uid: $uid, object: $contract, ownerField: 'ownerId');
	}//end isAuthorized()
}//end class
