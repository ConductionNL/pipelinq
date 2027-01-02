<?php

/**
 * Behavioural tests for the BerichtenboxFiveDayFallback trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Support\BerichtenboxFiveDayFallback;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An unread message is e-mailed once five working days have passed.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\BerichtenboxFiveDayFallback::class)]
class BerichtenboxFiveDayFallbackTest extends TestCase {

	/**
	 * Build a host with a calendar, a sender and an audit log that record what happens.
	 *
	 * @param bool|RuntimeException $sendResult What the e-mail sender answers, or throws.
	 * @param string|null           $refusal    The refusal the sender reports.
	 *
	 * @return object The host.
	 */
	private function host(bool|RuntimeException $sendResult = true, ?string $refusal = null): object {
		$calendar = new class {
			public ?int $days = null;

			public function addWorkingDays(DateTimeImmutable $from, int $days): DateTimeImmutable {
				$this->days = $days;
				return $from->modify('+7 days');
			}
		};

		$sender = new class($sendResult, $refusal) {
			public int $sent = 0;

			public function __construct(private bool|RuntimeException $result, private ?string $refusal) {
			}

			public function send(array $message, string $email, bool $fallback): bool {
				$this->sent++;
				if ($this->result instanceof RuntimeException) {
					throw $this->result;
				}

				return $this->result;
			}

			public function lastRefusal(): ?string {
				return $this->refusal;
			}
		};

		$audit = new class {
			public array $entries = [];

			public function logFallback(\OCA\Pipelinq\Service\DeliveryAuditEntry $entry, string $reason): void {
				$this->entries[] = [$entry->messageId, $reason, $entry->payloadHash];
			}

			public function hashPayload(string $payload): string {
				return 'hash:' . $payload;
			}
		};

		return new class($calendar, $sender, $audit, $this->createMock(LoggerInterface::class)) {
			use BerichtenboxFiveDayFallback;

			public array $saved = [];

			public function __construct(
				public object $holidayCalendar,
				public object $emailFallback,
				public object $auditLogger,
				private object $logger,
			) {
			}

			private function saveMessage(array $payload): void {
				$this->saved[] = $payload;
			}

			public function run(array $message, DateTimeImmutable $now): bool {
				return $this->sendFiveDayFallback(message: $message, now: $now);
			}
		};
	}//end host()

	/**
	 * Once the fifth working day has passed the e-mail goes out, the message is marked and audited.
	 *
	 * @return void
	 */
	public function testADueMessageIsEmailedMarkedAndAudited(): void {
		$host = $this->host();
		$now = new DateTimeImmutable('2026-12-20T10:00:00+00:00');
		$message = ['uuid' => 'm1', 'body' => 'Hallo', 'burgerEmail' => 'a@example.nl', 'sentToBerichtenboxAt' => '2026-12-10T10:00:00+00:00'];

		$this->assertTrue($host->run($message, $now));

		$this->assertSame(5, $host->holidayCalendar->days);
		$this->assertSame(1, $host->emailFallback->sent);
		$this->assertSame('fallback-emailed', $host->saved[0]['deliveryStatus']);
		$this->assertSame('a@example.nl', $host->saved[0]['fallbackEmail']);
		$this->assertSame($now->format(DATE_ATOM), $host->saved[0]['fallbackSentAt']);
		$this->assertSame([['m1', '5-day-unread', 'hash:Hallo']], $host->auditLogger->entries);
	}//end testADueMessageIsEmailedMarkedAndAudited()

	/**
	 * A message that is not yet due, or was never sent, is left alone.
	 *
	 * @return void
	 */
	public function testAMessageNotYetDueIsLeftAlone(): void {
		$host = $this->host();
		$now = new DateTimeImmutable('2026-12-12T10:00:00+00:00');

		$notDue = ['uuid' => 'm1', 'burgerEmail' => 'a@example.nl', 'sentToBerichtenboxAt' => '2026-12-10T10:00:00+00:00'];
		$this->assertFalse($host->run($notDue, $now));
		$this->assertFalse($host->run(['uuid' => 'm2', 'burgerEmail' => 'a@example.nl'], $now));
		$this->assertFalse($host->run(['uuid' => 'm3', 'burgerEmail' => 'a@example.nl', 'sentToBerichtenboxAt' => 'not a date'], $now));

		$this->assertSame(0, $host->emailFallback->sent);
		$this->assertSame([], $host->saved);
	}//end testAMessageNotYetDueIsLeftAlone()

	/**
	 * Without an address nothing is sent.
	 *
	 * @return void
	 */
	public function testNoAddressMeansNoEmail(): void {
		$host = $this->host();
		$message = ['uuid' => 'm1', 'sentToBerichtenboxAt' => '2026-12-01T10:00:00+00:00'];

		$this->assertFalse($host->run($message, new DateTimeImmutable('2026-12-20T10:00:00+00:00')));
		$this->assertSame(0, $host->emailFallback->sent);
	}//end testNoAddressMeansNoEmail()

	/**
	 * A refused send or a failing sender leaves the message as it is and unaudited.
	 *
	 * @return void
	 */
	public function testARefusedOrFailedSendChangesNothing(): void {
		$message = ['uuid' => 'm1', 'burgerEmail' => 'a@example.nl', 'sentToBerichtenboxAt' => '2026-12-01T10:00:00+00:00'];
		$now = new DateTimeImmutable('2026-12-20T10:00:00+00:00');

		$refused = $this->host(false, 'opted out');
		$this->assertFalse($refused->run($message, $now));
		$this->assertSame([], $refused->saved);
		$this->assertSame([], $refused->auditLogger->entries);

		$failing = $this->host(new RuntimeException('smtp down'));
		$this->assertFalse($failing->run($message, $now));
		$this->assertSame([], $failing->saved);
	}//end testARefusedOrFailedSendChangesNothing()

	/**
	 * A sender that answers false without a refusal still counts as sent.
	 *
	 * @return void
	 */
	public function testAFalseAnswerWithoutARefusalCountsAsSent(): void {
		$host = $this->host(false, null);
		$message = ['uuid' => 'm1', 'burgerEmail' => 'a@example.nl', 'sentToBerichtenboxAt' => '2026-12-01T10:00:00+00:00'];

		$this->assertTrue($host->run($message, new DateTimeImmutable('2026-12-20T10:00:00+00:00')));
		$this->assertCount(1, $host->saved);
	}//end testAFalseAnswerWithoutARefusalCountsAsSent()
}//end class
