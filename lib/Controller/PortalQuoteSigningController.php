<?php

/**
 * The portal's signing contract on the client's own quote.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\VerifiesPortalAssertion;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\PortalQuoteSigning;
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
 * `sign`, `decline` and `viewDocument`, portaliq's endpoint actions on the
 * client's own quote (board conduction/PtContractSign). The subject and the
 * client come only from the verified assertion, never from the body.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */
class PortalQuoteSigningController extends Controller {
	use VerifiesPortalAssertion;
	use \OCA\Pipelinq\Service\Support\PortalQuoteTicks;

	/**
	 * The portal audience that signs a quote in the sign dialog.
	 *
	 * @var array<int, string>
	 */
	public const AUDIENCES = ['client'];

	/**
	 * The claim portaliq signs the client reference into (the actions' `scopeClaim`).
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientId';

	/**
	 * Brute-force throttler action for rejected assertions and foreign quotes.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'pipelinq_portal_quote';

	/**
	 * The HTTP status of each refusal.
	 *
	 * @var array<string, int>
	 */
	private const REFUSALS = [
		'not_found' => Http::STATUS_NOT_FOUND,
		'not_open' => Http::STATUS_CONFLICT,
		'incomplete' => Http::STATUS_UNPROCESSABLE_ENTITY,
		'no_document' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request   The request.
	 * @param PortalAssertionVerifierInterface $verifier  Verifies portaliq's assertion.
	 * @param PortalQuoteSigning               $signing   Signs, declines and reads the quote.
	 * @param IThrottler                       $throttler Counts rejected calls.
	 * @param LoggerInterface                  $logger    Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalQuoteSigning $signing,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Sign the client's own sent quote with the consent ticked; the signed quote is the contract.
	 *
	 * @return JSONResponse 200 with the quote id and moment; 401, 403, 404, 409, 422 or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function sign(): JSONResponse {
		$consent = $this->request->getParam('consent');
		return $this->answer(
			act: fn (array $claims): array => $this->signing->sign(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				quoteId: $this->text(name: 'quote'),
				subject: (string)($claims['sub'] ?? ''),
				consent: ($consent === true || $consent === 'true')
			)
		);
	}//end sign()

	/**
	 * Decline the client's own sent quote with a reason.
	 *
	 * @return JSONResponse 200 with the quote id and moment; 401, 403, 404, 409, 422 or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function decline(): JSONResponse {
		return $this->answer(
			act: fn (array $claims): array => $this->signing->decline(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				quoteId: $this->text(name: 'quote'),
				reason: $this->text(name: 'reason')
			)
		);
	}//end decline()

	/**
	 * The client's own quote as its PDF, to read in the sign dialog.
	 *
	 * @return JSONResponse 200 with documentName, mimeType and contentBase64; 401, 403, 404 or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function document(): JSONResponse {
		return $this->answer(
			act: fn (array $claims): array => $this->signing->document(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				quoteId: $this->text(name: 'quote')
			)
		);
	}//end document()

	/**
	 * Verify the assertion, run the act and map its status to the answer.
	 *
	 * @param callable(array<string, mixed>): array<string, string> $act The act on the verified claims.
	 *
	 * @return JSONResponse The act's result, or the refusal.
	 */
	private function answer(callable $act): JSONResponse {
		$claims = $this->requirePortalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		try {
			return $this->respond(result: $act($claims));
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal quote signing not saved', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end answer()

	/**
	 * The act's result as the answer: 200, or the refusal its status names.
	 *
	 * A quote that is not the caller's counts as a rejected call for the throttler.
	 *
	 * @param array<string, string> $result The act's result.
	 *
	 * @return JSONResponse The answer.
	 */
	private function respond(array $result): JSONResponse {
		$status = (string)($result['status'] ?? '');
		if (isset(self::REFUSALS[$status]) === false) {
			return new JSONResponse($result, Http::STATUS_OK);
		}

		if ($status === 'not_found') {
			$this->registerRejected();
		}

		return new JSONResponse(['error' => $status], self::REFUSALS[$status]);
	}//end respond()
}//end class
