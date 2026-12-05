<?php

/**
 * The customer portal's quote acceptance endpoint.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Portal\PortalQuoteAcceptance;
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
 * `acceptQuote`, portaliq's endpoint action on the client's own quote: the
 * subject and the client come only from the verified assertion, never from
 * the body.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
class PortalQuoteController extends Controller {
	/**
	 * The portal audience that may accept a quote.
	 *
	 * @var array<int, string>
	 */
	public const AUDIENCES = ['customer', 'client'];

	/**
	 * The claim portaliq signs the client reference into (the action's `scopeClaim`).
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientRef';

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
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request    The request.
	 * @param PortalAssertionVerifierInterface $verifier   Verifies portaliq's assertion.
	 * @param PortalQuoteAcceptance            $acceptance Writes the acceptance.
	 * @param IThrottler                       $throttler  Counts rejected calls.
	 * @param LoggerInterface                  $logger     Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalQuoteAcceptance $acceptance,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Accept the client's own sent quote: the typed name and every statement ticked.
	 *
	 * @return JSONResponse 200 with the quote id and moment; 401, 403, 404, 409, 422 or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function accept(): JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			$this->registerRejected();
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if (in_array((string)($claims['audience'] ?? ''), self::AUDIENCES, true) === false) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		try {
			$result = $this->acceptance->accept(
				clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
				quoteId: $this->text(name: 'quote'),
				name: $this->text(name: 'acceptedName'),
				ticked: $this->ticked()
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal quote acceptance not saved', ['reason' => $e->getMessage()]);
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
	}//end accept()

	/**
	 * The statement fields the client ticked: a true or 'true' answer.
	 *
	 * @return array<int, string>
	 */
	private function ticked(): array {
		$ticked = [];
		foreach (array_keys(PortalQuotes::STATEMENTS) as $field) {
			$value = $this->request->getParam($field);
			if ($value === true || $value === 'true') {
				$ticked[] = $field;
			}
		}

		return $ticked;
	}//end ticked()

	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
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
