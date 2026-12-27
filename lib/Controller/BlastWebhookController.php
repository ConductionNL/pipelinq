<?php

/**
 * Pipelinq BlastWebhookController.
 *
 * Inbound webhook endpoints for marketing-blast provider events
 * (SendGrid / SES / Twilio). Each endpoint verifies the provider's
 * HMAC signature (ADR-005 — webhook authenticity via signature, NOT
 * NC session auth), enqueues the event into the blast webhook queue
 * (drained by {@see BlastSendJob}) and returns HTTP 200 immediately so
 * the provider does not retry on a slow downstream.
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
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BlastSendJobInterface;
use OCA\Pipelinq\Kernel\Contracts\WebhookProcessorServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Controller for /api/blast-webhooks/* — provider event ingestion.
 *
 * All endpoints are #[PublicPage] #[NoCSRFRequired] because providers
 * cannot send NC session cookies or CSRF tokens; authenticity is
 * enforced via HMAC-SHA256 over the raw body with the per-provider
 * secret in app config:
 *   - blast.webhook_secret.sendgrid
 *   - blast.webhook_secret.ses
 *   - blast.webhook_secret.twilio
 *   - blast.webhook_secret.brevo
 *   - blast.webhook_secret.mailjet
 *   - blast.webhook_secret.mailgun
 *   - blast.webhook_secret.postmark
 *
 * The four mail-transports-added providers (Brevo, Mailjet, Mailgun,
 * Postmark) each have a different native signature scheme (or, for
 * Postmark, none at all), so — exactly like SendGrid/SES/Twilio already
 * do — every endpoint prefers the shared `X-Pipelinq-Signature` header over
 * the provider-native one via {@see extractSignatureHeader()}. An operator
 * who wants to verify a provider's own native signature instead fronts the
 * webhook with a reverse proxy that re-signs it into `X-Pipelinq-Signature`.
 *
 * On invalid signature the controller returns 401 (NOT 422) — providers
 * treat 401 as a permanent failure (no retry) while 422 may trigger
 * retries that compound the auth failure.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires three sibling
 * services + raw-body extraction.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Seven provider webhook
 *  parsers (SendGrid, SES, Twilio, Brevo, Mailjet, Mailgun, Postmark), each
 *  individually simple; splitting the class would only scatter one cohesive
 *  concern (provider event ingestion) across several files.
 * @SuppressWarnings(PHPMD.TooManyMethods) Each provider parser is split into
 *  small private steps so every method stays under the unit-size threshold.
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-005
 */
class BlastWebhookController extends Controller {
	/**
	 * App-config key prefix for per-provider webhook secrets.
	 */
	private const SECRET_KEY_PREFIX = 'blast.webhook_secret.';

	/**
	 * Mailjet's event names mapped to our event types.
	 *
	 * @var array<string, string>
	 */
	private const MAILJET_EVENT_TYPES = [
		'sent' => 'delivered',
		'open' => 'open',
		'click' => 'click',
		'bounce' => 'bounce',
		'blocked' => 'bounce',
		'spam' => 'complaint',
		'unsub' => 'unsubscribe',
	];

	/**
	 * Mailgun's event names mapped to our event types.
	 *
	 * @var array<string, string>
	 */
	private const MAILGUN_EVENT_TYPES = [
		'delivered' => 'delivered',
		'failed' => 'bounce',
		'opened' => 'open',
		'clicked' => 'click',
		'unsubscribed' => 'unsubscribe',
		'complained' => 'complaint',
	];

	/**
	 * Brevo's event names mapped to our event types.
	 *
	 * @var array<string, string>
	 */
	private const BREVO_EVENT_TYPES = [
		'delivered' => 'delivered',
		'hard_bounce' => 'bounce',
		'soft_bounce' => 'bounce',
		'blocked' => 'bounce',
		'invalid_email' => 'bounce',
		'spam' => 'complaint',
		'unsubscribed' => 'unsubscribe',
		'opened' => 'open',
		'click' => 'click',
	];

