<?php

/**
 * The customer portal's contract signing endpoints.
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
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\VerifiesPortalAssertion;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\PortalContractSignature;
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
 * `signContract` and `refuseContract`, portaliq's endpoint actions on the
 * client's own contract: the client comes only from the verified assertion,
 * never from the body. Portaliq has already checked the person is an
 * administrator of the organisation.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
class PortalContractController extends Controller {
	use VerifiesPortalAssertion;

	/**
	 * The portal audience that may sign a contract.
	 *
	 * @var array<int, string>
	 */
	public const AUDIENCES = ['customer', 'client'];

	/**
	 * The claim portaliq signs the client reference into (the actions' `scopeClaim`).
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientId';

	/**
	 * Brute-force throttler action for rejected assertions and foreign contracts.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'pipelinq_portal_contract';

	/**
	 * The HTTP status of each refusal.
	 *
	 * @var array<string, int>
	 */
	private const REFUSALS = [
		'not_found' => Http::STATUS_NOT_FOUND,
		'not_open' => Http::STATUS_CONFLICT,
		'incomplete' => Http::STATUS_UNPROCESSABLE_ENTITY,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request   The request.
	 * @param PortalAssertionVerifierInterface $verifier  Verifies portaliq's assertion.
	 * @param PortalContractSignature          $signature Writes the signature or the refusal.
	 * @param IThrottler                       $throttler Counts rejected calls.
	 * @param LoggerInterface                  $logger    Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalContractSignature $signature,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Sign the client's own contract that waits for it.
	 *
	 * @return JSONResponse 200 with the contract id and moment; 401, 403, 404, 409, 422 or 503.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function sign(): JSONResponse {
		$claims = $this->requirePortalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		$confirmed = $this->request->getParam('confirmed');
		return $this->answer(
			write: fn (): array => $this->signature->sign(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				contractId: $this->text(name: 'contract'),
				name: $this->text(name: 'signedName'),
				confirmed: ($confirmed === true || $confirmed === 'true')
			)
		);
	}//end sign()

	/**
	 * Refuse the client's own contract that waits for it, with a reason.
	 *
	 * @return JSONResponse 200 with the contract id and moment; 401, 403, 404, 409, 422 or 503.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function refuse(): JSONResponse {
		$claims = $this->requirePortalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		return $this->answer(
			write: fn (): array => $this->signature->refuse(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				contractId: $this->text(name: 'contract'),
				reason: $this->text(name: 'refusalReason')
			)
		);
	}//end refuse()

	/**
	 * Run the write and translate its status: a refusal to its HTTP status
	 * (a foreign contract counted by the throttler), a failure to 503.
	 *
	 * @param callable(): array<string, mixed> $write The write.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $write): JSONResponse {
		try {
			$result = $write();
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal contract signature not saved', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$status = (string)($result['status'] ?? '');
		if (isset(self::REFUSALS[$status]) === true) {
			if ($status === 'not_found') {
				$this->registerRejected();
			}

			return new JSONResponse(['error' => $status], self::REFUSALS[$status]);
		}

		return new JSONResponse($result, Http::STATUS_OK);
	}//end answer()

	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string
	 */
	private function text(string $name): string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * Count a rejected call for brute-force protection.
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
