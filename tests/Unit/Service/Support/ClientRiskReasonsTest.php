<?php

/**
 * Unit tests for the ClientRiskReasons trait: the signals that make up a client's risk reasons.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper trait of the client risk score, the score's own spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Support\ClientRiskReasons;
use OCA\Pipelinq\Service\TicketService;
use PHPUnit\Framework\TestCase;

/**
 * The reasons a client is at risk: contracts, detractors, complaints, SLA and silence.
 */
class ClientRiskReasonsTest extends TestCase {

	private const NOW = '2026-12-27T12:00:00+00:00';

	/**
	 * A host of the trait with the constants and the readers the trait expects.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $rows Rows by schema key.
	 *
	 * @return object The host, exposing the trait's methods publicly.
	 */
	private function host(array $rows=[]): object {
		return new class ($rows) {
			use ClientRiskReasons;

			public const CHURN_WINDOW_DAYS = 90;
			public const DETRACTOR_WINDOW_DAYS = 180;
			public const QUIET_AFTER_DAYS = 90;
			public const CAPS = ['detractor' => 50, 'open-complaints' => 30];

			/**
			 * Constructor.
			 *
			 * @param array $data Rows by schema key.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * Fixed weight per signal.
			 *
			 * @param string $signal The signal.
			 *
			 * @return int
			 */
			public function weight(string $signal): int {
				$weights = ['contract-expiring' => 30, 'contract-churned' => 40, 'detractor' => 25];
				$weights += ['open-complaints' => 10, 'sla-breached' => 15, 'no-recent-contact' => 20];

				return $weights[$signal];
			}

			/**
			 * Rows of a schema key.
			 *
			 * @param string $schemaKey The key.
			 * @param array  $filters   Ignored.
			 * @param string $default   Ignored.
			 *
			 * @return array
			 */
			private function rows(string $schemaKey, array $filters, string $default = ''): array {
				return ($this->data[$schemaKey] ?? []);
			}

			/**
			 * Row id.
			 *
			 * @param array $row The row.
			 *
			 * @return string
			 */
			private function rowId(array $row): string {
				return (string) ($row['id'] ?? '');
			}

			/**
			 * Call a method of the trait.
			 *
			 * @param string $method The method.
			 * @param mixed  ...$args Its arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}

	/**
	 * An expiring contract and a recently churned one each give one reason, an old churn gives none.
	 *
	 * @return void
	 */
	public function testContractReasons(): void {
		$host = $this->host(['contract_schema' => [
			['id' => 'a', 'status' => 'expiring'],
			['id' => 'b', 'status' => 'churned', 'endDate' => '2026-11-01'],
			['id' => 'c', 'status' => 'churned', 'endDate' => '2026-01-01'],
		]]);

		$reasons = $host->call('contractReasons', 'client', new DateTimeImmutable(self::NOW));

		$this->assertSame(
			[
				['signal' => 'contract-expiring', 'points' => 30, 'schema' => 'contract', 'records' => ['a']],
				['signal' => 'contract-churned', 'points' => 40, 'schema' => 'contract', 'records' => ['b']],
			],
			$reasons
		);
	}

	/**
	 * Detractors add points per response up to the cap, responses outside the window are ignored.
	 *
	 * @return void
	 */
	public function testDetractorReasonsAreCapped(): void {
		$rows = [];
		foreach (['x', 'y', 'z'] as $id) {
			$rows[] = ['id' => $id, 'classification' => 'detractor', 'submittedAt' => '2026-12-01'];
		}

		$rows[] = ['id' => 'old', 'classification' => 'detractor', 'submittedAt' => '2025-01-01'];
		$reasons = $this->host(['surveyResponse_schema' => $rows])->call('detractorReasons', 'client', new DateTimeImmutable(self::NOW));

		$this->assertSame(50, $reasons[0]['points']);
		$this->assertSame(['x', 'y', 'z'], $reasons[0]['records']);
	}

	/**
	 * Only open complaints count, and nothing is returned without them.
	 *
	 * @return void
	 */
	public function testComplaintReasons(): void {
		$host = $this->host();

		$this->assertSame([], $host->call('complaintReasons', [['id' => 't1', 'ticketType' => 'question']]));
		$complaint = ['id' => 't1', 'ticketType' => TicketService::TYPE_COMPLAINT];
		$reasons   = $host->call('complaintReasons', [$complaint]);
		$this->assertSame(10, $reasons[0]['points']);
		$this->assertSame(['t1'], $reasons[0]['records']);
	}

	/**
	 * A ticket past its SLA deadline is a single breach reason listing every breached ticket.
	 *
	 * @return void
	 */
	public function testSlaReasons(): void {
		$open = [
			['id' => 't1', 'slaDeadline' => '2026-12-01'],
			['id' => 't2', 'slaDeadline' => '2027-01-01'],
			['id' => 't3'],
		];

		$reasons = $this->host()->call('slaReasons', $open, new DateTimeImmutable(self::NOW));

		$this->assertSame([['signal' => 'sla-breached', 'points' => 15, 'schema' => 'ticket', 'records' => ['t1']]], $reasons);
	}

	/**
	 * The latest contact is the newest ticket moment, falling back to the client's creation.
	 *
	 * @return void
	 */
	public function testLatestContactAndQuietReasons(): void {
		$host   = $this->host();
		$client = ['@self' => ['created' => '2026-01-01']];

		$tickets         = [['id' => 't1', 'occurredAt' => '2026-03-01'], ['id' => 't2', 'occurredAt' => '2026-02-01']];
		[$when, $record] = $host->call('latestContact', $tickets, $client);
		$this->assertSame('2026-03-01', $when->format('Y-m-d'));
		$this->assertSame('t1', $record);

		[$when, $record] = $host->call('latestContact', [], $client);
		$this->assertSame('2026-01-01', $when->format('Y-m-d'));
		$this->assertSame('', $record);

		$now = new DateTimeImmutable(self::NOW);
		$this->assertSame([], $host->call('quietReasons', [new DateTimeImmutable('2026-12-20'), 't1'], $now));
		$this->assertSame([], $host->call('quietReasons', [null, ''], $now));
		$quiet = $host->call('quietReasons', [new DateTimeImmutable('2026-03-01'), 't1'], $now);
		$this->assertSame('no-recent-contact', $quiet[0]['signal']);
		$this->assertSame(['t1'], $quiet[0]['records']);
	}

	/**
	 * Dates that are blank, not a string or unparsable read as no date.
	 *
	 * @return void
	 */
	public function testDateReadsOnlyValidStrings(): void {
		$host = $this->host();

		$this->assertNull($host->call('date', null));
		$this->assertNull($host->call('date', '  '));
		$this->assertNull($host->call('date', 'not a date at all'));
		$this->assertSame('2026-05-04', $host->call('date', '2026-05-04')->format('Y-m-d'));
	}
}
