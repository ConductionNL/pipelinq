<?php

/**
 * Pipelinq ClientServiceLevels.
 *
 * This month's service levels of one client organisation against its targets.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/client-service-levels/specs/portal-contribution/spec.md#requirement-an-organisation-reads-this-months-service-levels-against-its-targets
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use DateInterval;
use DateTimeImmutable;

/**
 * Board conduction/PtTickets, "De maand tegen de afspraken": per target kind
 * (first response, resolution) the agreed duration, the average measured over
 * the organisation's own request tickets answered or resolved this month, how
 * many tickets were measured, and the margin to the target.
 *
 * Only tickets whose `client` is the organisation's id are read, and each row
 * is checked again before it counts. The target is the duration the SLA engine
 * wrote onto the ticket's `slaStatus` from the organisation's policy: the one
 * on the newest measured ticket, else on the organisation's newest ticket that
 * carries one, so a month with nothing measured still shows its target.
 *
 * @spec openspec/changes/client-service-levels/specs/portal-contribution/spec.md#requirement-an-organisation-reads-this-months-service-levels-against-its-targets
 */
class ClientServiceLevels {

	/**
	 * The schema key of tickets.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ticket';

	/**
	 * Per target kind: the ticket field that ends the measurement, and its label.
	 *
	 * @var array<string, array{field: string, label: string}>
	 */
	private const KINDS = [
		'firstResponse' => ['field' => 'firstResponseAt', 'label' => 'Eerste reactie'],
		'resolution' => ['field' => 'resolvedAt', 'label' => 'Oplossing'],
	];

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $tickets The main register reader.
	 */
	public function __construct(
		private readonly MainRegisterReader $tickets,
	) {
	}//end __construct()

	/**
	 * This month's rows for one organisation, one per target kind.
	 *
	 * @param string                 $clientId The organisation's client id (the `clientId` claim).
	 * @param DateTimeImmutable|null $now      The moment to measure the month of; now when null.
	 *
	 * @return array<int, array<string, mixed>> The rows: kind, label, month, target, average, measured, margin.
	 *
	 * @spec openspec/changes/client-service-levels/specs/portal-contribution/spec.md#requirement-an-organisation-reads-this-months-service-levels-against-its-targets
	 */
	public function forClient(string $clientId, ?DateTimeImmutable $now = null): array {
		if ($clientId === '') {
			return [];
		}

		$now   = ($now ?? new DateTimeImmutable());
		$start = $now->modify('first day of this month')->setTime(0, 0);
		$end   = $start->modify('+1 month');
		$own   = $this->ownTickets(clientId: $clientId);

		$rows = [];
		foreach (self::KINDS as $kind => $spec) {
			$rows[] = $this->row(kind: $kind, spec: $spec, tickets: $own, window: [$start, $end]);
		}

		return $rows;
	}//end forClient()

