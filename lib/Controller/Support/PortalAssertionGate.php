<?php

/**
 * Pipelinq PortalAssertionGate.
 *
 * The verified portal claims of an endpoint action portaliq forwards, or the
 * refusal to answer.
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
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Throwable;

/**
 * Verifies portaliq's assertion on a forwarded endpoint action and counts a
 * rejected call: 401 for a missing or forged assertion (counted), 403 for an
 * audience the action is not for.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
final class PortalAssertionGate {
	/**
	 * Constructor.
	 *
	 * @param PortalAssertionVerifierInterface $verifier  Verifies portaliq's assertion.
	 * @param IThrottler                       $throttler Counts rejected calls.
	 */
	public function __construct(
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly IThrottler $throttler,
	) {
	}//end __construct()

	/**
	 * The verified claims, or the refusal to answer.
	 *
	 * @param IRequest           $request   The forwarded request.
	 * @param array<int, string> $audiences The audiences the action is for.
	 * @param string             $throttle  The brute-force throttler action.
	 *
	 * @return array<string, mixed>|JSONResponse
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function claims(IRequest $request, array $audiences, string $throttle): array|JSONResponse {
		$claims = $this->verifier->verify((string)$request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			$this->reject(request: $request, throttle: $throttle);
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if (in_array((string)($claims['audience'] ?? ''), $audiences, true) === false) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $claims;
	}//end claims()

	/**
	 * Count a rejected call; throttling is best effort.
	 *
	 * @param IRequest $request  The forwarded request.
	 * @param string   $throttle The brute-force throttler action.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function reject(IRequest $request, string $throttle): void {
		try {
			$this->throttler->registerAttempt(action: $throttle, ip: (string)$request->getRemoteAddress());
		} catch (Throwable) {
			// Throttling is best effort: the refusal stands either way.
		}
	}//end reject()
}//end class
