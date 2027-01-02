<?php

/**
 * Pipelinq BerichtenboxService.
 *
 * Core message lifecycle orchestration for the Burgerportaal /
 * MijnOverheid Berichtenbox bridge. Owns the state machine
 * queued → (sent | fallback-emailed | failed | opted-out) → read
 * and the inbound reply handler that turns a Logius reply into a
 * new Contactmoment on the parent zaak.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
 * @spec openspec/specs/berichtenbox/spec.md#REQ-MAILBOX-003
 * @spec openspec/specs/berichtenbox/spec.md#REQ-FALLBACK-004
 * @spec openspec/specs/berichtenbox/spec.md#REQ-RECEIPT-005
 * @spec openspec/specs/berichtenbox/spec.md#REQ-INBOUND-006
 * @spec openspec/specs/berichtenbox/spec.md#REQ-RETRY-012
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Berichtenbox\CaseStatusMessage;
use OCA\Pipelinq\Service\Berichtenbox\MessageOptions;
use OCA\Pipelinq\Util\OptionalPayloadToArray;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;

/**
 * Berichtenbox message lifecycle service.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Orchestration root — by
 *  design ties together every collaborator (resolver, connector, logger,
 *  template renderer, fallback sender). Splitting would just shuffle
 *  coupling between two halves of a state machine.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class is the state
 *  machine for the bridge; the requirement count drives the method count.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     The state machine spans the
 *  full outbound/inbound/fallback/retry lifecycle; splitting would just shuffle
 *  the transitions across files.
 * @SuppressWarnings(PHPMD.TooManyMethods)           The transitions are small
 *  private steps so every method stays under the unit-size threshold.
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
 */
class BerichtenboxService implements BerichtenboxServiceInterface {
	use \OCA\Pipelinq\Service\Support\BerichtenboxFiveDayFallback;
	use \OCA\Pipelinq\Service\Support\BerichtenboxShred;
	use \OCA\Pipelinq\Service\Support\BerichtenboxMessageLookup;
	use \OCA\Pipelinq\Service\Support\BerichtenboxPersistence;
	use \OCA\Pipelinq\Service\Support\BerichtenboxReplyLinking;
	use OptionalPayloadToArray;

	/**
	 * Maximum dispatch retry attempts (REQ-RETRY-012).
	 *
	 * @var int
	 */
	public const MAX_RETRIES = 5;

	/**
	 * Exponential-backoff delays (seconds) per retry (REQ-RETRY-012).
	 *
	 * @var array<int, int>
	 */
	public const RETRY_BACKOFF_SECONDS = [60, 300, 900, 3600, 14400];

	/**
	 * The fallback reason, by whether the burger opted out: no-mailbox (0) or opted-out (1).
	 *
	 * @var list<string>
	 */
	private const FALLBACK_REASON = ['no-mailbox', 'opted-out'];

