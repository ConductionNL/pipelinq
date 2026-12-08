<?php

/**
 * Pipelinq SlaTermController.
 *
 * Tells New request the answer term a new ticket of a kind gets, before it
 * is saved: the SLA policy that would match and when its answer would be
 * due (board PqNewRequest, "De termijn volgt uit de soort").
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Sla\SlaTerm;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GET /api/sla/term?type=request: the term a new ticket of that kind gets.
 *
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
class SlaTermController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request   The request.
	 * @param SlaEngineServiceInterface $engine    Resolves the policy and its deadlines.
	 * @param CrmPrivilegeCheck         $privilege Only CRM staff ask.
	 * @param SlaTerm                   $terms     Which kind is tracked and which target is the term.
	 * @param LoggerInterface           $logger    Logger.
	 */
	public function __construct(
		IRequest $request,
		private SlaEngineServiceInterface $engine,
		private CrmPrivilegeCheck $privilege,
		private SlaTerm $terms,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The term a new ticket of the asked kind gets now: `{term: {policy,
	 * kind, duration, calendar, dueAt}}`, or `{term: null}` when the kind is
	 * not SLA-tracked or no policy matches.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
	 */
	#[NoAdminRequired]
	public function term(): JSONResponse {
		$refusal = $this->privilege->refusalWith(['error' => 'notAuthenticated'], ['error' => 'forbidden']);
		if ($refusal !== null) {
			return $refusal;
		}

		$slaType = $this->terms->slaTypeOf(ticketType: (string)$this->request->getParam('type', ''));
		if ($slaType === null) {
			return new JSONResponse(['term' => null]);
		}

		try {
			$policy = $this->engine->resolvePolicyForObject($slaType, '', []);
			if ($policy === null) {
				return new JSONResponse(['term' => null]);
			}

			$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('now', new DateTimeZone('UTC')));
			return new JSONResponse(['term' => $this->terms->termOf(policy: $policy, targets: (array)($status['targets'] ?? []))]);
		} catch (Throwable $e) {
			$this->logger->error('SlaTermController: term failed', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'termFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end term()
}//end class