	/**
	 * The organisation's request tickets, newest first; another client's row never passes.
	 *
	 * @param string $clientId The organisation's client id.
	 *
	 * @return array<int, array<string, mixed>> The tickets.
	 */
	private function ownTickets(string $clientId): array {
		$rows = $this->tickets->findAll(
			schemaKey: self::SCHEMA,
			filters: ['client' => $clientId, 'ticketType' => 'request']
		);

		$own = array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => (string)($row['client'] ?? '') === $clientId
			)
		);
		usort(
			$own,
			static fn (array $a, array $b): int => strcmp((string)($b['occurredAt'] ?? ''), (string)($a['occurredAt'] ?? ''))
		);

		return $own;
	}//end ownTickets()

	/**
	 * One kind's row over the month.
	 *
	 * @param string                                  $kind    The target kind.
	 * @param array{field: string, label: string}     $spec    The kind's field and label.
	 * @param array<int, array<string, mixed>>        $tickets The organisation's tickets, newest first.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window The month: start inclusive, end exclusive.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(string $kind, array $spec, array $tickets, array $window): array {
		$durations = [];
		$target    = null;
		foreach ($tickets as $ticket) {
			$seconds = $this->measured(ticket: $ticket, field: $spec['field'], window: $window);
			if ($seconds !== null) {
				$durations[] = $seconds;
				$target    ??= $this->targetOf(ticket: $ticket, kind: $kind);
			}
		}

		$target ??= $this->firstTarget(tickets: $tickets, kind: $kind);
		$row      = [
			'kind' => $kind,
			'label' => $spec['label'],
			'month' => $window[0]->format('Y-m'),
			'target' => $target,
			'average' => null,
			'measured' => count($durations),
			'margin' => null,
		];
		if ($durations === []) {
			return $row;
		}

		$average        = (int)round(array_sum($durations) / count($durations));
		$row['average'] = self::iso(seconds: $average);
		if ($target !== null) {
			$row['margin'] = self::iso(seconds: (int)self::seconds(duration: $target) - $average);
		}

		return $row;
	}//end row()

	/**
	 * Seconds from the ticket's start to its end field, when that end fell in the month.
	 *
	 * @param array<string, mixed>                              $ticket The ticket.
	 * @param string                                            $field  The field that ends the measurement.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window The month.
	 *
	 * @return int|null The seconds, or null when not measured this month.
	 */
	private function measured(array $ticket, string $field, array $window): ?int {
		$from = self::moment(value: ($ticket['occurredAt'] ?? null));
		$to   = self::moment(value: ($ticket[$field] ?? null));
		if ($from === null || $to === null || $to < $window[0] || $to >= $window[1] || $to < $from) {
			return null;
		}

		return ($to->getTimestamp() - $from->getTimestamp());
	}//end measured()

	/**
	 * The first target of a kind found on the tickets, newest first.
	 *
	 * @param array<int, array<string, mixed>> $tickets The tickets.
	 * @param string                           $kind    The target kind.
	 *
	 * @return string|null The ISO 8601 duration, or null.
	 */
	private function firstTarget(array $tickets, string $kind): ?string {
		foreach ($tickets as $ticket) {
			$target = $this->targetOf(ticket: $ticket, kind: $kind);
			if ($target !== null) {
				return $target;
			}
		}

		return null;
	}//end firstTarget()

	/**
	 * The agreed duration of a kind on one ticket's SLA snapshot.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 * @param string               $kind   The target kind.
	 *
	 * @return string|null The ISO 8601 duration, or null when the ticket has none.
	 */
	private function targetOf(array $ticket, string $kind): ?string {
		$targets = ($ticket['slaStatus']['targets'] ?? []);
		if (is_array($targets) === false) {
			return null;
		}

		foreach ($targets as $target) {
			if (is_array($target) === false || ($target['kind'] ?? '') !== $kind) {
				continue;
			}

			$duration = (string)($target['duration'] ?? '');
			if (self::seconds(duration: $duration) !== null) {
				return $duration;
			}
		}

		return null;
	}//end targetOf()

	/**
	 * A date-time value, or null when it is empty or unreadable.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The moment.
	 */
	private static function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (\Exception) {
			return null;
		}
	}//end moment()

	/**
	 * The seconds in an ISO 8601 time duration (days, hours, minutes, seconds).
	 *
	 * @param string $duration The duration, such as PT4H.
	 *
	 * @return int|null The seconds, or null when it is not a duration.
	 */
	private static function seconds(string $duration): ?int {
		if ($duration === '') {
			return null;
		}

		try {
			$interval = new DateInterval($duration);
		} catch (\Exception) {
			return null;
		}

		return ((($interval->d * 24 + $interval->h) * 60 + $interval->i) * 60 + $interval->s);
	}//end seconds()

	/**
	 * Seconds as an ISO 8601 duration in whole minutes (PT1H40M); a negative value gets a leading minus.
	 *
	 * @param int $seconds The seconds.
	 *
	 * @return string The duration.
	 */
	private static function iso(int $seconds): string {
		$minutes = (int)round(abs($seconds) / 60);
		if ($minutes === 0) {
			return 'PT0M';
		}

		$text = '';
		if ($seconds < 0) {
			$text = '-';
		}

		$text .= 'PT';
		if ($minutes >= 60) {
			$text .= intdiv($minutes, 60).'H';
		}

		if ($minutes % 60 > 0) {
			$text .= ($minutes % 60).'M';
		}

		return $text;
	}//end iso()
}//end class
