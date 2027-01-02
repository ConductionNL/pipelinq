<?php

/**
 * Unit tests for DeliveryAuditLogger — append-only inserts, retention
 * calculation, payload hash, all eight event types.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-AUDIT-009
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\DeliveryAuditLogger;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for DeliveryAuditLogger.
 */
class DeliveryAuditLoggerTest extends TestCase {
	/**
	 * Captured saveObject payloads.
	 *
	 * @var array<int, array>
	 */
	private array $captured = [];

	/**
	 * Build the logger with a captured ObjectService::saveObject.
	 *
	 * @param array<string, string> $config App config values that override the defaults.
	 * @param LoggerInterface|null  $log    The Nextcloud logger, or a mock.
	 *
	 * @return DeliveryAuditLogger
	 */
	private function buildLogger(array $config = [], ?LoggerInterface $log = null): DeliveryAuditLogger {
		$this->captured = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$args) {
				$args = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
				foreach ($args as $arg) {
					if (is_array($arg) === true && isset($arg['event']) === true) {
						$this->captured[] = $arg;
						break;
					}
				}
				return $this->captured[(count($this->captured) - 1)] ?? [];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				if (array_key_exists($key, $config) === true) {
					return $config[$key];
				}

				return match ($key) {
					'register' => 'reg-1',
					'deliveryAuditLog_schema' => 'sch-audit',
					'selectielijst.paspoort' => '20',
					default => $default,
				};
			}
		);

		return new DeliveryAuditLogger($appConfig,
			$log ?? $this->createMock(LoggerInterface::class),
			objectService: $objectService,
		);
	}//end buildLogger()

	/**
	 * logQueued inserts a row with event=queued.
	 *
	 * @return void
	 */
	public function testLogQueued(): void {
		$logger = $this->buildLogger();
		$logger->logQueued('msg-1', 'hash-1');
		$this->assertCount(1, $this->captured);
		$this->assertSame('queued', $this->captured[0]['event']);
		$this->assertSame('msg-1', $this->captured[0]['messageId']);
		$this->assertSame('system', $this->captured[0]['actor']);
		$this->assertSame('hash-1', $this->captured[0]['payloadHash']);
		$this->assertEqualsWithDelta(time(), (new \DateTimeImmutable($this->captured[0]['eventAt']))->getTimestamp(), 5);
		$this->assertGreaterThan(time(), (new \DateTimeImmutable($this->captured[0]['retentionUntil']))->getTimestamp());
	}//end testLogQueued()

	/**
	 * logSent carries the logiusMessageId.
	 *
	 * @return void
	 */
	public function testLogSentCarriesLogiusId(): void {
		$logger = $this->buildLogger();
		$logger->logSent($this->entry('msg-1', 'hash'), 'logius-42');
		$this->assertSame('sent', $this->captured[0]['event']);
		$this->assertSame('logius-42', $this->captured[0]['logiusMessageId']);
	}//end testLogSentCarriesLogiusId()

	/**
	 * logFallback carries reason.
	 *
	 * @return void
	 */
	public function testLogFallbackCarriesReason(): void {
		$logger = $this->buildLogger();
		$logger->logFallback($this->entry('msg-1', 'hash'), '5-day-unread');
		$this->assertSame('fallback', $this->captured[0]['event']);
		$this->assertSame('5-day-unread', $this->captured[0]['reason']);
	}//end testLogFallbackCarriesReason()

	/**
	 * logFailed, logRead, logReplyReceived, logOptedOut, logProcessingError
	 * all produce the right event tags.
	 *
	 * @return void
	 */
	public function testAllEventTags(): void {
		$logger = $this->buildLogger();
		$logger->logFailed($this->entry('m', 'h'), 'reason');
		$logger->logRead('m', 'h');
		$logger->logReplyReceived('r', 'h');
		$logger->logOptedOut('m', 'h');
		$logger->logProcessingError($this->entry('m', 'h'), 'err');

		$events = array_column($this->captured, 'event');
		$this->assertSame(['failed', 'read', 'reply-received', 'opted-out', 'processing-error'], $events);
	}//end testAllEventTags()

	/**
	 * calculateRetentionUntil reads tenant config for the zaaktype.
	 *
	 * @return void
	 */
	public function testRetentionUsesSelectielijstConfig(): void {
		$logger = $this->buildLogger();
		$from = new DateTimeImmutable('2026-01-01');
		$until = $logger->calculateRetentionUntil('paspoort', $from);
		$this->assertSame('2046-01-01', $until->format('Y-m-d'));
	}//end testRetentionUsesSelectielijstConfig()

	/**
	 * Default retention is 10 years when no config is set.
	 *
	 * @return void
	 */
	public function testRetentionDefault(): void {
		$logger = $this->buildLogger();
		$from = new DateTimeImmutable('2026-01-01');
		$until = $logger->calculateRetentionUntil('unknown', $from);
		$this->assertSame('2036-01-01', $until->format('Y-m-d'));
	}//end testRetentionDefault()

	/**
	 * hashPayload returns a 64-char SHA-256 hex.
	 *
	 * @return void
	 */
	public function testHashPayload(): void {
		$logger = $this->buildLogger();
		$h = $logger->hashPayload('<p>body</p>');
		$this->assertSame(64, strlen($h));
	}//end testHashPayload()

	/**
	 * A non-positive selectielijst period falls back to the default.
	 *
	 * @return void
	 */
	public function testANonPositiveRetentionFallsBackToTheDefault(): void {
		$logger = $this->buildLogger(config: ['selectielijst.paspoort' => '0']);
		$until  = $logger->calculateRetentionUntil('paspoort', new DateTimeImmutable('2026-01-01'));
		$this->assertSame('2036-01-01', $until->format('Y-m-d'));
	}//end testANonPositiveRetentionFallsBackToTheDefault()

	/**
	 * Without an audit schema the write is logged as failed and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaLogsTheFailedWrite(): void {
		$log = $this->createMock(LoggerInterface::class);
		$log->expects($this->once())->method('error')->with(
			'DeliveryAuditLogger write failed.',
			['exception' => 'DeliveryAuditLog register or schema not configured.', 'event' => 'queued', 'messageId' => 'msg-1']
		);

		$this->buildLogger(config: ['deliveryAuditLog_schema' => ''], log: $log)->logQueued('msg-1', 'hash-1');

		$this->assertSame([], $this->captured);
	}//end testAnUnconfiguredSchemaLogsTheFailedWrite()
	/**
	 * Every state change appends its own row: a new object with no id, carrying the
	 * message id, the event, a UTC eventAt, the actor, the payload hash and a
	 * retentionUntil in the future.
	 *
	 * @return void
	 */
	public function testEveryStateChangeAppendsARowWithTheAuditFields(): void {
		$logger = $this->buildLogger();
		$logger->logQueued('msg-1', 'h-queued');
		$logger->logSent($this->entry('msg-1', 'h-sent'), 'logius-1');
		$logger->logRead('msg-1', 'h-read');
		$logger->logFailed($this->entry('msg-1', 'h-failed'), 'timeout');
		$logger->logFallback($this->entry('msg-1', 'h-fallback'), 'no-mailbox');
		$logger->logOptedOut('msg-1', 'h-opted');
		$logger->logReplyReceived('reply-1', 'h-reply');
		$logger->logProcessingError($this->entry('reply-1', 'h-error'), 'boom');

		$this->assertSame(
			['queued', 'sent', 'read', 'failed', 'fallback', 'opted-out', 'reply-received', 'processing-error'],
			array_column($this->captured, 'event')
		);
		$this->assertSame(
			['h-queued', 'h-sent', 'h-read', 'h-failed', 'h-fallback', 'h-opted', 'h-reply', 'h-error'],
			array_column($this->captured, 'payloadHash')
		);
		foreach ($this->captured as $row) {
			$this->assertArrayNotHasKey('id', $row);
			$this->assertArrayNotHasKey('uuid', $row);
			$this->assertContains($row['messageId'], ['msg-1', 'reply-1']);
			$this->assertSame('system', $row['actor']);
			$this->assertStringEndsWith('+00:00', $row['eventAt']);
			$this->assertGreaterThan(time(), (new DateTimeImmutable($row['retentionUntil']))->getTimestamp());
		}
	}//end testEveryStateChangeAppendsARowWithTheAuditFields()

	/**
	 * Build an audit entry whose event name the logger is expected to overwrite.
	 *
	 * @param string $messageId   Message id.
	 * @param string $payloadHash Payload hash.
	 *
	 * @return \OCA\Pipelinq\Service\DeliveryAuditEntry
	 */
	private function entry(string $messageId, string $payloadHash): \OCA\Pipelinq\Service\DeliveryAuditEntry {
		return new \OCA\Pipelinq\Service\DeliveryAuditEntry(
			messageId: $messageId,
			event: 'placeholder',
			payloadHash: $payloadHash,
			retentionUntil: null,
			actor: 'system'
		);
	}//end entry()
}//end class
