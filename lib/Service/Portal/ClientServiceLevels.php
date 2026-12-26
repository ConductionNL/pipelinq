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
	 * Per target kind: the ticket field that ends the measurement.
	 *
	 * @var array<string, string>
	 */
	private const KINDS = ['firstResponse' => 'firstResponseAt', 'resolution' => 'resolvedAt'];

	/**
	 * Per target kind: the label the portal shows.
	 *
	 * @var array<string, string>
	 */
	private const LABELS = ['firstResponse' => 'Eerste reactie', 'resolution' => 'Oplossing'];

	/**
	 * An ISO 8601 duration in days, hours, minutes and seconds.
	 *
	 * @var string
	 */
	private const DURATION = '/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/';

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

		$from  = ($now ?? new DateTimeImmutable())->modify('first day of this month')->setTime(0, 0);
		$scope = ['tickets' => $this->ownTickets(clientId: $clientId), 'from' => $from, 'to' => $from->modify('+1 month')];

		$rows = [];
		foreach (array_keys(self::KINDS) as $kind) {
			$rows[] = $this->row(kind: $kind, scope: $scope);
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
		$rows = $this->tickets->findAll(schemaKey: self::SCHEMA, filters: ['client' => $clientId, 'ticketType' => 'request']);
		$own  = array_values(array_filter($rows, static fn (array $row): bool => (string)($row['client'] ?? '') === $clientId));
		usort($own, static fn (array $a, array $b): int => strcmp((string)($b['occurredAt'] ?? ''), (string)($a['occurredAt'] ?? '')));

		return $own;
	}//end ownTickets()

	/**
	 * One kind's row over the month.
	 *
	 * @param string               $kind  The target kind.
	 * @param array{tickets: array<int, array<string, mixed>>, from: DateTimeImmutable, to: DateTimeImmutable} $scope The tickets and the month.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(string $kind, array $scope): array {
		$measured = $this->measuredTickets(kind: $kind, scope: $scope);
		$seconds  = array_column($measured, 'seconds');
		$target   = self::firstTarget(tickets: [...array_column($measured, 'ticket'), ...$scope['tickets']], kind: $kind);
		$average  = self::average(seconds: $seconds);

		return [
			'kind' => $kind,
			'label' => self::LABELS[$kind],
			'month' => $scope['from']->format('Y-m'),
			'target' => $target,
			'average' => self::isoOrNull(seconds: $average),
			'measured' => count($seconds),
			'margin' => self::margin(target: $target, average: $average),
		];
	}//end row()

	/**
	 * The tickets whose measurement of a kind ended this month, newest first, each with its seconds.
	 *
	 * @param string               $kind  The target kind.
	 * @param array{tickets: array<int, array<string, mixed>>, from: DateTimeImmutable, to: DateTimeImmutable} $scope The tickets and the month.
	 *
	 * @return array<int, array{ticket: array<string, mixed>, seconds: int}>
	 */
	private function measuredTickets(string $kind, array $scope): array {
		$probe = ['field' => self::KINDS[$kind], 'from' => $scope['from'], 'to' => $scope['to']];
		$out   = [];
		foreach ($scope['tickets'] as $ticket) {
			$seconds = self::secondsTaken(ticket: $ticket, probe: $probe);
			if ($seconds !== null) {
				$out[] = ['ticket' => $ticket, 'seconds' => $seconds];
			}
		}

		return $out;
	}//end measuredTickets()

	/**
	 * Seconds from the ticket's start to its end field, when that end fell in the month.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 * @param array<string, mixed> $probe  The end field and the month (`from`, `to`).
	 *
	 * @return int|null The seconds, or null when not measured this month.
	 */
	private static function secondsTaken(array $ticket, array $probe): ?int {
		$start = self::moment(value: ($ticket['occurredAt'] ?? null));
		$end   = self::moment(value: ($ticket[$probe['field']] ?? null));
		if ($start === null || $end === null || $end < $start) {
			return null;
		}

		if (self::inMonth(moment: $end, probe: $probe) === false) {
			return null;
		}

		return ($end->getTimestamp() - $start->getTimestamp());
	}//end secondsTaken()

	/**
	 * Whether a moment falls in the probe's month.
	 *
	 * @param DateTimeImmutable    $moment The moment.
	 * @param array<string, mixed> $probe  The month: `from` inclusive, `to` exclusive.
	 *
	 * @return bool True when it falls in the month.
	 */
	private static function inMonth(DateTimeImmutable $moment, array $probe): bool {
		return ($moment >= $probe['from'] && $moment < $probe['to']);
	}//end inMonth()

	/**
	 * The first target of a kind found on the tickets, in order.
	 *
	 * @param array<int, array<string, mixed>> $tickets The tickets.
	 * @param string                           $kind    The target kind.
	 *
	 * @return string|null The ISO 8601 duration, or null.
	 */
	private static function firstTarget(array $tickets, string $kind): ?string {
		foreach ($tickets as $ticket) {
			$target = self::targetOf(ticket: $ticket, kind: $kind);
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
	private static function targetOf(array $ticket, string $kind): ?string {
		foreach ((array)($ticket['slaStatus']['targets'] ?? []) as $target) {
			if (is_array($target) === true && ($target['kind'] ?? '') === $kind && self::seconds(duration: (string)($target['duration'] ?? '')) !== null) {
				return (string)$target['duration'];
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

		$moment = date_create_immutable($value);
		if ($moment === false) {
			return null;
		}

		return $moment;
	}//end moment()

	/**
	 * The seconds in an ISO 8601 time duration (days, hours, minutes, seconds).
	 *
	 * @param string $duration The duration, such as PT4H.
	 *
	 * @return int|null The seconds, or null when it is not such a duration.
	 */
	private static function seconds(string $duration): ?int {
		if (in_array($duration, ['P', 'PT'], true) === true || preg_match(self::DURATION, $duration, $parts) !== 1) {
			return null;
		}

		$hours = ((int)($parts[1] ?? 0) * 24 + (int)($parts[2] ?? 0));
		return ($hours * 3600 + (int)($parts[3] ?? 0) * 60 + (int)($parts[4] ?? 0));
	}//end seconds()

	/**
	 * The rounded average of some seconds, or null without any.
	 *
	 * @param array<int, int> $seconds The measured seconds.
	 *
	 * @return int|null The average.
	 */
	private static function average(array $seconds): ?int {
		if ($seconds === []) {
			return null;
		}

		return (int)round(array_sum($seconds) / count($seconds));
	}//end average()

	/**
	 * The margin to the target (negative when over it), or null without a target or an average.
	 *
	 * @param string|null $target  The target duration.
	 * @param int|null    $average The average seconds.
	 *
	 * @return string|null The margin as an ISO 8601 duration.
	 */
	private static function margin(?string $target, ?int $average): ?string {
		if ($target === null || $average === null) {
			return null;
		}

		return self::iso(seconds: (int)self::seconds(duration: $target) - $average);
	}//end margin()

	/**
	 * Seconds as an ISO 8601 duration, or null.
	 *
	 * @param int|null $seconds The seconds.
	 *
	 * @return string|null The duration.
	 */
	private static function isoOrNull(?int $seconds): ?string {
		if ($seconds === null) {
			return null;
		}

		return self::iso(seconds: $seconds);
	}//end isoOrNull()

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

		$sign = '';
		if ($seconds < 0) {
			$sign = '-';
		}

		return $sign.'PT'.self::part(amount: intdiv($minutes, 60), unit: 'H').self::part(amount: ($minutes % 60), unit: 'M');
	}//end iso()

	/**
	 * One part of a duration (`2H`), or nothing for zero.
	 *
	 * @param int    $amount The amount.
	 * @param string $unit   The unit letter.
	 *
	 * @return string The part.
	 */
	private static function part(int $amount, string $unit): string {
		if ($amount === 0) {
			return '';
		}

		return $amount.$unit;
	}//end part()
}//end class
