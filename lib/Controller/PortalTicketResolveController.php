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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\VerifiesPortalAssertion;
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
class PortalTicketResolveController extends Controller {
	use VerifiesPortalAssertion;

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
	 * The portal audience that may resolve a request.
	 *
	 * @var array<int, string>
	 */
	private const AUDIENCES = ['client'];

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
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function resolve(): JSONResponse {
		$claims = $this->requirePortalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		$result = $this->resolved(clientId: (string)($claims[self::CLIENT_CLAIM] ?? ''), requestId: $this->requestIdParam());
		if ($result instanceof JSONResponse) {
			return $result;
		}

		return $this->answer(result: $result);
	}//end resolve()

	/**
	 * The request id the caller sent; empty when it sent none or not a string.
	 *
	 * @return string
	 */
	private function requestIdParam(): string {
		$sent = $this->request->getParam('request');
		if (is_string($sent) === false) {
			return '';
		}

		return trim($sent);
	}//end requestIdParam()

	/**
	 * Resolve the client's request; 503 when the resolution cannot run.
	 *
	 * @param string $clientId  The client from the portal claims.
	 * @param string $requestId The request.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function resolved(string $clientId, string $requestId): array|JSONResponse {
		try {
			return $this->resolution->resolve(clientId: $clientId, requestId: $requestId);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal request not resolved', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end resolved()

	/**
	 * The resolution's answer: the result, or its refusal status (a request that is not found is counted).
	 *
	 * @param array<string, mixed> $result The resolution.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $result): JSONResponse {
		$status = $result['status'];
		if (isset(self::REFUSALS[$status]) === false) {
			return new JSONResponse($result, Http::STATUS_OK);
		}

		if ($status === 'not_found') {
			$this->registerRejected();
		}

		return new JSONResponse(['error' => $status], self::REFUSALS[$status]);
	}//end answer()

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
