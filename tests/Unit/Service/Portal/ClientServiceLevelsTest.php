<?php

/**
 * Unit tests for ClientServiceLevels: the organisation's month against its targets.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/client-service-levels/specs/portal-contribution/spec.md#requirement-an-organisation-reads-this-months-service-levels-against-its-targets
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Portal\ClientServiceLevels;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use PHPUnit\Framework\TestCase;

/**
 * The month's service levels over the organisation's own request tickets only.
 */
class ClientServiceLevelsTest extends TestCase {

	/**
	 * The moment the month is measured at.
	 *
	 * @var string
	 */
	private const NOW = '2026-12-20T12:00:00+00:00';

	/**
	 * A request ticket of a client, with SLA targets of 4 hours and 2 days.
	 *
	 * @param string      $client     The client id.
	 * @param string      $occurredAt When it came in.
	 * @param string|null $answeredAt Its first answer.
	 * @param string|null $resolvedAt Its resolution.
	 *
	 * @return array<string, mixed> The ticket.
	 */
	private static function ticket(string $client, string $occurredAt, ?string $answeredAt, ?string $resolvedAt = null): array {
		return [
			'client' => $client,
			'ticketType' => 'request',
			'occurredAt' => $occurredAt,
			'firstResponseAt' => $answeredAt,
			'resolvedAt' => $resolvedAt,
			'slaStatus' => [
				'targets' => [
					['kind' => 'firstResponse', 'duration' => 'PT4H'],
					['kind' => 'resolution', 'duration' => 'P2D'],
				],
			],
		];
	}//end ticket()

	/**
	 * The service over a register holding these tickets, which answers a
	 * filtered read like OpenRegister does.
	 *
	 * @param array<int, array<string, mixed>> $tickets The stored tickets.
	 * @param array<int, array<string, mixed>> $leaked  Rows the read returns although the filter excludes them.
	 *
	 * @return ClientServiceLevels
	 */
	private function levels(array $tickets, array $leaked = []): ClientServiceLevels {
		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->method('findAll')->willReturnCallback(
			static function (string $schemaKey, array $filters) use ($tickets, $leaked): array {
				TestCase::assertSame('ticket', $schemaKey);
				$rows = array_filter(
					$tickets,
					static fn (array $row): bool => $row['client'] === $filters['client'] && $row['ticketType'] === $filters['ticketType']
				);
				return [...array_values($rows), ...$leaked];
			}
		);
		return new ClientServiceLevels(tickets: $reader);
	}//end levels()

	/**
	 * The row of one kind.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param string                           $kind The kind.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(array $rows, string $kind): array {
		foreach ($rows as $row) {
			if ($row['kind'] === $kind) {
				return $row;
			}
		}

		self::fail('No '.$kind.' row');
	}//end rowOf()

	/**
	 * Scenario: The month against the targets.
	 *
	 * @return void
	 */
	public function testTheMonthAgainstTheTargets(): void {
		$rows = $this->levels(
			tickets: [
				self::ticket('zuiddrecht', '2026-12-02T09:00:00+00:00', '2026-12-02T10:00:00+00:00'),
				self::ticket('zuiddrecht', '2026-12-05T09:00:00+00:00', '2026-12-05T11:00:00+00:00'),
				self::ticket('zuiddrecht', '2026-12-09T09:00:00+00:00', '2026-12-09T11:00:00+00:00'),
				// Answered last month: not this month's figure.
				self::ticket('zuiddrecht', '2026-11-20T09:00:00+00:00', '2026-11-20T17:00:00+00:00'),
			]
		)->forClient(clientId: 'zuiddrecht', now: new DateTimeImmutable(self::NOW));

		$first = self::rowOf(rows: $rows, kind: 'firstResponse');
		$this->assertSame('PT4H', $first['target']);
		$this->assertSame('PT1H40M', $first['average']);
		$this->assertSame(3, $first['measured']);
		$this->assertSame('PT2H20M', $first['margin']);
		$this->assertSame('2026-12', $first['month']);
	}//end testTheMonthAgainstTheTargets()

	/**
	 * Scenario: Another organisation's tickets are not counted, even when the read lets one through.
	 *
	 * @return void
	 */
	public function testAnotherOrganisationsTicketsAreNotCounted(): void {
		$noorderwaard = self::ticket('noorderwaard', '2026-12-03T09:00:00+00:00', '2026-12-03T19:00:00+00:00');
		$rows = $this->levels(
			tickets: [
				self::ticket('zuiddrecht', '2026-12-02T09:00:00+00:00', '2026-12-02T10:00:00+00:00'),
				$noorderwaard,
			],
			leaked: [$noorderwaard]
		)->forClient(clientId: 'zuiddrecht', now: new DateTimeImmutable(self::NOW));

		$first = self::rowOf(rows: $rows, kind: 'firstResponse');
		$this->assertSame(1, $first['measured']);
		$this->assertSame('PT1H', $first['average']);
	}//end testAnotherOrganisationsTicketsAreNotCounted()

	/**
	 * Scenario: Nothing measured yet this month.
	 *
	 * @return void
	 */
	public function testNothingMeasuredYetThisMonth(): void {
		$rows = $this->levels(
			tickets: [self::ticket('zuiddrecht', '2026-12-02T09:00:00+00:00', '2026-12-02T10:00:00+00:00')]
		)->forClient(clientId: 'zuiddrecht', now: new DateTimeImmutable(self::NOW));

		$resolution = self::rowOf(rows: $rows, kind: 'resolution');
		$this->assertSame('P2D', $resolution['target']);
		$this->assertNull($resolution['average']);
		$this->assertSame(0, $resolution['measured']);
		$this->assertNull($resolution['margin']);
	}//end testNothingMeasuredYetThisMonth()

	/**
	 * A month over the target shows a negative margin; resolution counts days.
	 *
	 * @return void
	 */
	public function testOverTheTargetGivesANegativeMargin(): void {
		$rows = $this->levels(
			tickets: [self::ticket('zuiddrecht', '2026-12-01T09:00:00+00:00', '2026-12-01T15:00:00+00:00', '2026-12-04T09:00:00+00:00')]
		)->forClient(clientId: 'zuiddrecht', now: new DateTimeImmutable(self::NOW));

		$this->assertSame('-PT2H', self::rowOf(rows: $rows, kind: 'firstResponse')['margin']);
		$resolution = self::rowOf(rows: $rows, kind: 'resolution');
		$this->assertSame('PT72H', $resolution['average']);
		$this->assertSame('-PT24H', $resolution['margin']);
	}//end testOverTheTargetGivesANegativeMargin()

	/**
	 * No client id reads nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyClientIdReadsNothing(): void {
		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->expects($this->never())->method('findAll');
		$this->assertSame([], (new ClientServiceLevels(tickets: $reader))->forClient(clientId: ''));
	}//end testAnEmptyClientIdReadsNothing()
}//end class