	/**
	 * Default tenant id when none is configured.
	 *
	 * @var string
	 */
	public const DEFAULT_TENANT_ID = 'default';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig App config.
	 * @param EncryptionService $encryption Encryption helper.
	 * @param TemplateRenderer $templateRenderer Template renderer.
	 * @param MailboxResolver $mailboxResolver Mailbox resolver.
	 * @param LogiusConnector $logius Logius API wrapper.
	 * @param EmailFallbackSender $emailFallback Email fallback sender.
	 * @param DeliveryAuditLogger $auditLogger Audit logger.
	 * @param DutchHolidayCalendar $holidayCalendar Working-day helper.
	 * @param TicketServiceInterface $ticketService Resolver for the unified ticket schema.
	 * @param LoggerInterface $logger NC logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Orchestration root wires every
	 *  bridge collaborator via constructor injection; a parameter object would only
	 *  hide the DI graph.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly EncryptionService $encryption,
		private readonly TemplateRenderer $templateRenderer,
		private readonly MailboxResolver $mailboxResolver,
		private readonly LogiusConnector $logius,
		private readonly EmailFallbackSender $emailFallback,
		private readonly DeliveryAuditLogger $auditLogger,
		private readonly DutchHolidayCalendar $holidayCalendar,
		private readonly TicketServiceInterface $ticketService,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Queue an outbound message for a zaak status transition.
	 *
	 * @param CaseStatusMessage $message The case, its contact moment, the new status and the BSN.
	 * @param MessageOptions    $options An explicit template, extra variables and attachments.
	 *
	 * @return array The persisted BerichtenboxMessage object.
	 *
	 * @throws RuntimeException On validation / persistence failure.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	#[Override]
	public function queueOutboundMessage(CaseStatusMessage $message, MessageOptions $options = new MessageOptions()): array {
		$tenantId  = $this->resolveTenantId();
		$template  = $this->templateFor(message: $message, options: $options);
		$variables = $this->messageVariables(message: $message, options: $options);

		[$template, $rendered] = $this->renderOrFallback(template: $template, variables: $variables);
		$messageUuid = $variables['messageId'];
		$bsnHash     = $this->encryption->hashBsn($message->bsn, $tenantId);

		$saved = $this->saveMessage(
			payload: $this->queuedPayload(
				message: $message,
				fields: [
					'rendered' => $rendered + ['templateId' => (string)($template['id'] ?? $template['uuid'] ?? 'inline')],
					'ids' => ['uuid' => $messageUuid, 'tenantId' => $tenantId, 'bsnHash' => $bsnHash],
					'attachments' => $options->attachments,
				],
			)
		);
		$this->auditLogger->logQueued(
			messageId: $messageUuid,
			payloadHash: $this->auditLogger->hashPayload($rendered['body']),
			retentionUntil: $this->auditLogger->calculateRetentionUntil($options->caseType())
		);

		return $saved;
	}//end queueOutboundMessage()

	/**
	 * The template variables: the case defaults (tenant name, new message id) with the options laid over them.
	 *
	 * @param CaseStatusMessage $message The case message.
	 * @param MessageOptions    $options Its options.
	 *
	 * @return array<string,mixed> Variables, `messageId` included.
	 */
	private function messageVariables(CaseStatusMessage $message, MessageOptions $options): array {
		return $options->variablesOver(
			defaults: $message->variables(
				gemeente: $this->appConfig->getValueString(AppIdentity::APP_ID, 'tenant_display_name', 'Gemeente'),
				messageId: $this->logius->newUuidV4()
			)
		);
	}//end messageVariables()

	/**
	 * The BerichtenboxMessage object stored for a queued outbound message.
	 *
	 * @param CaseStatusMessage    $message The case message.
	 * @param array<string, mixed> $fields  `rendered` (subject, body and templateId), `ids` (uuid, tenantId
	 *                                      and bsnHash) and `attachments` (the options' attachments).
	 *
	 * @return array<string,mixed> The message payload, the BSN encrypted.
	 */
	private function queuedPayload(CaseStatusMessage $message, array $fields): array {
		$rendered = $fields['rendered'];

		return $this->messageIdentity(message: $message, ids: $fields['ids']) + [
			'subject' => $rendered['subject'],
			'body' => $rendered['body'],
			'templateId' => $rendered['templateId'],
			'attachments' => $fields['attachments'],
			'deliveryStatus' => 'queued',
			'retryCount' => 0,
			'mailboxAvailable' => null,
		];
	}//end queuedPayload()

	/**
	 * Who and what a queued message is about: its uuid, the encrypted BSN and its hash, the interaction and the case.
	 *
	 * @param CaseStatusMessage    $message The case message.
	 * @param array<string,string> $ids     uuid, tenantId and bsnHash.
	 *
	 * @return array<string,mixed> The identity fields.
	 */
	private function messageIdentity(CaseStatusMessage $message, array $ids): array {
		return [
			'uuid' => $ids['uuid'],
			'bsn' => $this->encryption->encrypt($message->bsn, $ids['tenantId']),
			'bsnHash' => $ids['bsnHash'],
			'interactionId' => ($message->interactionId ?? ''),
			'caseId' => $message->caseId,
		];
	}//end messageIdentity()

	/**
	 * The explicit template, else the registry's template for the case type,
	 * status and language, else the fallback template.
	 *
	 * @param CaseStatusMessage $message The message.
	 * @param MessageOptions    $options Its options.
	 *
	 * @return array The template.
	 */
	private function templateFor(CaseStatusMessage $message, MessageOptions $options): array {
		if ($options->templateOverride !== null) {
			return $options->templateOverride;
		}

		$found = $this->findTemplate(message: $message, options: $options);
		if ($found !== null) {
			return $found;
		}

		$this->logger->warning(
			'BerichtenboxService found no template, using the fallback.',
			['caseType' => $options->caseType(), 'status' => $message->status]
		);
		return $this->fallbackTemplate();
	}//end templateFor()

