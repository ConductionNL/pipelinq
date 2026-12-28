<?php

/**
 * Pipelinq EndpointOwnTicketAction.
 *
 * Runs one step on an organisation's own request for a client-portal endpoint:
 * the portal assertion first, then the step, then its answer.
 *
 * @category Util
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The caller is proven by portaliq's signed assertion, and the request named
 * by `request` must carry the caller's `clientId`. A request that is not the
 * caller's counts for the action's brute-force throttle.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
final class EndpointOwnTicketAction {

	/**
	 * The claim that names the caller's organisation.
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientId';

	/**
	 * The assertion claim with the portal subject reference of the signed-in account.
	 */
	public const SUBJECT_CLAIM = 'sub';

	/**
	 * The brute-force action name of resolving.
	 *
	 * @var string
	 */
	public const THROTTLE_RESOLVE = 'pipelinq_portal_request_resolve';

	/**
	 * The brute-force action name of approving.
	 *
	 * @var string
	 */
	public const THROTTLE_APPROVE = 'pipelinq_portal_request_approve';

	/**
	 * Per action: its brute-force action name and the log line when its step throws.
	 *
	 * @var array<string, array{throttle: string, failure: string}>
	 */
	private const ACTIONS = [
		'resolve' => ['throttle' => self::THROTTLE_RESOLVE, 'failure' => 'Pipelinq: portal request not resolved'],
		'approve' => ['throttle' => self::THROTTLE_APPROVE, 'failure' => 'Pipelinq: portal request not approved'],
	];

	/**
	 * The portal audience that may act on a request.
	 *
	 * @var list<string>
	 */
	private const AUDIENCES = ['client'];

	/**
	 * The step's refusals and their HTTP status.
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
	 * @param IRequest                         $request   The request.
	 * @param PortalAssertionVerifierInterface $verifier  Verifies portaliq's assertion.
	 * @param IThrottler                       $throttler Brute-force throttle.
	 * @param LoggerInterface                  $logger    Logger.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Take the action's step for the asserted organisation's request named by `request`.
	 *
	 * @param string                                          $action `resolve` or `approve`.
	 * @param callable(string, string, string): array<string, mixed> $step   Gets the client id, the request id and the
	 *                                                                 portal subject reference; answers with a `status`.
	 *
	 * @return JSONResponse The step's result; 401 without a valid assertion; 403 for another
	 *                      audience; 404 not the caller's; 409 not open; 503 on failure.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function run(string $action, callable $step): JSONResponse {
		$throttle = self::ACTIONS[$action]['throttle'];
		$gate     = new EndpointAssertionGate(verifier: $this->verifier, throttler: $this->throttler);
		$claims   = $gate->claims(request: $this->request, audiences: self::AUDIENCES, throttle: $throttle);
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		try {
			$result = $step((string)($claims[self::CLIENT_CLAIM] ?? ''), $this->requestedId(), (string)($claims[self::SUBJECT_CLAIM] ?? ''));
		} catch (Throwable $e) {
			$this->logger->warning(self::ACTIONS[$action]['failure'], ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->answer(result: $result, throttle: $throttle);
	}//end run()

	/**
	 * The request id the caller sent, trimmed; empty when none.
	 *
	 * @return string
	 */
	private function requestedId(): string {
		$sent = $this->request->getParam('request');
		if (is_string($sent) === false) {
			return '';
		}

		return trim($sent);
	}//end requestedId()

	/**
	 * The response for the step's result.
	 *
	 * @param array<string, mixed> $result   The step's result.
	 * @param string               $throttle The brute-force action name.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $result, string $throttle): JSONResponse {
		$status = $result['status'];
		if (isset(self::REFUSALS[$status]) === false) {
			return new JSONResponse($result, Http::STATUS_OK);
		}

		if ($status === 'not_found') {
			$this->registerRejected(throttle: $throttle);
		}

		return new JSONResponse(['error' => $status], self::REFUSALS[$status]);
	}//end answer()

	/**
	 * Count a rejected attempt for the brute-force throttle.
	 *
	 * @param string $throttle The brute-force action name.
	 *
	 * @return void
	 */
	private function registerRejected(string $throttle): void {
		try {
			$this->throttler->registerAttempt(action: $throttle, ip: (string)$this->request->getRemoteAddress());
		} catch (Throwable) {
			// Throttling is best effort.
		}
	}//end registerRejected()
}//end class
