<?php

/**
 * Pipelinq EndpointMessageController.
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

use OCA\Pipelinq\Controller\Support\EndpointAssertionGate;
use OCA\Pipelinq\Controller\Support\EndpointUploads;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Portal\PortalMessages;
use OCA\Pipelinq\Service\Endpoint\EndpointAnswer;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageReply;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageStart;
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
 * @SuppressWarnings(PHPMD.StaticAccess) EndpointUploads::listOf() is a stateless
 *  normaliser of the raw multipart array; there is nothing to inject.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
class EndpointMessageController extends Controller {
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
	 * @param EndpointAssertionGate $gate    Verifies portaliq's assertion and counts rejected calls.
	 * @param LoggerInterface     $logger  Logger.
	 * @param EndpointMessageReply  $replies Writes the reply.
	 * @param EndpointMessageStart  $starts  Writes a new message.
	 */
	public function __construct(
		IRequest $request,
		private readonly EndpointAssertionGate $gate,
		private readonly LoggerInterface $logger,
		private readonly EndpointMessageReply $replies,
		private readonly EndpointMessageStart $starts,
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
		return $this->forClient(
			write: fn (string $clientRef, array $uploads): array => $this->replies->reply(
				clientRef: $clientRef,
				answer: new EndpointAnswer(target: $this->param(name: 'message'), text: $this->param(name: 'text'), uploads: $uploads)
			),
			failure: 'Pipelinq: portal message reply not saved'
		);
	}//end reply()

	/**
	 * Answer one of the client's own requests, with the files they added
	 * (board commonground/PtTickets "Bestand toevoegen"). The request comes in
	 * `request`, the answer in the action form's `description`.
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
		return $this->forClient(
			write: fn (string $clientRef, array $uploads): array => $this->replies->replyToRequest(
				clientRef: $clientRef,
				answer: new EndpointAnswer(target: $this->param(name: 'request'), text: $this->param(name: 'description'), uploads: $uploads)
			),
			failure: 'Pipelinq: portal request answer not saved'
		);
	}//end replyToRequest()

	/**
	 * Start a conversation for the client, with the files they added
	 * (board conduction/PtMessages "Nieuw bericht").
	 *
	 * @return JSONResponse 201 with the message id; 401, 403, 404, 422, a file refusal, or 503.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function send(): JSONResponse {
		return $this->forClient(
			write: fn (string $clientRef, array $uploads): array => $this->starts->start(
				clientRef: $clientRef,
				message: ['subject' => $this->param(name: 'subject'), 'text' => $this->param(name: 'text'), 'uploads' => $uploads]
			),
			failure: 'Pipelinq: portal message not saved'
		);
	}//end send()

	/**
	 * Verify portaliq's assertion, collect the uploads and run one write for
	 * the client it names, answering its result.
	 *
	 * @param callable(string, array<int, array<string, mixed>>): array<string, mixed> $write   The write.
	 * @param string                                                                $failure What to log when it fails.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	private function forClient(callable $write, string $failure): JSONResponse {
		$claims = $this->gate->claims(request: $this->request, audiences: self::AUDIENCES, throttle: self::THROTTLE_ACTION);
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		try {
			$result = $write((string)($claims[PortalMessages::CLIENT_CLAIM] ?? ''), $this->uploads());
		} catch (PortalException $refused) {
			return new JSONResponse(['error' => $refused->getErrorCode(), 'message' => $refused->getMessage()], $refused->getStatus());
		} catch (Throwable $e) {
			$this->logger->warning($failure, ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->answer(result: $result);
	}//end forClient()

	/**
	 * The uploaded files as a list. One more than a message may carry is
	 * kept, so the service refuses the excess.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	private function uploads(): array {
		return EndpointUploads::listOf(
			uploaded: $this->request->getUploadedFile(self::FILES_FIELD),
			keep: (PortalMessages::REPLY_MAX_FILES + 1)
		);
	}//end uploads()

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
