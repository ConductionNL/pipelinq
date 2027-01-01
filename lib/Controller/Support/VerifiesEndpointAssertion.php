<?php

/**
 * Pipelinq VerifiesEndpointAssertion.
 *
 * The verified claims of portaliq's assertion on a portal endpoint action.
 *
 * @category Controller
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Shared opening of the portal endpoint actions: portaliq's assertion,
 * verified through EndpointAssertionGate with the host's AUDIENCES and
 * THROTTLE_ACTION constants.
 *
 * @property-read \OCP\IRequest                                                 $request
 * @property-read \OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface $verifier
 * @property-read \OCP\Security\Bruteforce\IThrottler                           $throttler
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
trait VerifiesEndpointAssertion {
	/**
	 * The verified claims, or the refusal: 401 (counted by the brute-force
	 * throttler) without a valid assertion, 403 for another audience.
	 *
	 * @return array<string, mixed>|JSONResponse The claims, or the refusal.
	 */
	private function requirePortalClaims(): array|JSONResponse {
		$gate = new EndpointAssertionGate(verifier: $this->verifier, throttler: $this->throttler);
		return $gate->claims(request: $this->request, audiences: self::AUDIENCES, throttle: self::THROTTLE_ACTION);
	}//end requirePortalClaims()

	/**
	 * Count a rejected call with the brute-force throttler; a throttler that fails never fails the call.
	 *
	 * @return void
	 */
	private function registerRejectedPortalCall(): void {
		$gate = new EndpointAssertionGate(verifier: $this->verifier, throttler: $this->throttler);
		$gate->reject(request: $this->request, throttle: self::THROTTLE_ACTION);
	}//end registerRejectedPortalCall()
}//end trait