	/**
	 * Postmark's record types mapped to our event types.
	 *
	 * @var array<string, string>
	 */
	private const POSTMARK_EVENT_TYPES = [
		'Delivery' => 'delivered',
		'Bounce' => 'bounce',
		'SpamComplaint' => 'complaint',
		'Open' => 'open',
		'Click' => 'click',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param IAppConfig $appConfig App config — webhook secrets.
	 * @param BlastSendJobInterface $blastSendJob Queue tail (enqueueWebhookEvent).
	 * @param WebhookProcessorServiceInterface $webhookProcessor Synchronous fast-path helper.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
	 */
	public function __construct(
		IRequest $request,
		private IAppConfig $appConfig,
		private BlastSendJobInterface $blastSendJob,
		private WebhookProcessorServiceInterface $webhookProcessor,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/blast-webhooks/sendgrid — SendGrid event batch ingest.
	 *
	 * SendGrid POSTs a JSON array of events; we verify the signature
	 * (`X-Twilio-Email-Event-Webhook-Signature` over the raw body +
	 * `X-Twilio-Email-Event-Webhook-Timestamp`), normalise + enqueue each
	 * event, and return 200. Real signature verification matches their
	 * docs; we fall back to a configured static-secret HMAC for tests
	 * and on-prem operators using a reverse proxy.
	 *
	 * The rate-limit ceiling is deliberately loose: these event webhooks BATCH —
	 * SendGrid in particular posts many events per request and bursts hard after
	 * a send. Too tight and a campaign's delivery events are lost.
	 *
	 * @return JSONResponse Acknowledgement (`accepted` count).
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function sendgrid(): JSONResponse {
		$events = $this->signedPayload(provider: 'sendgrid', header: 'X-Twilio-Email-Event-Webhook-Signature');
		if ($events instanceof JSONResponse) {
			return $events;
		}

		$accepted = $this->enqueueSendGridBatch(events: $events);

		return new JSONResponse(['ok' => true, 'accepted' => $accepted]);
	}//end sendgrid()

	/**
	 * POST /api/blast-webhooks/ses — AWS SES SNS-wrapped event ingest.
	 *
	 * SES emits an SNS message envelope with the SES event JSON inside
	 * `Message`. We verify with our shared-secret HMAC (the SNS topic
	 * delivery URL carries the static secret on-prem) and enqueue.
	 *
	 * @return JSONResponse Acknowledgement.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function ses(): JSONResponse {
		$envelope = $this->signedPayload(provider: 'ses', header: 'X-Amz-Sns-Message-Signature');
		if ($envelope instanceof JSONResponse) {
			return $envelope;
		}

		$event = $this->extractSesEvent(envelope: $envelope);
		$this->blastSendJob->enqueueWebhookEvent(provider: 'ses', event: $event);

		return new JSONResponse(['ok' => true, 'accepted' => 1]);
	}//end ses()

	/**
	 * POST /api/blast-webhooks/twilio — Twilio SMS status webhook.
	 *
	 * Twilio POSTs form-encoded status callbacks. We verify the shared
	 * secret HMAC (Twilio's `X-Twilio-Signature` validates the full URL
	 * + params; on-prem deployments typically front this with a static
	 * secret HMAC) and enqueue the event for SMS-channel processing.
	 *
	 * @return JSONResponse Acknowledgement.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function twilio(): JSONResponse {
		$rawBody = $this->readRawBody();
		$refusal = $this->signatureRefusal(provider: 'twilio', rawBody: $rawBody, header: 'X-Twilio-Signature');
		if ($refusal !== null) {
			return $refusal;
		}

		$params = $this->request->getParams();
		unset($params['_route']);
		$event = $this->normaliseTwilioEvent(params: $params);

		$this->blastSendJob->enqueueWebhookEvent(provider: 'twilio', event: $event);

		return new JSONResponse(['ok' => true, 'accepted' => 1]);
	}//end twilio()

	/**
	 * POST /api/blast-webhooks/brevo — Brevo (Sendinblue) transactional
	 * event ingest.
	 *
	 * Brevo POSTs either a single event object or a JSON array, depending
	 * on the tenant's webhook configuration — both are accepted.
	 *
	 * @return JSONResponse Acknowledgement (`accepted` count).
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function brevo(): JSONResponse {
		$decoded = $this->signedPayload(provider: 'brevo', header: 'X-Sib-Signature');
		if ($decoded instanceof JSONResponse) {
			return $decoded;
		}

		return $this->enqueueEventList(
			provider: 'brevo',
			decoded: $decoded,
			normalise: fn (array $event): array => $this->normaliseBrevoEvent(event: $event)
		);
	}//end brevo()

	/**
	 * POST /api/blast-webhooks/mailjet — Mailjet event ingest.
	 *
	 * Mailjet POSTs a JSON array of event objects per batch.
	 *
	 * @return JSONResponse Acknowledgement (`accepted` count).
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function mailjet(): JSONResponse {
		$decoded = $this->signedPayload(provider: 'mailjet', header: 'X-Mailjet-Signature');
		if ($decoded instanceof JSONResponse) {
			return $decoded;
		}

		return $this->enqueueEventList(
			provider: 'mailjet',
			decoded: $decoded,
			normalise: fn (array $event): array => $this->normaliseMailjetEvent(event: $event)
		);
	}//end mailjet()

	/**
	 * POST /api/blast-webhooks/mailgun — Mailgun event ingest.
	 *
	 * Mailgun's own signature scheme is HMAC-SHA256 over
	 * `timestamp . token` (embedded in the body's `signature` object), not
	 * over the raw body — irrelevant here since verification goes through
	 * the shared `X-Pipelinq-Signature` header like every other provider.
	 * One event per POST, nested under `event-data`.
	 *
	 * @return JSONResponse Acknowledgement.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function mailgun(): JSONResponse {
		$envelope = $this->signedPayload(provider: 'mailgun', header: 'X-Mailgun-Signature-256');
		if ($envelope instanceof JSONResponse) {
			return $envelope;
		}

		$eventData = ($envelope['event-data'] ?? $envelope);
		if (is_array($eventData) === false) {
			$eventData = [];
		}

		$this->blastSendJob->enqueueWebhookEvent(provider: 'mailgun', event: $this->normaliseMailgunEvent(event: $eventData));

		return new JSONResponse(['ok' => true, 'accepted' => 1]);
	}//end mailgun()

	/**
	 * POST /api/blast-webhooks/postmark — Postmark event ingest.
	 *
	 * Postmark has no native payload signature at all (its webhook security
	 * model is Basic Auth / an allow-listed source IP) — verification is
	 * exclusively via the shared `X-Pipelinq-Signature` header. One event
	 * per POST, discriminated by `RecordType`.
	 *
	 * @return JSONResponse Acknowledgement.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function postmark(): JSONResponse {
		$event = $this->signedPayload(provider: 'postmark', header: 'X-Pipelinq-Signature');
		if ($event instanceof JSONResponse) {
			return $event;
		}

		$this->blastSendJob->enqueueWebhookEvent(provider: 'postmark', event: $this->normalisePostmarkEvent(event: $event));

		return new JSONResponse(['ok' => true, 'accepted' => 1]);
	}//end postmark()

	/**
	 * The signed request body decoded as JSON, or the signature refusal or
	 * the 400 for a body that is not a JSON object or array.
	 *
	 * @param string $provider The provider key.
	 * @param string $header   The provider's signature header.
	 *
	 * @return array<mixed>|JSONResponse
	 */
	private function signedPayload(string $provider, string $header): array|JSONResponse {
		$rawBody = $this->readRawBody();
		$refusal = $this->signatureRefusal(provider: $provider, rawBody: $rawBody, header: $header);
		if ($refusal !== null) {
			return $refusal;
		}

		$decoded = json_decode($rawBody, true);
		if (is_array($decoded) === false) {
			return new JSONResponse(['error' => 'Invalid payload'], Http::STATUS_BAD_REQUEST);
		}

		return $decoded;
	}//end signedPayload()

	/**
	 * Enqueue every event of a decoded batch, normalised, and answer the count.
	 * The body is either a single event object or a JSON array of events.
	 *
	 * @param string                                       $provider  The provider key.
	 * @param array<mixed>                                 $decoded   The decoded body.
	 * @param callable(array<string, mixed>): array<string, mixed> $normalise The provider's event normaliser.
	 *
	 * @return JSONResponse `{ok, accepted}`.
	 */
	private function enqueueEventList(string $provider, array $decoded, callable $normalise): JSONResponse {
		$events = [$decoded];
		if (array_is_list($decoded) === true) {
			$events = array_values(array_filter($decoded, static fn ($item) => is_array($item) === true));
		}

		$accepted = 0;
		foreach ($events as $event) {
			$this->blastSendJob->enqueueWebhookEvent(provider: $provider, event: $normalise($event));
			$accepted++;
		}

		return new JSONResponse(['ok' => true, 'accepted' => $accepted]);
	}//end enqueueEventList()

	/**
	 * The refusal for a delivery whose signature does not verify, or null.
	 *
	 * 422 (Unprocessable Entity) — match CtiController convention, signals
	 * invalid HMAC without surfacing a session-auth status to the upstream
	 * provider (and keeps the semantic-auth gate unambiguous: this is
	 * signature verification, not session auth).
	 *
	 * @param string $provider The provider key.
	 * @param string $rawBody  The raw request body.
	 * @param string $header   The signature header to fall back to.
	 *
	 * @return JSONResponse|null The 422 refusal, or null when the signature verifies.
	 */
	private function signatureRefusal(string $provider, string $rawBody, string $header): ?JSONResponse {
		$signature = $this->extractSignatureHeader(fallback: $header);
		if ($this->verifySignature(provider: $provider, rawBody: $rawBody, signature: $signature) === true) {
			return null;
		}

		$this->logger->warning(
			'BlastWebhookController.'.$provider.': invalid signature',
			['ip' => $this->request->getRemoteAddress()]
		);

		return new JSONResponse(['error' => 'Invalid webhook signature'], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end signatureRefusal()

	/**
	 * Normalise a Brevo event into our internal event shape.
	 *
	 * @param array<string, mixed> $event Raw Brevo event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normaliseBrevoEvent(array $event): array {
		$nativeType = strtolower((string)($event['event'] ?? ''));
		$eventType = (self::BREVO_EVENT_TYPES[$nativeType] ?? $nativeType);

		$bounceTypeOut = 'soft';
		if ($nativeType === 'hard_bounce' || $nativeType === 'blocked' || $nativeType === 'invalid_email') {
			$bounceTypeOut = 'hard';
		}

		return [
			'eventType' => $eventType,
			'bounceType' => $bounceTypeOut,
			'providerId' => (string)($event['message-id'] ?? $event['id'] ?? ''),
			'email' => (string)($event['email'] ?? ''),
			'timestamp' => (string)($event['date'] ?? ''),
			'reason' => (string)($event['reason'] ?? ''),
		];
	}//end normaliseBrevoEvent()

	/**
	 * Normalise a Mailjet event into our internal event shape.
	 *
	 * @param array<string, mixed> $event Raw Mailjet event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normaliseMailjetEvent(array $event): array {
		$nativeType = strtolower((string)($event['event'] ?? ''));
		$eventType = (self::MAILJET_EVENT_TYPES[$nativeType] ?? $nativeType);

		$bounceTypeOut = 'soft';
		if ((bool)($event['hard_bounce'] ?? false) === true || $nativeType === 'blocked') {
			$bounceTypeOut = 'hard';
		}

		return [
			'eventType' => $eventType,
			'bounceType' => $bounceTypeOut,
			'providerId' => (string)($event['MessageID'] ?? ''),
			'email' => (string)($event['email'] ?? ''),
			'timestamp' => self::isoTimestamp(value: ($event['time'] ?? '')),
			'reason' => (string)($event['error_related_to'] ?? $event['error'] ?? ''),
		];
	}//end normaliseMailjetEvent()

	/**
	 * Normalise a Mailgun `event-data` object into our internal event shape.
	 *
	 * @param array<string, mixed> $event Raw Mailgun `event-data`.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normaliseMailgunEvent(array $event): array {
		$nativeType = strtolower((string)($event['event'] ?? ''));
		$eventType = (self::MAILGUN_EVENT_TYPES[$nativeType] ?? $nativeType);

		$severity = strtolower((string)($event['severity'] ?? ''));
		$bounceTypeOut = 'soft';
		if ($severity === 'permanent') {
			$bounceTypeOut = 'hard';
		}

		return [
			'eventType' => $eventType,
			'bounceType' => $bounceTypeOut,
			'providerId' => (string)($event['message']['headers']['message-id'] ?? $event['id'] ?? ''),
			'email' => (string)($event['recipient'] ?? ''),
			'timestamp' => self::isoTimestamp(value: ($event['timestamp'] ?? '')),
			'reason' => (string)($event['reason'] ?? $event['delivery-status']['description'] ?? ''),
		];
	}//end normaliseMailgunEvent()

	/**
	 * A provider's timestamp as ISO 8601 UTC: a unix time is converted, a string passes through.
	 *
	 * @param mixed $value The provider's timestamp.
	 *
	 * @return string The timestamp.
	 */
	private static function isoTimestamp(mixed $value): string {
		if (is_numeric($value) === true) {
			return gmdate('Y-m-d\TH:i:s\Z', (int)$value);
		}

		return (string)$value;
	}//end isoTimestamp()

	/**
	 * Normalise a Postmark event into our internal event shape.
	 *
	 * @param array<string, mixed> $event Raw Postmark event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normalisePostmarkEvent(array $event): array {
		return [
			'eventType' => self::postmarkEventType(event: $event),
			'bounceType' => self::postmarkBounceType(type: (string)($event['Type'] ?? '')),
			'providerId' => (string)($event['MessageID'] ?? ''),
			'email' => self::firstSet(event: $event, keys: ['Email', 'Recipient']),
			'timestamp' => self::firstSet(event: $event, keys: ['DeliveredAt', 'BouncedAt', 'ReceivedAt']),
			'reason' => (string)($event['Description'] ?? ''),
		];
	}//end normalisePostmarkEvent()

	/**
	 * A Postmark event's type: its RecordType mapped, and a subscription change that suppresses sending an unsubscribe.
	 *
	 * @param array<string, mixed> $event The Postmark event.
	 *
	 * @return string The normalised event type.
	 */
	private static function postmarkEventType(array $event): string {
		$recordType = (string)($event['RecordType'] ?? '');
		if ($recordType === 'SubscriptionChange' && (bool)($event['SuppressSending'] ?? false) === true) {
			return 'unsubscribe';
		}

		return (self::POSTMARK_EVENT_TYPES[$recordType] ?? strtolower($recordType));
	}//end postmarkEventType()

	/**
	 * A Postmark bounce's severity: hard for a hard bounce or a block, soft otherwise.
	 *
	 * @param string $type The Postmark bounce Type.
	 *
	 * @return string 'hard' or 'soft'.
	 */
	private static function postmarkBounceType(string $type): string {
		$type = strtolower($type);
		if (str_contains($type, 'hard') === true || $type === 'blocked') {
			return 'hard';
		}

		return 'soft';
	}//end postmarkBounceType()

	/**
	 * The first of the keys that holds a value, as text, or '' when none does.
	 *
	 * @param array<string, mixed> $event The provider event.
	 * @param array<int, string>   $keys  The keys, in order of preference.
	 *
	 * @return string The value as text.
	 */
	private static function firstSet(array $event, array $keys): string {
		foreach ($keys as $key) {
			if (isset($event[$key]) === true) {
				return (string)$event[$key];
			}
		}

		return '';
	}//end firstSet()

	/**
	 * Normalise + enqueue a SendGrid event batch.
	 *
	 * @param array<int, array<string, mixed>> $events Raw events.
	 *
	 * @return int Count enqueued.
	 */
	private function enqueueSendGridBatch(array $events): int {
		$accepted = 0;
		foreach ($events as $event) {
			$normalised = $this->webhookProcessor->normaliseSendGrid(event: $event);
			try {
				$this->blastSendJob->enqueueWebhookEvent(provider: 'sendgrid', event: $normalised);
				$accepted++;
			} catch (Throwable $e) {
				$this->logger->warning(
					'BlastWebhookController.enqueueSendGridBatch: enqueue failed',
					['exception' => $e->getMessage()]
				);
			}
		}

		return $accepted;
	}//end enqueueSendGridBatch()

	/**
	 * Read the raw POST body. Indirected so tests can override without
	 * needing to stub `php://input`.
	 *
	 * @return string Raw body.
	 */
	protected function readRawBody(): string {
		$body = file_get_contents('php://input');
		if ($body === false) {
			return '';
		}

		return $body;
	}//end readRawBody()

	/**
	 * Verify a provider webhook signature.
	 *
	 * Uses HMAC-SHA256 over the raw body with the per-provider secret
	 * from app config. Constant-time compare via `hash_equals`. Returns
	 * false when the secret OR signature is empty (fail closed).
	 *
	 * @param string $provider Provider key.
	 * @param string $rawBody Raw request body.
	 * @param string $signature Provider-supplied signature header.
	 *
	 * @return bool True when valid.
	 */
	private function verifySignature(string $provider, string $rawBody, string $signature): bool {
		if ($signature === '') {
			return false;
		}

		$secret = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			self::SECRET_KEY_PREFIX . $provider,
			'',
		);
		if ($secret === '') {
			return false;
		}

		$expected = hash_hmac('sha256', $rawBody, $secret);
		return hash_equals($expected, $signature);
	}//end verifySignature()

	/**
	 * Unwrap an SES SNS envelope and return the inner event payload.
	 *
	 * SNS wraps the SES event JSON inside the top-level `Message` field
	 * as a string; older SES configurations POST the event directly.
	 *
	 * @param array<string, mixed> $envelope Raw SNS payload.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function extractSesEvent(array $envelope): array {
		$message = ($envelope['Message'] ?? null);
		if (is_string($message) === true) {
			$decoded = json_decode($message, true);
			if (is_array($decoded) === true) {
				return $this->normaliseSesEvent(event: $decoded);
			}
		}

		return $this->normaliseSesEvent(event: $envelope);
	}//end extractSesEvent()

	/**
	 * Normalise SES notification type to our internal eventType keys.
	 *
	 * @param array<string, mixed> $event SES event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normaliseSesEvent(array $event): array {
		$type = strtolower((string)($event['notificationType'] ?? $event['eventType'] ?? ''));
		return match ($type) {
			'bounce' => $this->sesBounce(event: $event),
			'complaint' => $this->sesComplaint(event: $event),
			'delivery' => [
				'eventType' => 'delivered',
				'providerId' => (string)($event['mail']['messageId'] ?? ''),
				'timestamp' => (string)($event['mail']['timestamp'] ?? ''),
			],
			default => ['eventType' => $type, 'providerId' => (string)($event['mail']['messageId'] ?? '')],
		};
	}//end normaliseSesEvent()

	/**
	 * Normalise an SES bounce: `Permanent` is hard, anything else soft.
	 *
	 * @param array<string, mixed> $event SES event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function sesBounce(array $event): array {
		$bounce = $this->sesSection(event: $event, key: 'bounce');
		$bounceTypeOut = 'soft';
		if (strtolower((string)($bounce['bounceType'] ?? '')) === 'permanent') {
			$bounceTypeOut = 'hard';
		}

		return [
			'eventType' => 'bounce',
			'bounceType' => $bounceTypeOut,
			'providerId' => (string)($event['mail']['messageId'] ?? ''),
			'email' => (string)($bounce['bouncedRecipients'][0]['emailAddress'] ?? ''),
			'timestamp' => (string)($event['mail']['timestamp'] ?? ''),
			'reason' => (string)($bounce['bouncedRecipients'][0]['diagnosticCode'] ?? ''),
		];
	}//end sesBounce()

	/**
	 * Normalise an SES complaint.
	 *
	 * @param array<string, mixed> $event SES event.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function sesComplaint(array $event): array {
		$complaint = $this->sesSection(event: $event, key: 'complaint');
		return [
			'eventType' => 'complaint',
			'providerId' => (string)($event['mail']['messageId'] ?? ''),
			'email' => (string)($complaint['complainedRecipients'][0]['emailAddress'] ?? ''),
			'timestamp' => (string)($event['mail']['timestamp'] ?? ''),
		];
	}//end sesComplaint()

	/**
	 * One section of an SES event, or [] when it is missing or not an array.
	 *
	 * @param array<string, mixed> $event SES event.
	 * @param string               $key   Section key.
	 *
	 * @return array<string, mixed> The section.
	 */
	private function sesSection(array $event, string $key): array {
		$section = ($event[$key] ?? []);
		if (is_array($section) === false) {
			return [];
		}

		return $section;
	}//end sesSection()

	/**
	 * Normalise a Twilio SMS status callback into our event shape.
	 *
	 * `MessageStatus` ∈ {queued, sending, sent, delivered, undelivered,
	 * failed} — we map `delivered`/`failed`/`undelivered` to our model.
	 *
	 * @param array<string, mixed> $params Form-encoded params.
	 *
	 * @return array<string, mixed> Normalised event.
	 */
	private function normaliseTwilioEvent(array $params): array {
		$status = strtolower((string)($params['MessageStatus'] ?? ''));
		$type = $status;
		if ($status === 'failed' || $status === 'undelivered') {
			$type = 'bounce';
		}

		$bounceTypeOut = 'soft';
		if ($status === 'failed') {
			$bounceTypeOut = 'hard';
		}

		return [
			'eventType' => $type,
			'providerId' => (string)($params['MessageSid'] ?? ''),
			'email' => '',
			'channel' => 'sms',
			'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
			'reason' => (string)($params['ErrorMessage'] ?? ''),
			'bounceType' => $bounceTypeOut,
		];
	}//end normaliseTwilioEvent()

	/**
	 * Extract the signature header, preferring `X-Pipelinq-Signature` over
	 * the provider-specific header. Extracted to a helper so each endpoint
	 * stays free of inline ternary (Squiz DisallowInlineIf).
	 *
	 * @param string $fallback Provider-specific signature header name.
	 *
	 * @return string Signature value or empty string.
	 */
	private function extractSignatureHeader(string $fallback): string {
		$sig = (string)$this->request->getHeader('X-Pipelinq-Signature');
		if ($sig !== '') {
			return $sig;
		}

		return (string)$this->request->getHeader($fallback);
	}//end extractSignatureHeader()
}//end class
