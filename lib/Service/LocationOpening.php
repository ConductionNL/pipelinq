<?php

/**
 * Pipelinq LocationOpening.
 *
 * Pure rules for when an appointment location offers slots: active, open that
 * weekday, not closed that date, and a resource that works there.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;

/**
 * Opening window and resource rules of one appointment location.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class LocationOpening {

	/**
	 * The hours the location is open on a date, or null when it offers no slots.
	 *
	 * @param array<string, mixed> $location The appointmentLocation object.
	 * @param string               $date     ISO date `YYYY-MM-DD`.
	 *
	 * @return array{openTime: string, closeTime: string}|null
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function windowFor(array $location, string $date): ?array {
		if (($location['status'] ?? 'active') !== 'active' || $this->isClosedOn(location: $location, date: $date) === true) {
			return null;
		}

		$weekDay = strtolower((new DateTimeImmutable($date))->format('l'));
		$entry = $this->entryFor(entries: (array)($location['openingHours'] ?? []), weekDay: $weekDay);
		if ($entry === null) {
			return null;
		}

		return $this->entryWindow(entry: $entry);
	}//end windowFor()

	/**
	 * The opening-hours entry of a weekday.
	 *
	 * @param array<int|string, mixed> $entries The location's opening hours.
	 * @param string                   $weekDay Lower-case English weekday.
	 *
	 * @return array<string, mixed>|null
	 */
	private function entryFor(array $entries, string $weekDay): ?array {
		foreach ($entries as $entry) {
			if (is_array($entry) === true && strtolower((string)($entry['day'] ?? '')) === $weekDay) {
				return $entry;
			}
		}

		return null;
	}//end entryFor()

	/**
	 * Whether a closing day names the date.
	 *
	 * @param array<string, mixed> $location The appointmentLocation object.
	 * @param string               $date     ISO date `YYYY-MM-DD`.
	 *
	 * @return bool
	 */
	private function isClosedOn(array $location, string $date): bool {
		foreach ((array)($location['closingDays'] ?? []) as $closing) {
			$closed = (string)$closing;
			if (is_array($closing) === true) {
				$closed = (string)($closing['date'] ?? '');
			}

			if (substr($closed, 0, 10) === $date) {
				return true;
			}
		}

		return false;
	}//end isClosedOn()

	/**
	 * The open and close time of one opening-hours entry.
	 *
	 * @param array<string, mixed> $entry An opening-hours entry.
	 *
	 * @return array{openTime: string, closeTime: string}|null Null when a time is missing.
	 */
	private function entryWindow(array $entry): ?array {
		$open = (string)($entry['openTime'] ?? '');
		$close = (string)($entry['closeTime'] ?? '');
		if ($open === '' || $close === '') {
			return null;
		}

		return ['openTime' => $open, 'closeTime' => $close];
	}//end entryWindow()

	/**
	 * Whether a resource works at the location; a resource without one works anywhere.
	 *
	 * @param array<string, mixed> $resource   The appointmentResource object.
	 * @param string               $locationId The location asked for.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function resourceWorksAt(array $resource, string $locationId): bool {
		$own = (string)($resource['locationId'] ?? '');

		return $own === '' || $own === $locationId;
	}//end resourceWorksAt()

	/**
	 * The slots that lie wholly inside the opening window.
	 *
	 * @param array<int, array{startTime: string, endTime: string, durationMinutes: int}> $slots  The slots.
	 * @param array{openTime: string, closeTime: string}                                  $window The opening window.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int}>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function clip(array $slots, array $window): array {
		$inside = array_filter(
			$slots,
			fn (array $slot): bool => $slot['startTime'] >= $window['openTime'] && $slot['endTime'] <= $window['closeTime']
		);

		return array_values($inside);
	}//end clip()
}//end class
