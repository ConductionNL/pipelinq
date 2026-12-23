<?php

/**
 * Pipelinq WeekStats.
 *
 * The four figures of My work's "Your week so far" card: tickets answered,
 * the share answered within their deadline, the average answer time and the
 * tickets converted to a case, over the current calendar week.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Worklist;

use DateTimeImmutable;
use OCA\Pipelinq\Service\TicketService;
use OCP\IL10N;

/**
 * Computes the week figures from the tickets closed since Monday. The user's
 * own figures read the tickets assigned to them; the team's share reads every
 * ticket closed this week that the user may read (OpenRegister RBAC filters).
 *
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 */
class WeekStats {

	/**
	 * Closed statuses that count as an answer.
	 *
	 * @var array<int, string>
	 */
	public const ANSWERED_STATUSES = ['resolved', 'completed', 'closed', 'rejected'];

	/**
	 * The status of a ticket handed over as a case.
	 */
	public const CONVERTED_STATUS = 'converted';

	/**
	 * The ticket types that are answered work.
	 *
	 * @var array<int, string>
	 */
	private const TICKET_TYPES = [
		TicketService::TYPE_REQUEST,
		TicketService::TYPE_COMPLAINT,
		TicketService::TYPE_CONTACTMOMENT,
		TicketService::TYPE_MELDING,
	];

