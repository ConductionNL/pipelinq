<?php

/**
 * The client portal's endpoint that resolves an organisation's own request.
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
 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\PortalTicketResolution;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `POST /api/portal/requests/resolve`: an organisation's contact marks one of
 * its own open requests as resolved (board conduction/PtTicket "Zet op opgelost").
 *
 * Public page like every portal endpoint: the caller is proven by portaliq's
 * signed assertion, and the request must carry the caller's `clientId`.
 *
 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
class PortalTicketResolveController extends Controller {

	/**
	 * The claim that names the caller's organisation.
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientId';

	/**
	 * The brute-force action name.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'pipelinq_portal_request_resolve';

	/**
	 * Refusals and their status codes.
	 *
	 * @var array<string, int>
	 */
	private const REFUSALS = [
		'not_found' => Http::STATUS_NOT_FOUND,
		'not_open' => Http::STATUS_CONFLICT,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request    The request.
	 * @param PortalAssertionVerifierInterface $verifier   Verifies portaliq's assertion.
	 * @param PortalTicketResolution           $resolution Resolves the request.
	 * @param IThrottler                       $throttler  Brute-force throttle.
	 * @param LoggerInterface                  $logger     Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalTicketResolution $resolution,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Resolve the request named by `request` for the asserted organisation.
	 *
	 * @return JSONResponse 200 resolved; 401 without a valid assertion; 403 for
	 *                      another audience; 404 not the caller's; 409 not open; 503 on failure.
	 *
	 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function resolve(): JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			$this->registerRejected();
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ((string)($claims['audience'] ?? '') !== 'client') {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$requestId = '';
		$sent      = $this->request->getParam('request');
		if (is_string($sent) === true) {
			$requestId = trim($sent);
		}

		try {
			$result = $this->resolution->resolve(
				clientId: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				requestId: $requestId
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal request not resolved', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$status = $result['status'];
		if (isset(self::REFUSALS[$status]) === true) {
			if ($status === 'not_found') {
				$this->registerRejected();
			}

			return new JSONResponse(['error' => $status], self::REFUSALS[$status]);
		}

		return new JSONResponse($result, Http::STATUS_OK);
	}//end resolve()

	/**
	 * Count a rejected attempt for the brute-force throttle.
	 *
	 * @return void
	 */
	private function registerRejected(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: (string)$this->request->getRemoteAddress());
		} catch (Throwable) {
			// Throttling is best effort.
		}
	}//end registerRejected()
}//end class
