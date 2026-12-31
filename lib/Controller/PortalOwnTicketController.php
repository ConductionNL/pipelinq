<?php

/**
 * The client portal's endpoints that act on an organisation's own request:
 * resolve it, approve it.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\PortalOwnTicketAction;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Portal\PortalTicketApproval;
use OCA\Pipelinq\Service\Portal\PortalTicketResolution;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * `POST /api/portal/requests/resolve`: an organisation's contact marks one of
 * its own open requests as resolved (board conduction/PtTicket "Zet op opgelost").
 * `POST /api/portal/requests/approve`: an organisation's contact approves one
 * of its own requests that waits for it (board commonground/PtTickets "Akkoord geven").
 *
 * Public pages like every portal endpoint: PortalOwnTicketAction proves the
 * caller by portaliq's signed assertion and checks the request is theirs.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
class PortalOwnTicketController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request    The request.
	 * @param PortalOwnTicketAction  $action     Proves the caller and answers for the step.
	 * @param PortalTicketResolution $resolution Resolves the request.
	 * @param PortalTicketApproval   $approval   Approves the request.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalOwnTicketAction $action,
		private readonly PortalTicketResolution $resolution,
		private readonly PortalTicketApproval $approval,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Resolve the request named by `request` for the asserted organisation.
	 *
	 * @return JSONResponse 200 resolved; 401 without a valid assertion; 403 for
	 *                      another audience; 404 not the caller's; 409 not open; 503 on failure.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: PortalOwnTicketAction::THROTTLE_RESOLVE)]
	public function resolve(): JSONResponse {
		return $this->action->run(
			action: 'resolve',
			step: fn (string $clientId, string $requestId): array => $this->resolution->resolve(clientId: $clientId, requestId: $requestId)
		);
	}//end resolve()

	/**
	 * Approve the request named by `request` for the asserted organisation.
	 *
	 * @return JSONResponse 200 approved; 401 without a valid assertion; 403 for
	 *                      another audience; 404 not the caller's; 409 not waiting; 503 on failure.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: PortalOwnTicketAction::THROTTLE_APPROVE)]
	public function approve(): JSONResponse {
		return $this->action->run(
			action: 'approve',
			step: fn (string $clientId, string $requestId, string $subjectRef): array => $this->approval
				->withSubject(subjectRef: $subjectRef)
				->approve(clientId: $clientId, requestId: $requestId)
		);
	}//end approve()
}//end class