	/**
	 * Fetch cap per ticket type for one week of closed tickets.
	 */
	private const FETCH_LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param TicketService $ticketService Reader of the unified ticket schema.
	 * @param IL10N         $l10n          Localisation of the tile notes.
	 */
	public function __construct(
		private readonly TicketService $ticketService,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The week figures of one user.
	 *
	 * @param string            $userId The Nextcloud UID.
	 * @param DateTimeImmutable $now    Now.
	 *
	 * @return array<string, mixed> The figures, see {@see compute()}.
	 *
	 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
	 */
	public function forUser(string $userId, DateTimeImmutable $now): array {
		$weekStart = self::weekStart(now: $now);
		$team      = $this->closedSince(since: $weekStart);
		$mine      = array_values(
			array_filter(
				$team,
				static fn (array $ticket): bool => (string)($ticket['assignee'] ?? '') === $userId
			)
		);

		return $this->compute(mine: $mine, team: $team, now: $now);
	}//end forUser()

	/**
	 * The week figures from the user's and the team's tickets.
	 *
	 * Keys: `answered`, `answeredToday`, `withinDeadline` and
	 * `teamWithinDeadline` (percentages, null without a deadline to measure),
	 * `averageAnswerDays` (null when nothing was answered), `converted`,
	 * `weekStart`, and `notes` (the line under each tile).
	 *
	 * @param array<int, array<string, mixed>> $mine The user's tickets.
	 * @param array<int, array<string, mixed>> $team Every readable ticket.
	 * @param DateTimeImmutable                $now  Now.
	 *
	 * @return array<string, mixed> The figures.
	 *
	 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
	 */
	public function compute(array $mine, array $team, DateTimeImmutable $now): array {
		$weekStart  = self::weekStart(now: $now);
		$todayStart = $now->setTime(0, 0);

		$answered  = $this->inWeek(tickets: $mine, statuses: self::ANSWERED_STATUSES, since: $weekStart);
		$converted = $this->inWeek(tickets: $mine, statuses: [self::CONVERTED_STATUS], since: $weekStart);
		$today     = array_filter(
			$answered,
			static fn (array $ticket): bool => self::timestamp(value: $ticket['resolvedAt'] ?? null) >= $todayStart->getTimestamp()
		);

		$within     = $this->withinDeadlineShare(tickets: $answered);
		$teamWithin = $this->withinDeadlineShare(
			tickets: $this->inWeek(tickets: $team, statuses: self::ANSWERED_STATUSES, since: $weekStart)
		);

		return [
			'answered'           => count($answered),
			'answeredToday'      => count($today),
			'withinDeadline'     => $within,
			'teamWithinDeadline' => $teamWithin,
			'averageAnswerDays'  => $this->averageDays(tickets: $answered),
			'converted'          => count($converted),
			'weekStart'          => $weekStart->format(DATE_ATOM),
			'notes'              => [
				'answered'       => $this->l10n->t('%s today', [(string)count($today)]),
				'withinDeadline' => $this->teamNote(share: $teamWithin),
				'converted'      => $this->convertedNote(count: count($converted)),
			],
		];
	}//end compute()

	/**
	 * Monday 00:00 of the week that holds $now.
	 *
	 * @param DateTimeImmutable $now Now.
	 *
	 * @return DateTimeImmutable The week's start.
	 *
	 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
	 */
	public static function weekStart(DateTimeImmutable $now): DateTimeImmutable {
		$daysSinceMonday = ((int)$now->format('N')) - 1;
		return $now->setTime(0, 0)->modify('-'.$daysSinceMonday.' days');
	}//end weekStart()

	/**
	 * Every readable ticket closed at or after $since.
	 *
	 * @param DateTimeImmutable $since The week's start.
	 *
	 * @return array<int, array<string, mixed>> The tickets.
	 */
	private function closedSince(DateTimeImmutable $since): array {
		$tickets = [];
		foreach (self::TICKET_TYPES as $ticketType) {
			$found = $this->ticketService->findByType(
				ticketType: $ticketType,
				extraFilters: ['resolvedAt' => ['gte' => $since->format(DATE_ATOM)]],
				limit: self::FETCH_LIMIT
			);
			foreach ($found as $ticket) {
				$tickets[] = self::toArray(object: $ticket);
			}
		}

		return $tickets;
	}//end closedSince()

	/**
	 * The tickets in one of $statuses that were closed at or after $since.
	 *
	 * @param array<int, array<string, mixed>> $tickets  The tickets.
	 * @param array<int, string>               $statuses The statuses to keep.
	 * @param DateTimeImmutable                $since    The week's start.
	 *
	 * @return array<int, array<string, mixed>> The matching tickets.
	 */
	private function inWeek(array $tickets, array $statuses, DateTimeImmutable $since): array {
		return array_values(
			array_filter(
				$tickets,
				static fn (array $ticket): bool => in_array((string)($ticket['status'] ?? ''), $statuses, true) === true
					&& self::timestamp(value: $ticket['resolvedAt'] ?? null) >= $since->getTimestamp()
			)
		);
	}//end inWeek()

	/**
	 * The share of tickets closed on or before their deadline, as a percentage
	 * with one decimal. Tickets without a deadline are left out; null when
	 * none has one.
	 *
	 * @param array<int, array<string, mixed>> $tickets The answered tickets.
	 *
	 * @return float|null The percentage.
	 */
	private function withinDeadlineShare(array $tickets): ?float {
		$measured = 0;
		$inTime   = 0;
		foreach ($tickets as $ticket) {
			$deadline = self::timestamp(value: $ticket['slaDeadline'] ?? null);
			if ($deadline === PHP_INT_MIN) {
				continue;
			}

			$measured++;
			if (self::timestamp(value: $ticket['resolvedAt'] ?? null) <= $deadline) {
				$inTime++;
			}
		}

		if ($measured === 0) {
			return null;
		}

		return round(($inTime * 100.0) / $measured, 1);
	}//end withinDeadlineShare()

	/**
	 * The average time from a ticket's arrival to its answer, in days with one
	 * decimal; null when no answered ticket has both dates.
	 *
	 * @param array<int, array<string, mixed>> $tickets The answered tickets.
	 *
	 * @return float|null The average.
	 */
	private function averageDays(array $tickets): ?float {
		$total = 0;
		$count = 0;
		foreach ($tickets as $ticket) {
			$from = self::timestamp(value: $ticket['occurredAt'] ?? null);
			$to   = self::timestamp(value: $ticket['resolvedAt'] ?? null);
			if ($from === PHP_INT_MIN || $to === PHP_INT_MIN) {
				continue;
			}

			$total += max(0, $to - $from);
			$count++;
		}

		if ($count === 0) {
			return null;
		}

		return round($total / $count / 86400, 1);
	}//end averageDays()

	/**
	 * The note under "Within the deadline": the team's share, or nothing.
	 *
	 * @param float|null $share The team's percentage.
	 *
	 * @return string The note.
	 */
	private function teamNote(?float $share): string {
		if ($share === null) {
			return '';
		}

		return $this->l10n->t('team %s%%', [(string)round($share)]);
	}//end teamNote()

	/**
	 * The note under "Turned into a case": where the cases went, once there are any.
	 *
	 * @param int $count Tickets converted this week.
	 *
	 * @return string The note.
	 */
	private function convertedNote(int $count): string {
		if ($count === 0) {
			return '';
		}

		return $this->l10n->t('all in dossiq');
	}//end convertedNote()

	/**
	 * A date value as a Unix timestamp, PHP_INT_MIN when empty or unreadable.
	 *
	 * @param mixed $value The date value.
	 *
	 * @return int The timestamp.
	 */
	private static function timestamp(mixed $value): int {
		if (is_string($value) === false || trim($value) === '') {
			return PHP_INT_MIN;
		}

		$parsed = strtotime($value);
		if ($parsed === false) {
			return PHP_INT_MIN;
		}

		return $parsed;
	}//end timestamp()

	/**
	 * An OpenRegister entity (or array) as a plain array.
	 *
	 * @param mixed $object The entity.
	 *
	 * @return array<string, mixed> The data.
	 */
	private static function toArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$serialized = $object->jsonSerialize();
			if (is_array($serialized) === true) {
				return $serialized;
			}
		}

		return [];
	}//end toArray()
}//end class