	/**
	 * Render the template; when it fails to render, render the fallback template instead.
	 *
	 * @param array $template  The template.
	 * @param array $variables The template variables.
	 *
	 * @return array{0: array, 1: array} The template used and its rendering.
	 */
	private function renderOrFallback(array $template, array $variables): array {
		try {
			return [$template, $this->templateRenderer->render($template, $variables)];
		} catch (\Throwable $e) {
			$this->logger->warning(
				'BerichtenboxService template failed to render, using the fallback.',
				['template' => (string)($template['id'] ?? $template['uuid'] ?? 'inline'), 'exception' => $e->getMessage()]
			);
			$fallback = $this->fallbackTemplate();
			return [$fallback, $this->templateRenderer->render($fallback, $variables)];
		}
	}//end renderOrFallback()

	/**
	 * Dispatch all queued messages whose nextRetryAt is past (or unset).
	 *
	 * @param int $limit Maximum messages per run (default 100).
	 *
	 * @return int Number of messages processed.
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function dispatchQueuedMessages(int $limit = 100): int {
		$messages = $this->findDispatchableMessages(limit: $limit);
		$processed = 0;
		foreach ($messages as $message) {
			try {
				$this->dispatchOne(message: $message);
			} catch (\Throwable $e) {
				$this->logger->error(
					'BerichtenboxService dispatch failed.',
					[
						'exception' => $e->getMessage(),
						'messageId' => (string)($message['uuid'] ?? ($message['id'] ?? '')),
					]
				);
			}

			$processed++;
		}

		return $processed;
	}//end dispatchQueuedMessages()

	/**
	 * Dispatch a single queued message.
	 *
	 * @param array $message OR object array form.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	public function dispatchOne(array $message): void {
		$tenantId = $this->resolveTenantId();
		$messageId = (string)($message['uuid'] ?? $message['id'] ?? '');
		$bsnPlain = $this->decryptBsn(row: $message, tenantId: $tenantId);
		$bodyHash = $this->auditLogger->hashPayload((string)($message['body'] ?? ''));

		$resolution = $this->mailboxResolver->resolve($bsnPlain, $tenantId);

		if ($resolution['mailboxAvailable'] === true && $resolution['optedOut'] === false) {
			$this->dispatchToBerichtenbox(
				message: $message,
				messageId: $messageId,
				bsnPlain: $bsnPlain,
				bodyHash: $bodyHash
			);
			return;
		}

		// Opted-out or no-mailbox → fallback path.
		$this->dispatchFallback(
			message: $message,
			messageId: $messageId,
			bodyHash: $bodyHash,
			optedOut: $resolution['optedOut']
		);
	}//end dispatchOne()

	/**
	 * Mark a delivered message as read in response to a Logius webhook.
	 *
	 * @param string $logiusMessageId Logius-assigned id.
	 * @param string $readAtIso Read timestamp (ISO 8601).
	 *
	 * @return bool True iff a matching message was found and updated.
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handleReadReceipt(string $logiusMessageId, string $readAtIso): bool {
		$message = $this->findMessageByLogiusId(logiusMessageId: $logiusMessageId);
		if ($message === null) {
			$this->logger->warning(
				'Berichtenbox readReceipt for unknown logiusMessageId.',
				['logiusMessageId' => $logiusMessageId]
			);
			return false;
		}

		$message['readAt'] = $readAtIso;
		$message['deliveryStatus'] = 'read';
		$this->saveMessage(payload: $message);

		$this->auditLogger->logRead(
			messageId: (string)($message['uuid'] ?? $message['id'] ?? ''),
			payloadHash: $this->auditLogger->hashPayload((string)($message['body'] ?? ''))
		);
		return true;
	}//end handleReadReceipt()

	/**
	 * Run the daily 5-working-day fallback pass.
	 *
	 * @return int Number of fallback emails sent.
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function processFallbackQueue(): int {
		$unread = $this->findUnreadSentMessages();
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$sent = 0;
		foreach ($unread as $message) {
			if ($this->sendFiveDayFallback(message: $message, now: $now) === true) {
				$sent++;
			}
		}

		return $sent;
	}//end processFallbackQueue()

	/**
	 * Process an inbound reply from Logius — creates BerichtenboxReply,
	 * a new Contactmoment on the parent zaak, and routes it via
	 * skill-routing.
	 *
	 * @param string $parentMessageId Parent BerichtenboxMessage uuid.
	 * @param string $logiusReplyId Logius reply id.
	 * @param string $bodyText Plain-text reply.
	 * @param array $attachments Attachment list (BBK shape).
	 *
	 * @return array The created BerichtenboxReply payload.
	 *
	 * @throws RuntimeException If the parent cannot be found.
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	#[Override]
	public function handleInboundReply(
		string $parentMessageId,
		string $logiusReplyId,
		string $bodyText,
		array $attachments = [],
	): array {
		$parent = $this->findMessageByUuid(uuid: $parentMessageId);
		if ($parent === null) {
			throw new RuntimeException(
				'Berichtenbox inbound reply: parent message not found: ' . $parentMessageId
			);
		}

		$reply = $this->newReply(parent: $parent, parentMessageId: $parentMessageId, logiusReplyId: $logiusReplyId);
		$reply['bodyText'] = $bodyText;
		$reply['attachments'] = $attachments;

		$reply = $this->saveAndLinkReply(parent: $parent, reply: $reply);

		$this->auditLogger->logReplyReceived(
			replyId: $reply['uuid'],
			payloadHash: $this->auditLogger->hashPayload($bodyText)
		);

		return $reply;
	}//end handleInboundReply()

	/**
	 * Crypto-shred (re-encrypt with a destruction key) all rows for the
	 * given BSN, preserving audit history (REQ-KEYVAULT-015).
	 *
	 * @param string $bsn Plaintext BSN.
	 * @param string $tenantId Tenant id.
	 *
	 * @return int Number of rows shredded across all schemas.
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	public function cryptoShred(
		#[SensitiveParameter]
		string $bsn,
		string $tenantId,
	): int {
		$bsnHash = $this->encryption->hashBsn($bsn, $tenantId);
		// Shred key = 32 random bytes never persisted; we simply wipe the
		// bsn ciphertext to a random opaque blob that cannot be decrypted.
		$shredBlob = base64_encode(random_bytes(64));

		$total = 0;
		foreach (['berichtenboxMessage_schema', 'berichtenboxReply_schema', 'mailboxResolution_schema'] as $schemaKey) {
			$total += $this->shredSchema(schemaKey: $schemaKey, bsnHash: $bsnHash, shredBlob: $shredBlob);
		}

		return $total;
	}//end cryptoShred()

	// ------------------------- Internal helpers ----------------------------

	/**
	 * Dispatch to Berichtenbox via Logius.
	 *
	 * @param array $message Message payload.
	 * @param string $messageId UUID.
	 * @param string $bsnPlain BSN.
	 * @param string $bodyHash SHA-256 of body.
	 *
	 * @return void
	 */
	private function dispatchToBerichtenbox(
		array $message,
		string $messageId,
		#[SensitiveParameter]
		string $bsnPlain,
		string $bodyHash,
	): void {
		// Fail closed when the tenant's PKI-overheid material is missing.
		//
		// LogiusConnector::signRequest() also refuses without a key, but that
		// would surface as a transport-style exception. Checking here first
		// routes the message to the normal retry/fail path with a clear reason
		// and never builds a request carrying the plaintext BSN.
		$ids  = ['messageId' => $messageId, 'bodyHash' => $bodyHash];
		$cert = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pki_cert', '');
		$key = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pki_key', '');
		if ($cert === '' || $key === '') {
			$this->refuseUnsigned(message: $message, ids: $ids);
			return;
		}

		try {
			$message['bsnPlain'] = $bsnPlain;
			$response = $this->logius->sendMessage($message, $cert, $key);
		} catch (\Throwable $e) {
			$this->markFailedOrRetry(message: $message, reason: $e->getMessage(), bodyHash: $bodyHash);
			return;
		}

		$this->recordSent(message: $message, ids: $ids + ['logiusMessageId' => $response['logiusMessageId']]);
	}//end dispatchToBerichtenbox()

