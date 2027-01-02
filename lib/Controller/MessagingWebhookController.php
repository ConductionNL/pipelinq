<?php

/**
 * Pipelinq MessagingWebhookController.
 *
 * Inbound webhook surface for WhatsApp (Meta) and SMS (Twilio,
 * MessageBird, CM.com). Each endpoint forwards the raw body +
 * signature header to the appropriate adapter, which verifies the
 * provider HMAC before persisting anything. Signature failure
 * returns 400 BAD_REQUEST per the pipelinq Hydra gate.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SmsAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\WhatsAppAdapterInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Controller for /api/messaging-webhooks/{provider}.
 *
 * Endpoints are `#[PublicPage]` + `#[NoCSRFRequired]` because
 * external providers cannot present an NC session or CSRF token;
 * authenticity is enforced by HMAC signature verification inside
 * the adapter.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-005
 */
class MessagingWebhookController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param WhatsAppAdapterInterface $whatsAppAdapter WhatsApp adapter.
	 * @param SmsAdapterInterface $smsAdapter SMS adapter.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function __construct(
		IRequest $request,
		private WhatsAppAdapterInterface $whatsAppAdapter,
		private SmsAdapterInterface $smsAdapter,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/messaging-webhooks/whatsapp/{providerId}.
	 *
	 * The AnonRateLimit below sizes inbound message + delivery-status webhooks.
	 * A conversation burst is normal traffic here, not abuse.
	 *
	 * @param string $providerId channelProvider UUID.
	 *
	 * @return JSONResponse Outcome.
	 *
	 * Inbound message + delivery-status webhooks. The rate-limit ceiling is
	 * generous because a conversation burst is normal traffic here, not abuse.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function whatsapp(string $providerId): JSONResponse {
		$rawBody = $this->readRawBody();
		$signature = (string)$this->request->getHeader('X-Hub-Signature-256');

		try {
			$result = $this->whatsAppAdapter->handleInboundWebhook(
				rawBody: $rawBody,
				signature: $signature,
				providerId: $providerId,
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'MessagingWebhookController.whatsapp: processing failed',
				['providerId' => $providerId, 'exception' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'processingFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $this->respondForResult(result: $result);
	}//end whatsapp()

	/**
	 * POST /api/messaging-webhooks/sms/{providerId}.
	 *
	 * @param string $providerId channelProvider UUID.
	 *
	 * @return JSONResponse Outcome.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function sms(string $providerId): JSONResponse {
		$rawBody = $this->readRawBody();
		try {
			$result = $this->smsAdapter->handleInboundWebhook(
				rawBody: $rawBody,
				signature: $this->smsSignature(),
				providerId: $providerId,
			);
		} catch (Throwable $e) {
			return $this->processingFailed(providerId: $providerId, failure: $e);
		}

		return $this->respondForResult(result: $result);
	}//end sms()

	/**
	 * The signature header the SMS provider sent: Twilio, MessageBird or CM, in that order.
	 *
	 * @return string The signature, '' when none of the headers is present.
	 */
	private function smsSignature(): string {
		foreach (['X-Twilio-Signature', 'messagebird-signature', 'X-Cmcom-Signature'] as $header) {
			$signature = (string)$this->request->getHeader($header);
			if ($signature !== '') {
				return $signature;
			}
		}

		return '';
	}//end smsSignature()

	/**
	 * Log a failed inbound SMS and answer it.
	 *
	 * @param string    $providerId The provider the webhook came from.
	 * @param Throwable $failure    What went wrong.
	 *
	 * @return JSONResponse The 500 answer.
	 */
	private function processingFailed(string $providerId, Throwable $failure): JSONResponse {
		$this->logger->warning(
			'MessagingWebhookController.sms: processing failed',
			['providerId' => $providerId, 'exception' => $failure->getMessage()]
		);
		return new JSONResponse(['error' => 'processingFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end processingFailed()

	/**
	 * Translate an adapter result into an HTTP response.
	 *
	 * - `received` → 200 OK.
	 * - `invalidSignature` → 400 BAD_REQUEST (pipelinq Hydra gate
	 *   for webhook signature failures).
	 * - `serviceUnavailable` → 503, no messaging service account.
	 * - everything else → 422 UNPROCESSABLE_ENTITY.
	 *
	 * @param array<string, mixed> $result Adapter result.
	 *
	 * @return JSONResponse Response.
	 */
	private function respondForResult(array $result): JSONResponse {
		$status = (string)($result['status'] ?? '');
		if ($status === 'received') {
			return new JSONResponse($result, Http::STATUS_OK);
		}

		if ($status === 'invalidSignature') {
			return new JSONResponse(['error' => 'invalidSignature'], Http::STATUS_BAD_REQUEST);
		}

		if ($status === 'serviceUnavailable') {
			// No usable messaging service account: nothing was written, and
			// the provider retries. The reason stays in the log.
			return new JSONResponse(['error' => 'serviceUnavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($result, Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end respondForResult()

	/**
	 * Read the raw request body (Stream → string).
	 *
	 * @return string Raw body or empty.
	 */
	private function readRawBody(): string {
		$body = file_get_contents('php://input');
		if ($body === false) {
			return '';
		}

		return $body;
	}//end readRawBody()
}//end class
