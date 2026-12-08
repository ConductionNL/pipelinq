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

use OCA\Pipelinq\Kernel\AppIdentity;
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
	 * @param IRequest          $request   The request.
	 * @param SlaTerm           $terms     The term a new ticket of a kind gets.
	 * @param CrmPrivilegeCheck $privilege Only CRM staff ask.
	 * @param LoggerInterface   $logger    Logger.
	 */
	public function __construct(
		IRequest $request,
		private SlaTerm $terms,
		private CrmPrivilegeCheck $privilege,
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

		try {
			return new JSONResponse(['term' => $this->terms->termFor(ticketType: (string)$this->request->getParam('type', ''))]);
		} catch (Throwable $e) {
			$this->logger->error('SlaTermController: term failed', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'termFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end term()
}//end class
