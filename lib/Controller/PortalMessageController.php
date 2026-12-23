<?php

/**
 * Pipelinq PortalMessageController.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\PortalAssertionGate;
use OCA\Pipelinq\Controller\Support\PortalUploads;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Portal\PortalMessages;
use OCA\Pipelinq\Service\Portal\PortalAnswer;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalMessageReply;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `replyToMessage`, portaliq's endpoint action on the client's own portal
 * message: the client comes only from the verified assertion, never from the
 * body; the files arrive multipart under `files`.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Most of the count is the
 *  OCP attribute and response classes a public portal endpoint carries; the
 *  collaborators are only the gate, the reply service and the logger.
 * @SuppressWarnings(PHPMD.StaticAccess) PortalUploads::listOf() is a stateless
 *  normaliser of the raw multipart array; there is nothing to inject.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
class PortalMessageController extends Controller {
	/**
	 * The portal audiences that may reply to a message.
	 *
	 * @var array<int, string>
	 */
	public const AUDIENCES = ['customer', 'client'];

	/**
	 * The multipart field the files arrive under (the action's `files.field`).
	 *
	 * @var string
	 */
	public const FILES_FIELD = 'files';

	/**
	 * Brute-force throttler action for rejected assertions and foreign messages.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'pipelinq_portal_message';

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The request.
	 * @param PortalAssertionGate $gate    Verifies portaliq's assertion and counts rejected calls.
	 * @param LoggerInterface     $logger  Logger.
	 * @param PortalMessageReply  $replies Writes the reply.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionGate $gate,
		private readonly LoggerInterface $logger,
		private readonly PortalMessageReply $replies,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Reply to the client's own portal message, with the files they added.
	 *
	 * @return JSONResponse 201 with the reply id; 401, 403, 404, 422, a file refusal, or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function reply(): JSONResponse {
		return $this->replyWith(
			target: 'message',
			write: fn (string $clientRef, PortalAnswer $answer): array => $this->replies->reply(
				clientRef: $clientRef,
				messageId: $answer->target,
				text: $answer->text,
				uploads: $answer->uploads
			)
		);
	}//end reply()

	/**
	 * Answer one of the client's own requests, with the files they added
	 * (board commonground/PtTickets "Bestand toevoegen").
	 *
	 * @return JSONResponse 201 with the answer id; 401, 403, 404, 422, a file refusal, or 503.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function replyToRequest(): JSONResponse {
		return $this->replyWith(
			target: 'request',
			write: fn (string $clientRef, PortalAnswer $answer): array => $this->replies->replyToRequest(clientRef: $clientRef, answer: $answer)
		);
	}//end replyToRequest()

	/**
	 * Check the caller and let `$write` store the posted answer.
	 *
	 * @param string                                       $target The parameter naming the ticket answered.
	 * @param callable(string, PortalAnswer): array<string, mixed> $write  Stores the answer.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	private function replyWith(string $target, callable $write): JSONResponse {
		$claims = $this->gate->claims(request: $this->request, audiences: self::AUDIENCES, throttle: self::THROTTLE_ACTION);
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		try {
			$result = $write((string)($claims[PortalMessages::CLIENT_CLAIM] ?? ''), $this->postedAnswer(target: $target));
		} catch (PortalException $refused) {
			return new JSONResponse(['error' => $refused->getErrorCode(), 'message' => $refused->getMessage()], $refused->getStatus());
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal message reply not saved', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->answer(result: $result);
	}//end replyWith()

	/**
	 * The answer as posted: the ticket in `$target`, the text (`text` for a
	 * message reply, the form's `description` for a request answer) and the
	 * uploads, one more than a reply may carry so the service refuses the excess.
	 *
	 * @param string $target The parameter naming the ticket answered.
	 *
	 * @return PortalAnswer
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	private function postedAnswer(string $target): PortalAnswer {
		$text = $this->param(name: 'text');
		if ($text === '') {
			$text = $this->param(name: 'description');
		}

		return new PortalAnswer(
			target: $this->param(name: $target),
			text: $text,
			uploads: PortalUploads::listOf(
				uploaded: $this->request->getUploadedFile(self::FILES_FIELD),
				keep: (PortalMessages::REPLY_MAX_FILES + 1)
			)
		);
	}//end postedAnswer()

	/**
	 * The response for the service's result: 201 when sent, 404 (counted)
	 * for a message that is not the client's, 422 otherwise.
	 *
	 * @param array<string, mixed> $result The service result.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $result): JSONResponse {
		$status = (string)($result['status'] ?? '');
		if ($status === 'sent') {
			return new JSONResponse($result, Http::STATUS_CREATED);
		}

		if ($status === 'not_found') {
			$this->gate->reject(request: $this->request, throttle: self::THROTTLE_ACTION);
			return new JSONResponse(['error' => $status], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['error' => $status], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end answer()

	/**
	 * A trimmed string parameter, '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 */
	private function param(string $name): string {
		$value = $this->request->getParam($name, '');
		if (is_string($value) === true) {
			return trim($value);
		}

		return '';
	}//end param()
}//end class
