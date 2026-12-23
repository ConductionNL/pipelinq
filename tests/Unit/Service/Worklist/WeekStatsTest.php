<?php

/**
 * Unit tests for WeekStats.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use DateTimeImmutable;
use OCA\Pipelinq\Service\TicketService;
use OCA\Pipelinq\Service\Worklist\WeekStats;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The week figures on My work.
 *
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 */
class WeekStatsTest extends TestCase {

	/**
	 * Wednesday 14 October 2026, 15:00.
	 */
	private const NOW = '2026-10-14T15:00:00+00:00';

	/**
	 * WeekStats over a ticket service that answers $found for every type.
	 *
	 * @param array<int, array<string, mixed>> $found   The tickets per type.
	 * @param array<int, array<string, mixed>> $filters Receives the filters asked.
	 *
	 * @return WeekStats The service.
	 */
	private function stats(array $found = [], array &$filters = []): WeekStats {
		$tickets = $this->createMock(TicketService::class);
		$tickets->method('findByType')->willReturnCallback(
			static function (string $type, array $extra) use ($found, &$filters): array {
				$filters[] = $extra;
				return $type === TicketService::TYPE_REQUEST ? $found : [];
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);
		return new WeekStats($tickets, $l10n);
	}//end stats()

	/**
	 * A closed ticket.
	 *
	 * @param string      $assignee   The assignee.
	 * @param string      $status     The status.
	 * @param string      $resolvedAt When it was closed.
	 * @param string|null $deadline   Its deadline.
	 * @param string|null $occurredAt When it arrived.
	 *
	 * @return array<string, mixed> The ticket.
	 */
	private function ticket(string $assignee, string $status, string $resolvedAt, ?string $deadline = null, ?string $occurredAt = null): array {
		return array_filter(
			['assignee' => $assignee, 'status' => $status, 'resolvedAt' => $resolvedAt, 'slaDeadline' => $deadline, 'occurredAt' => $occurredAt],
			static fn ($v): bool => $v !== null
		);
	}//end ticket()

	/**
	 * The week starts on Monday at midnight, also on a Monday and a Sunday.
	 *
	 * @return void
	 */
	public function testWeekStartsOnMonday(): void {
		self::assertSame('2026-10-12T00:00:00+00:00', WeekStats::weekStart(new DateTimeImmutable(self::NOW))->format(DATE_ATOM));
		self::assertSame('2026-10-12T00:00:00+00:00', WeekStats::weekStart(new DateTimeImmutable('2026-10-12T08:00:00+00:00'))->format(DATE_ATOM));
		self::assertSame('2026-10-12T00:00:00+00:00', WeekStats::weekStart(new DateTimeImmutable('2026-10-18T23:00:00+00:00'))->format(DATE_ATOM));
	}//end testWeekStartsOnMonday()

	/**
	 * Scenario "The tiles show the user's own week": answered with today's
	 * share, the share within the deadline with the team's as its note, the
	 * average answer time and the converted count.
	 *
	 * @return void
	 */
	public function testTheTilesShowTheUsersOwnWeek(): void {
		$mine = [
			$this->ticket('pieter', 'resolved', '2026-10-14T09:00:00+00:00', '2026-10-15T00:00:00+00:00', '2026-10-13T09:00:00+00:00'),
			$this->ticket('pieter', 'completed', '2026-10-13T12:00:00+00:00', '2026-10-13T00:00:00+00:00', '2026-10-12T12:00:00+00:00'),
			$this->ticket('pieter', 'rejected', '2026-10-12T10:00:00+00:00'),
			$this->ticket('pieter', 'converted', '2026-10-13T10:00:00+00:00'),
			$this->ticket('pieter', 'resolved', '2026-10-09T10:00:00+00:00'),
			$this->ticket('pieter', 'in_progress', '2026-10-14T10:00:00+00:00'),
		];
		$team = array_merge(
			$mine,
			[
				$this->ticket('sanne', 'resolved', '2026-10-13T09:00:00+00:00', '2026-10-14T00:00:00+00:00'),
				$this->ticket('sanne', 'resolved', '2026-10-13T09:00:00+00:00', '2026-10-14T00:00:00+00:00'),
			]
		);

		$week = $this->stats()->compute($mine, $team, new DateTimeImmutable(self::NOW));

		self::assertSame(3, $week['answered']);
		self::assertSame(1, $week['answeredToday']);
		self::assertSame(50.0, $week['withinDeadline']);
		self::assertSame(75.0, $week['teamWithinDeadline']);
		self::assertSame(1.0, $week['averageAnswerDays']);
		self::assertSame(1, $week['converted']);
		self::assertSame('1 today', $week['notes']['answered']);
		self::assertSame('team 75%', $week['notes']['withinDeadline']);
		self::assertSame('all in dossiq', $week['notes']['converted']);
	}//end testTheTilesShowTheUsersOwnWeek()

	/**
	 * Scenario "A week with nothing answered yet": zero answered, and no
	 * average or share to show (null, which the tile writes as a dash).
	 *
	 * @return void
	 */
	public function testAWeekWithNothingAnsweredYet(): void {
		$week = $this->stats()->compute([], [], new DateTimeImmutable('2026-10-12T08:00:00+00:00'));

		self::assertSame(0, $week['answered']);
		self::assertNull($week['averageAnswerDays']);
		self::assertNull($week['withinDeadline']);
		self::assertSame('', $week['notes']['withinDeadline']);
		self::assertSame('', $week['notes']['converted']);
		self::assertSame('0 today', $week['notes']['answered']);
	}//end testAWeekWithNothingAnsweredYet()

	/**
	 * The user's figures read only their own tickets out of the readable
	 * ones closed since Monday, asked for every ticket type.
	 *
	 * @return void
	 */
	public function testForUserAsksForTheWeekAndKeepsTheUsersOwn(): void {
		$filters = [];
		$service = $this->stats(
			[
				$this->ticket('pieter', 'resolved', '2026-10-14T09:00:00+00:00', '2026-10-15T00:00:00+00:00'),
				$this->ticket('sanne', 'resolved', '2026-10-14T09:00:00+00:00', '2026-10-13T00:00:00+00:00'),
			],
			$filters
		);

		$week = $service->forUser('pieter', new DateTimeImmutable(self::NOW));

		self::assertSame(1, $week['answered']);
		self::assertSame(100.0, $week['withinDeadline']);
		self::assertSame(50.0, $week['teamWithinDeadline']);
		self::assertCount(4, $filters);
		self::assertSame(['resolvedAt' => ['gte' => '2026-10-12T00:00:00+00:00']], $filters[0]);
	}//end testForUserAsksForTheWeekAndKeepsTheUsersOwn()
}//end class