	/**
	 * Refuse a dispatch without PKI material and record it through the retry/fail path.
	 *
	 * @param array                $message Message payload.
	 * @param array<string,string> $ids     `messageId` (UUID) and `bodyHash` (SHA-256 of body).
	 *
	 * @return void
	 */
	private function refuseUnsigned(array $message, array $ids): void {
		$this->logger->error(
			'Pipelinq Berichtenbox: refusing to dispatch, the tenant PKI-overheid cert/key is not configured, '
			. 'so the Logius request cannot be signed',
			['messageId' => $ids['messageId']]
		);
		$this->markFailedOrRetry(
			message: $message,
			reason: 'Tenant PKI-overheid certificate or key is not configured.',
			bodyHash: $ids['bodyHash']
		);
	}//end refuseUnsigned()

	/**
	 * Store the message as sent and write the audit entry.
	 *
	 * @param array                $message Message payload.
	 * @param array<string,string> $ids     `messageId` (UUID), `bodyHash` (SHA-256 of body) and the
	 *                                      `logiusMessageId` Logius answered with.
	 *
	 * @return void
	 */
	private function recordSent(array $message, array $ids): void {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		unset($message['bsnPlain']);
		$message['sentToBerichtenboxAt'] = $now->format(DATE_ATOM);
		$message['logiusMessageId'] = $ids['logiusMessageId'];
		$message['deliveryStatus'] = 'sent';
		$message['mailboxAvailable'] = true;
		$message['failureReason'] = '';
		$this->saveMessage(payload: $message);

		$this->auditLogger->logSent(
			entry: new DeliveryAuditEntry(
				messageId: $ids['messageId'],
				event: 'sent',
				payloadHash: $ids['bodyHash'],
				retentionUntil: null,
				actor: 'system'
			),
			logiusMessageId: $ids['logiusMessageId']
		);
	}//end recordSent()

