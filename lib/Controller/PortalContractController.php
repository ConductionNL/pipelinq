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

use OCA\Pipelinq\Controller\Support\AnswersPortalWrite;
use OCA\Pipelinq\Controller\Support\VerifiesEndpointAssertion;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\PortalContractAnswer;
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

/**
 * `signContract` and `refuseContract`, portaliq's endpoint actions on the
 * client's own contract: the client comes only from the verified assertion,
 * never from the body. Portaliq has already checked the person is an
 * administrator of the organisation.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
class PortalContractController extends Controller {
	use VerifiesEndpointAssertion;
	use AnswersPortalWrite;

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
	 * The assertion claim holding the client role portaliq checked, and the only role that may sign or refuse.
	 */
	public const ROLE_CLAIM = 'clientRole';

	private const ADMINISTRATOR = 'administrator';

	/**
	 * Brute-force throttler action for rejected assertions and foreign contracts.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'pipelinq_portal_contract';

	/**
	 * The log line when the signature or the refusal is not saved.
	 *
	 * @var string
	 */
	private const FAILURE = 'Pipelinq: portal contract signature not saved';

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
	 * The verified claims of an administrator's assertion, else the refusal.
	 *
	 * Portaliq already asks the role before it forwards; the receiver asks again, so a valid assertion
	 * for another contact of the organisation never signs or refuses a contract.
	 *
	 * @return array<string, mixed>|JSONResponse The claims, or the 401/403 answer.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function requireAdministrator(): array|JSONResponse {
		$claims = $this->requirePortalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		if ((string)($claims[self::ROLE_CLAIM] ?? '') !== self::ADMINISTRATOR) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $claims;
	}//end requireAdministrator()

	/**
	 * The client's answer the request carries: the client only from the
	 * verified claims, the contract, the words in the named field and the
	 * signing confirmation.
	 *
	 * @param array<string, mixed> $claims    The verified claims.
	 * @param string               $textField The field with the signer's name or the reason.
	 *
	 * @return PortalContractAnswer
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function answerFor(array $claims, string $textField): PortalContractAnswer {
		$confirmed = $this->request->getParam('confirmed');
		return new PortalContractAnswer(
			clientRef: (string)($claims[self::CLIENT_CLAIM] ?? ''),
			contractId: $this->text(name: 'contract'),
			text: $this->text(name: $textField),
			confirmed: ($confirmed === true || $confirmed === 'true'),
			subjectRef: (string)($claims['sub'] ?? '')
		);
	}//end answerFor()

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
		$claims = $this->requireAdministrator();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		$answer = $this->answerFor(claims: $claims, textField: 'signedName');
		return $this->answer(write: fn (): array => $this->signature->sign(answer: $answer), failure: self::FAILURE);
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
		$claims = $this->requireAdministrator();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		$answer = $this->answerFor(claims: $claims, textField: 'refusalReason');
		return $this->answer(write: fn (): array => $this->signature->refuse(answer: $answer), failure: self::FAILURE);
	}//end refuse()
}//end class
