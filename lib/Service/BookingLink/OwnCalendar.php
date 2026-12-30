<?php

/**
 * Pipelinq OwnCalendar.
 *
 * The booking link's view of a user's diary, through Nextcloud's calendar
 * manager: when the user is busy, and a booked slot written into it. Only the
 * user's own calendars count; a calendar a colleague shares with them neither
 * blocks a slot nor receives a booking. An event marked free (TRANSP
 * TRANSPARENT) or cancelled does not block a slot. A booking written here is
 * also listed (with the event's UID, so a cancellation can name it) for the user under "Booked through the link" (`BookingLinkLog`)
 * and confirmed to both sides by mail (`BookingLinkConfirmation`).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BookingLink
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BookingLink;

use DateTimeImmutable;
use DateTimeInterface;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;

/**
 * Busy times of, and bookings into, a user's own calendars.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class OwnCalendar {

	/**
	 * The most events read for one window.
	 *
	 * @var int
	 */
	private const READ_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param IManager                $calendars    The calendar manager.
	 * @param BookingLinkLog          $log          The list of bookings made through the link.
	 * @param BookingLinkConfirmation $confirmation The confirmation mails to both sides.
	 */
	public function __construct(
		private readonly IManager $calendars,
		private readonly BookingLinkLog $log,
		private readonly BookingLinkConfirmation $confirmation,
	) {
	}//end __construct()

	/**
	 * The busy ranges of the user's own calendars that overlap the window.
	 *
	 * @param string            $userId The user.
	 * @param DateTimeImmutable $from   Start of the window.
	 * @param DateTimeImmutable $until  End of the window.
	 *
	 * @return array<int, array{0: int, 1: int}> Per busy event: start and end as Unix timestamps.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function busy(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): array {
		$principal = 'principals/users/' . $userId;
		$own = array_map(
			static fn (ICalendar $calendar): string => $calendar->getUri(),
			$this->ownCalendars(principal: $principal)
		);
		if ($own === []) {
			return [];
		}

		$query = $this->calendars->newQuery($principal);
		foreach ($own as $uri) {
			$query->addSearchCalendar($uri);
		}

		$query->addType('VEVENT');
		$query->setTimerangeStart($from);
		$query->setTimerangeEnd($until);
		$query->setLimit(self::READ_LIMIT);

		return $this->busyRanges(results: $this->calendars->searchForPrincipal($query));
	}//end busy()

	/**
	 * The busy ranges of the found events.
	 *
	 * @param iterable<mixed> $results The calendar search results.
	 *
	 * @return array<int, array{0: int, 1: int}> Per busy event: start and end as Unix timestamps.
	 */
	private function busyRanges(iterable $results): array {
		$busy = [];
		foreach ($results as $result) {
			foreach ((array)($result['objects'] ?? []) as $event) {
				$range = self::busyRange(event: (array)$event);
				if ($range !== null) {
					$busy[] = $range;
				}
			}
		}

		return $busy;
	}//end busyRanges()

	/**
	 * Write a booked slot into the user's first own writable calendar and, when
	 * `listed` is given, list it for the user under "Booked through the link"
	 * and mail the confirmation to both sides.
	 *
	 * @param string               $userId The user.
	 * @param DateTimeImmutable    $start  Start of the slot.
	 * @param DateTimeImmutable    $end    End of the slot.
	 * @param array<string, mixed> $text   `summary` and `description` (the event's title and description),
	 *                                     and optionally `listed`: `name`, `email`, `channel` and `subject` of the
	 *                                     booker, and `token` (the link booked through), for the list and the
	 *                                     confirmation.
	 *
	 * @return bool False when the user has no calendar a booking can be written to.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function book(string $userId, DateTimeImmutable $start, DateTimeImmutable $end, array $text): bool {
		foreach ($this->ownCalendars(principal: 'principals/users/' . $userId) as $calendar) {
			if (($calendar instanceof ICreateFromString) === false || self::writable(calendar: $calendar) === false) {
				continue;
			}

			$event = $this->calendars->createEventBuilder()
				->setStartDate($start)
				->setEndDate($end)
				->setSummary((string)$text['summary'])
				->setDescription((string)$text['description']);
			$event->createInCalendar($calendar);
			if (is_array($text['listed'] ?? null) === true) {
				$ics = $event->toIcs();
				$ref = $this->log->record(
					owner: $userId,
					booking: ['start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM), 'uid' => self::uidOf(ics: $ics)] + $text['listed']
				);
				$this->confirmation->confirm(owner: $userId, booking: ['start' => $start, 'end' => $end, 'ref' => $ref] + $text['listed'], ics: $ics);
			}

			return true;
		}

		return false;
	}//end book()

	/**
	 * The UID of the one event in an iCalendar text, or '' when it names none.
	 *
	 * @param string $ics The iCalendar text.
	 *
	 * @return string The UID.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public static function uidOf(string $ics): string {
		// Unfold continuation lines (RFC 5545 3.1) before reading the property.
		$unfolded = (string)preg_replace('/\r?\n[ \t]/', '', $ics);
		if (preg_match('/^UID(?:;[^:\r\n]*)?:([^\r\n]+)/mi', $unfolded, $match) === 1) {
			return trim($match[1]);
		}

		return '';
	}//end uidOf()

	/**
	 * The principal's own calendars: shared and deleted calendars are left out.
	 *
	 * @param string $principal The principal uri.
	 *
	 * @return array<int, ICalendar> The calendars.
	 */
	private function ownCalendars(string $principal): array {
		$own = [];
		foreach ($this->calendars->getCalendarsForPrincipal($principal) as $calendar) {
			if ($calendar->isDeleted() === true) {
				continue;
			}

			if ($calendar instanceof ICalendarIsShared && $calendar->isShared() === true) {
				continue;
			}

			$own[] = $calendar;
		}

		return $own;
	}//end ownCalendars()

	/**
	 * Whether a calendar that takes events is not read-only.
	 *
	 * @param ICreateFromString $calendar The calendar.
	 *
	 * @return bool False for a calendar that says it is not writable.
	 */
	private static function writable(ICreateFromString $calendar): bool {
		return ($calendar instanceof ICalendarIsWritable) === false || $calendar->isWritable() === true;
	}//end writable()

	/**
	 * The range an event keeps the user busy, or null when it does not.
	 *
	 * @param array<string, mixed> $event The event's properties, as the calendar search returns them.
	 *
	 * @return array{0: int, 1: int}|null Start and end as Unix timestamps.
	 */
	private static function busyRange(array $event): ?array {
		if (strtoupper(self::text(event: $event, name: 'TRANSP')) === 'TRANSPARENT'
			|| strtoupper(self::text(event: $event, name: 'STATUS')) === 'CANCELLED'
		) {
			return null;
		}

		$start = self::moment(event: $event, name: 'DTSTART');
		if ($start === null) {
			return null;
		}

		// An event without an end, or one that ends before it starts, blocks its start only.
		$end = (self::moment(event: $event, name: 'DTEND') ?? $start);
		if ($end <= $start) {
			$end = $start + 1;
		}

		return [$start, $end];
	}//end busyRange()

	/**
	 * The first value of an event property as text.
	 *
	 * @param array<string, mixed> $event The event's properties.
	 * @param string               $name  The property.
	 *
	 * @return string The value, or ''.
	 */
	private static function text(array $event, string $name): string {
		$value = (self::first(event: $event, name: $name) ?? '');
		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end text()

	/**
	 * The first value of a date-time event property as a Unix timestamp.
	 *
	 * @param array<string, mixed> $event The event's properties.
	 * @param string               $name  The property.
	 *
	 * @return int|null The moment, or null when the event has none.
	 */
	private static function moment(array $event, string $name): ?int {
		$value = self::first(event: $event, name: $name);
		if ($value instanceof DateTimeInterface) {
			return $value->getTimestamp();
		}

		return null;
	}//end moment()

	/**
	 * The first value of an event property, in either shape the calendar search
	 * answers: a property allowed once (DTSTART, DTEND, STATUS, TRANSP) is one
	 * `[value, parameters]` pair, a property allowed more than once is a list
	 * of such pairs.
	 *
	 * @param array<string, mixed> $event The event's properties.
	 * @param string               $name  The property.
	 *
	 * @return mixed The value, or null when the event has none.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
	 */
	private static function first(array $event, string $name): mixed {
		$property = ($event[$name] ?? null);
		if (is_array($property) === false || array_key_exists(0, $property) === false) {
			return null;
		}

		if (is_array($property[0]) === true) {
			return ($property[0][0] ?? null);
		}

		return $property[0];
	}//end first()
}//end class