	/**
	 * Dispatch via email-fallback path (no-mailbox / opted-out).
	 *
	 * @param array $message Message payload.
	 * @param string $messageId UUID.
	 * @param string $bodyHash SHA-256 of body.
	 * @param bool $optedOut Whether the burger opted out.
	 *
	 * @return void
	 */
	private function dispatchFallback(
		array $message,
		string $messageId,
		string $bodyHash,
		bool $optedOut,
	): void {
		$reason = self::FALLBACK_REASON[(int) $optedOut];

		$burgerEmail = (string)($message['burgerEmail'] ?? '');

		if ($burgerEmail === '') {
			$this->skipFallbackWithoutEmail(message: $message, messageId: $messageId, bodyHash: $bodyHash, optedOut: $optedOut);
			return;
		}

		if ($this->trySendFallback(message: $message, burgerEmail: $burgerEmail, bodyHash: $bodyHash) === false) {
			return;
		}

		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$this->markFallbackEmailed(message: $message, burgerEmail: $burgerEmail, now: $now);

		$this->auditLogger->logFallback(
			entry: new DeliveryAuditEntry(
				messageId: $messageId,
				event: 'fallback',
				payloadHash: $bodyHash,
				retentionUntil: null,
				actor: 'system'
			),
			reason: $reason
		);
	}//end dispatchFallback()

	/**
	 * Log a fallback skipped for want of an email; an opted-out message is marked so.
	 *
	 * @param array  $message   Message payload.
	 * @param string $messageId UUID.
	 * @param string $bodyHash  SHA-256 of body.
	 * @param bool   $optedOut  Whether the burger opted out.
	 *
	 * @return void
	 */
	private function skipFallbackWithoutEmail(array $message, string $messageId, string $bodyHash, bool $optedOut): void {
		$this->logger->warning(
			'Berichtenbox fallback skipped: no email available.',
			['messageId' => $messageId, 'reason' => self::FALLBACK_REASON[(int) $optedOut]]
		);
		if ($optedOut === true) {
			$message['deliveryStatus'] = 'opted-out';
			$this->saveMessage(payload: $message);
			$this->auditLogger->logOptedOut(
				messageId: $messageId,
				payloadHash: $bodyHash
			);
		}
	}//end skipFallbackWithoutEmail()

