<?php

/**
 * Pipelinq BookingMinutes.
 *
 * The bookable-minutes arithmetic of the booking figures.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;

/**
 * The bookable-minutes arithmetic of the booking figures.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BookingMinutes {

	/**
	 * The minutes a resource can be booked in the week starting at the given Monday.
	 *
	 * @param array<string, mixed>|null $resource  The resource, null when unreadable.
	 * @param DateTimeImmutable         $weekStart Monday 00:00 of the week.
	 *
	 * @return int
	 */
	private function bookableMinutes(?array $resource, DateTimeImmutable $weekStart): int {
		if ($resource === null || is_array($resource['workingHours'] ?? null) === false) {
			return 0;
		}

		$total = 0;
		foreach (self::WEEK_DAYS as $offset => $weekDay) {
			$date = $weekStart->modify('+' . $offset . ' days')->format('Y-m-d');
			if ($this->isOnVacation(resource: $resource, date: $date) === true) {
				continue;
			}

			$total += $this->openMinutesOnDay(workingHours: $resource['workingHours'], weekDay: $weekDay);
		}

		return $total;
	}//end bookableMinutes()

	/**
	 * The minutes the working hours open on one weekday.
	 *
	 * @param array<int|string, mixed> $workingHours The resource's working-hours entries.
	 * @param string                   $weekDay      Lower-case weekday name.
	 *
	 * @return int
	 */
	private function openMinutesOnDay(array $workingHours, string $weekDay): int {
		$total = 0;
		foreach ($workingHours as $entry) {
			if (is_array($entry) === false || strtolower((string)($entry['day'] ?? '')) !== $weekDay) {
				continue;
			}

			$total += $this->entryMinutes(entry: $entry);
		}

		return $total;
	}//end openMinutesOnDay()

	/**
	 * The minutes one working-hours entry is open: 0 when a time is unreadable or it closes before it opens.
	 *
	 * @param array<string, mixed> $entry The working-hours entry.
	 *
	 * @return int
	 */
	private function entryMinutes(array $entry): int {
		$open  = $this->minutesOfClock(time: (string)($entry['openTime'] ?? ''));
		$close = $this->minutesOfClock(time: (string)($entry['closeTime'] ?? ''));
		if ($open === null || $close === null || $close <= $open) {
			return 0;
		}

		return ($close - $open);
	}//end entryMinutes()

	/**
	 * Whether one of the resource's vacations covers the date, both ends
	 * inclusive; a vacation without an end covers its start day.
	 *
	 * @param array<string, mixed> $resource The resource.
	 * @param string               $date     ISO date `YYYY-MM-DD`.
	 *
	 * @return bool
	 */
	private function isOnVacation(array $resource, string $date): bool {
		$vacations = ($resource['vacations'] ?? []);
		if (is_array($vacations) === false) {
			return false;
		}

		foreach ($vacations as $vacation) {
			if (is_array($vacation) === false) {
				continue;
			}

			if ($this->vacationCovers(vacation: $vacation, date: $date) === true) {
				return true;
			}
		}

		return false;
	}//end isOnVacation()

	/**
	 * Whether one vacation covers a date; a vacation without an end covers its start day.
	 *
	 * @param array<mixed> $vacation The vacation entry.
	 * @param string       $date     The `Y-m-d` date.
	 *
	 * @return bool True when the date falls inside the vacation.
	 */
	private function vacationCovers(array $vacation, string $date): bool {
		$start = substr((string)($vacation['startDate'] ?? ''), 0, 10);
		$end   = substr((string)($vacation['endDate'] ?? ''), 0, 10);
		if ($end === '') {
			$end = $start;
		}

		return ($start !== '' && $date >= $start && $date <= $end);
	}//end vacationCovers()

	/**
	 * Minutes from midnight of a `HH:MM` clock time.
	 *
	 * @param string $time The clock time.
	 *
	 * @return int|null Null when it is not a clock time.
	 */
	private function minutesOfClock(string $time): ?int {
		if (preg_match('/^(\d{1,2}):(\d{2})/', $time, $match) !== 1) {
			return null;
		}

		$hours = (int)$match[1];
		$minutes = (int)$match[2];
		if ($hours > 24 || $minutes > 59) {
			return null;
		}

		return min(1440, ($hours * 60) + $minutes);
	}//end minutesOfClock()

	/**
	 * The minutes of an assignment that fall inside a window.
	 *
	 * @param array<string, mixed>                              $assignment A resource assignment of a booking.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window     Its start, inclusive, and end, exclusive.
	 *
	 * @return int
	 */
	private function minutesWithin(array $assignment, array $window): int {
		[$from, $until] = $window;
		$start = $this->moment(value: ($assignment['startAt'] ?? null));
		$end = $this->moment(value: ($assignment['endAt'] ?? null));
		if ($start === null || $end === null) {
			return 0;
		}

		$start = max($start, $from);
		$end = min($end, $until);
		if ($end <= $start) {
			return 0;
		}

		return intdiv(($end->getTimestamp() - $start->getTimestamp()), 60);
	}//end minutesWithin()

	/**
	 * The booking's assignments to the given resource.
	 *
	 * @param array<string, mixed> $booking    The booking.
	 * @param string               $resourceId The resource id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function assignmentsOf(array $booking, string $resourceId): array {
		$assignments = ($booking['resourceAssignments'] ?? []);
		if (is_array($assignments) === false) {
			return [];
		}

		$out = [];
		foreach ($assignments as $assignment) {
			if (is_array($assignment) === true && (string)($assignment['resourceId'] ?? '') === $resourceId) {
				$out[] = $assignment;
			}
		}

		return $out;
	}//end assignmentsOf()

	/**
	 * Whether a booking takes (or took) place.
	 *
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return bool
	 */
	private function takesPlace(array $booking): bool {
		return in_array(($booking['status'] ?? null), self::NOT_TAKING_PLACE, true) === false;
	}//end takesPlace()

	/**
	 * Booked over bookable minutes as a whole percentage; null without bookable time.
	 *
	 * @param int $booked   The booked minutes.
	 * @param int $bookable The bookable minutes.
	 *
	 * @return int|null The share.
	 */
	private static function share(int $booked, int $bookable): int|null {
		if ($bookable <= 0) {
			return null;
		}

		return (int) round((float) $booked / (float) $bookable * 100.0);
	}//end share()
}//end trait
