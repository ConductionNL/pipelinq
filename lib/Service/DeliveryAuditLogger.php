<?php

/**
 * Pipelinq DeliveryAuditLogger.
 *
 * Append-only audit logger for the Berichtenbox bridge (REQ-AUDIT-009).
 * Rows are INSERTed only; application code MUST NOT update or delete
 * an audit row. Retention is computed per the zaak's selectielijst
 * class (defaults to 5/10/20 years; the bridge maps zaaktype →
 * retention in selectielijst.php-like config when available).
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
 * @spec openspec/specs/berichtenbox/spec.md#REQ-AUDIT-009
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Append-only audit logger.
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-AUDIT-009
 */
class DeliveryAuditLogger {
	use ResolvesRegister;
	/**
	 * Default retention years when no selectielijst entry is provided.
	 *
	 * @var int
	 */
	public const DEFAULT_RETENTION_YEARS = 10;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config.
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Log "queued" event.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $payloadHash SHA-256 of body.
	 * @param DateTimeInterface|null $retentionUntil Optional explicit retention end.
	 * @param string $actor Actor (defaults to 'system').
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logQueued(
		string $messageId,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'queued', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry);
	}//end logQueued()

	/**
	 * Log "sent" event with Logius id.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $logiusMessageId Logius id.
	 * @param string $payloadHash SHA-256 of body.
	 * @param DateTimeInterface|null $retentionUntil Optional retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logSent(
		string $messageId,
		string $logiusMessageId,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'sent', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry, extras: ['logiusMessageId' => $logiusMessageId]);
	}//end logSent()

	/**
	 * Log "read" event.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logRead(
		string $messageId,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'read', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry);
	}//end logRead()

	/**
	 * Log a fallback event (email-after-5-days or no-mailbox).
	 *
	 * @param string $messageId Message UUID.
	 * @param string $reason Sub-classifier.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logFallback(
		string $messageId,
		string $reason,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'fallback', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry, extras: ['reason' => $reason]);
	}//end logFallback()

	/**
	 * Log a failure.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $reason Failure reason.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logFailed(
		string $messageId,
		string $reason,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'failed', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry, extras: ['reason' => $reason]);
	}//end logFailed()

	/**
	 * Log a reply-received event.
	 *
	 * @param string $replyId Reply UUID.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logReplyReceived(
		string $replyId,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $replyId, event: 'reply-received', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry);
	}//end logReplyReceived()

	/**
	 * Log a processing-error.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $reason Error.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logProcessingError(
		string $messageId,
		string $reason,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'processing-error', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry, extras: ['reason' => $reason]);
	}//end logProcessingError()

	/**
	 * Log opted-out.
	 *
	 * @param string $messageId Message UUID.
	 * @param string $payloadHash SHA-256.
	 * @param DateTimeInterface|null $retentionUntil Retention.
	 * @param string $actor Actor.
	 *
	 * @return void
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function logOptedOut(
		string $messageId,
		string $payloadHash,
		?DateTimeInterface $retentionUntil = null,
		string $actor = 'system',
	): void {
		$entry = new DeliveryAuditEntry(
			messageId: $messageId, event: 'opted-out', payloadHash: $payloadHash, retentionUntil: $retentionUntil, actor: $actor
		);
		$this->writeEvent(entry: $entry);
	}//end logOptedOut()

	/**
	 * Calculate retentionUntil per the zaak's selectielijst class.
	 *
	 * Tenants override the per-zaaktype mapping via app config keys
	 * `selectielijst.<zaaktype>` whose value is the retention period in
	 * years. Defaults to {@see self::DEFAULT_RETENTION_YEARS}.
	 *
	 * @param string $caseType Zaaktype slug.
	 * @param DateTimeInterface|null $from Anchor (defaults to now).
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-AUDIT-009
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable::createFromInterface is a native immutable factory; no DI alternative.
	 */
	public function calculateRetentionUntil(string $caseType, ?DateTimeInterface $from = null): DateTimeImmutable {
		$years = (int)$this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'selectielijst.' . $caseType,
			(string)self::DEFAULT_RETENTION_YEARS
		);
		if ($years <= 0) {
			$years = self::DEFAULT_RETENTION_YEARS;
		}

		$anchor = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		if ($from instanceof DateTimeInterface) {
			$anchor = DateTimeImmutable::createFromInterface($from);
		}

		$retentionUntil = $anchor->modify('+' . $years . ' years');
		return $retentionUntil;
	}//end calculateRetentionUntil()

	/**
	 * Compute the SHA-256 hex digest of a body string.
	 *
	 * @param string $body Body content.
	 *
	 * @return string Hex digest.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function hashPayload(string $body): string {
		return hash('sha256', $body);
	}//end hashPayload()

	/**
	 * Build the stored row for one audited event.
	 *
	 * @param DeliveryAuditEntry $entry  The audited event.
	 * @param array              $extras Optional reason/extra fields.
	 *
	 * @return array<string,mixed> The row.
	 */
	private function auditRow(DeliveryAuditEntry $entry, array $extras): array {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$retention = ($entry->retentionUntil ?? $this->calculateRetentionUntil(caseType: ''));

		return array_merge(
			$extras,
			[
				'messageId' => $entry->messageId,
				'event' => $entry->event,
				'eventAt' => $now->format(DATE_ATOM),
				'actor' => $entry->actor,
				'payloadHash' => $entry->payloadHash,
				'retentionUntil' => $retention->format(DATE_ATOM),
			]
		);
	}//end auditRow()

	/**
	 * Insert an audit row.
	 *
	 * @param DeliveryAuditEntry $entry  The audited event.
	 * @param array              $extras Optional reason/extra fields.
	 *
	 * @return void
	 */
	private function writeEvent(DeliveryAuditEntry $entry, array $extras = []): void {
		try {
			[$register, $schema] = $this->config();
			$this->getObjectService()->saveObject(
				object: $this->auditRow(entry: $entry, extras: $extras),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			// Audit logging should not break the dispatch path; we still
			// record the failure in the NC logger.
			$this->logger->error(
				'DeliveryAuditLogger write failed.',
				['exception' => $e->getMessage(), 'event' => $entry->event, 'messageId' => $entry->messageId]
			);
		}
	}//end writeEvent()

	/**
	 * Resolve OR ObjectService.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end getObjectService()

	/**
	 * Resolve register + schema.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function config(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'deliveryAuditLog_schema',
			''
		);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('DeliveryAuditLog register or schema not configured.');
		}

		return [$register, $schema];
	}//end config()
}//end class