	/**
	 * Send the fallback email; a refusal or a failure (re-queued) returns false.
	 *
	 * @param array  $message     Message payload.
	 * @param string $burgerEmail The fallback address.
	 * @param string $bodyHash    SHA-256 of body.
	 *
	 * @return bool True when the email went out.
	 */
	private function trySendFallback(array $message, string $burgerEmail, string $bodyHash): bool {
		try {
			$accepted = $this->emailFallback->send($message, $burgerEmail, false);
			if ($accepted === false && $this->emailFallback->lastRefusal() !== null) {
				// Integriq refused it: logged by the sender, status unchanged.
				return false;
			}
		} catch (\Throwable $e) {
			$this->markFailedOrRetry(message: $message, reason: $e->getMessage(), bodyHash: $bodyHash);
			return false;
		}

		return true;
	}//end trySendFallback()

	/**
	 * Mark a message failed and re-queue with backoff, or hard-fail after
	 * the retry cap (REQ-RETRY-012).
	 *
	 * @param array $message Message payload.
	 * @param string $reason Failure reason.
	 * @param string $bodyHash SHA-256 of body.
	 *
	 * @return void
	 */
	private function markFailedOrRetry(array $message, string $reason, string $bodyHash): void {
		$retryCount = (int)($message['retryCount'] ?? 0);
		if ($retryCount >= self::MAX_RETRIES) {
			$this->markFailed(message: $message, reason: $reason, bodyHash: $bodyHash);
			return;
		}

		$this->requeueWithBackoff(message: $message, reason: $reason, bodyHash: $bodyHash);
	}//end markFailedOrRetry()

	/**
	 * Mark a message failed for good once it is past the retry cap.
	 *
	 * @param array  $message  Message payload.
	 * @param string $reason   Failure reason.
	 * @param string $bodyHash SHA-256 of body.
	 *
	 * @return void
	 */
	private function markFailed(array $message, string $reason, string $bodyHash): void {
		$message['deliveryStatus'] = 'failed';
		$message['failureReason'] = $reason;
		$this->saveMessage(payload: $message);
		$this->auditLogger->logFailed(
			entry: new DeliveryAuditEntry(
				messageId: (string)($message['uuid'] ?? ''),
				event: 'failed',
				payloadHash: $bodyHash,
				retentionUntil: null,
				actor: 'system'
			),
			reason: $reason
		);
	}//end markFailed()

	/**
	 * Queue a failed message again after its backoff delay.
	 *
	 * @param array  $message  Message payload.
	 * @param string $reason   Failure reason.
	 * @param string $bodyHash SHA-256 of body.
	 *
	 * @return void
	 */
	private function requeueWithBackoff(array $message, string $reason, string $bodyHash): void {
		$retryCount = (int)($message['retryCount'] ?? 0);
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$delay = (self::RETRY_BACKOFF_SECONDS[$retryCount] ?? 14400);
		$message['retryCount'] = ($retryCount + 1);
		$message['deliveryStatus'] = 'queued';
		$message['failureReason'] = $reason;
		$message['nextRetryAt'] = $now->modify('+' . $delay . ' seconds')->format(DATE_ATOM);
		$this->saveMessage(payload: $message);

		$this->auditLogger->logFailed(
			entry: new DeliveryAuditEntry(
				messageId: (string)($message['uuid'] ?? ''),
				event: 'failed',
				payloadHash: $bodyHash,
				retentionUntil: null,
				actor: 'system'
			),
			reason: $reason . ' (retry ' . $message['retryCount'] . '/' . self::MAX_RETRIES . ')'
		);
	}//end requeueWithBackoff()

	/**
	 * Decrypt the stored BSN ciphertext on a message row.
	 *
	 * @param array $row Message/Reply row.
	 * @param string $tenantId Tenant.
	 *
	 * @return string Plaintext BSN.
	 */
	private function decryptBsn(array $row, string $tenantId): string {
		$ciphertext = (string)($row['bsn'] ?? '');
		if ($ciphertext === '') {
			return '';
		}

		return $this->encryption->decrypt($ciphertext, $tenantId);
	}//end decryptBsn()

	/**
	 * Resolve the tenant id from app config.
	 *
	 * @return string
	 */
	private function resolveTenantId(): string {
		$tenant = $this->appConfig->getValueString(AppIdentity::APP_ID, 'tenant_id', '');
		if ($tenant === '') {
			return self::DEFAULT_TENANT_ID;
		}

		return $tenant;
	}//end resolveTenantId()

}//end class
