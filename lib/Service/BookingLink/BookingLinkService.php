<?php

/**
 * Pipelinq BookingLinkService.
 *
 * What the holder of a user's personal booking link may do: see the free
 * slots of one day and book one of them into the user's calendar. A slot is
 * free when it lies within the working day, is not in the past and no event of
 * the user's own calendars overlaps it. A booking checks the slot again right
 * before it writes, so a slot taken since the page was read is refused.
 *
 * The length of a slot, the window of the working day and how the meeting
 * takes place are the owner's choices (`BookingLinkChoices`): by default
 * Monday to Friday, 09:00 to 17:00 in the user's own time zone, in slots of
 * 30 minutes, phone or video as the booker chooses. Slots can be booked up to
 * 60 days ahead. The booker may say what the meeting is about and, when the
 * owner leaves it to them, whether by phone or video; both land in the
 * event's description. Every booking is also listed for the owner under
 * "Booked through the link" (`BookingLinkLog`, written by `OwnCalendar`).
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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * The free slots behind a booking link, and booking one.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkService {

	/**
	 * The outcome of a booking that was written.
	 *
	 * @var string
	 */
	public const BOOKED = 'booked';

	/**
	 * The outcome for a link nobody holds.
	 *
	 * @var string
	 */
	public const UNKNOWN_LINK = 'unknown-link';

	/**
	 * The outcome for a missing name, a wrong email address or a start that is no moment.
	 *
	 * @var string
	 */
	public const INVALID = 'invalid';

	/**
	 * The outcome for a start that is not one of the free slots.
	 *
	 * @var string
	 */
	public const NOT_FREE = 'not-free';

	/**
	 * The outcome when the user has no calendar the booking can be written to.
	 *
	 * @var string
	 */
	public const NO_CALENDAR = 'no-calendar';

	/**
	 * The ways a booker can choose to meet.
	 *
	 * @var array<int, string>
	 */
	public const CHANNELS = ['phone', 'video'];

	/**
	 * How many days ahead a slot can be booked.
	 *
	 * @var int
	 */
	private const DAYS_AHEAD = 60;

	/**
	 * The longest name a booker can give.
	 *
	 * @var int
	 */
	private const NAME_MAX = 120;

	/**
	 * The longest subject a booking keeps.
	 *
	 * @var int
	 */
	private const SUBJECT_MAX = 500;

	/**
	 * Constructor.
	 *
	 * @param BookingLinkTokens $tokens   Finds the user behind a link.
	 * @param OwnCalendar       $calendar The user's own calendars.
	 * @param ITimeFactory      $time     The clock.
	 * @param BookingLinkOwner  $owners   The user's time zone, language and booking link choices.
	 */
	public function __construct(
		private readonly BookingLinkTokens $tokens,
		private readonly OwnCalendar $calendar,
		private readonly ITimeFactory $time,
		private readonly BookingLinkOwner $owners,
	) {
	}//end __construct()

	/**
	 * The free slots of one day behind a link, or null for a link nobody holds.
	 *
	 * A day that is not a working day, lies in the past or too far ahead, or
	 * is not a `YYYY-MM-DD` date has no slots.
	 *
	 * @param string $token The token from the link.
	 * @param string $date  The day, `YYYY-MM-DD`, in the user's time zone.
	 *
	 * @return array<int, array{start: string, end: string}>|null The slots, earliest first, as ISO-8601 with the user's offset.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function slots(string $token, string $date): ?array {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return null;
		}

		return $this->freeSlots(owner: $owner, date: $date);
	}//end slots()

	/**
	 * Book one free slot into the calendar of the link's owner.
	 *
	 * @param string                $token  The token from the link.
	 * @param string                $start  The slot's start, ISO-8601 with an offset, as `slots()` gave it.
	 * @param array<string, string> $booker `name` and `email` (required), `subject` (what it is about) and
	 *                                      `channel` (`phone` or `video`; only read when the owner lets the
	 *                                      booker choose, else the owner's way of meeting is written).
	 *
	 * @return string One of the outcome constants of this class.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function book(string $token, string $start, array $booker): string {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return self::UNKNOWN_LINK;
		}

		$name = trim((string)($booker['name'] ?? ''));
		$email = trim((string)($booker['email'] ?? ''));
		$moment = $this->parseStart(start: $start, owner: $owner);
		if ($name === '' || mb_strlen($name) > self::NAME_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $moment === null) {
			return self::INVALID;
		}

		$offered = array_column($this->freeSlots(owner: $owner, date: $moment->format('Y-m-d')), 'start');
		if (in_array($moment->format(DATE_ATOM), $offered, true) === false) {
			return self::NOT_FREE;
		}

		$choices = $this->owners->choices(owner: $owner);
		$channel = (string)($booker['channel'] ?? '');
		if ($choices['how'] !== 'phone-or-video') {
			$channel = $choices['how'];
		}

		$l10n = $this->owners->translations(owner: $owner);
		$written = $this->calendar->book(
			userId: $owner,
			start: $moment,
			end: $moment->modify('+' . $choices['duration'] . ' minutes'),
			text: [
				'summary' => $l10n->t('Meeting with %s', [$name]),
				'description' => self::description(l10n: $l10n, booker: ['name' => $name, 'email' => $email, 'channel' => $channel] + $booker),
				'listed' => ['name' => $name, 'email' => $email, 'channel' => $channel, 'subject' => (string)($booker['subject'] ?? ''), 'token' => $token],
			]
		);
		if ($written === false) {
			return self::NO_CALENDAR;
		}

		return self::BOOKED;
	}//end book()

	/**
	 * The owner behind a link, or null for a link nobody holds.
	 *
	 * @param string $token The token from the link.
	 *
	 * @return array{uid: string, name: string, zone: string}|null The owner's uid, display name and time zone.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function owner(string $token): ?array {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return null;
		}

		return [
			'uid' => $owner,
			'name' => $this->owners->displayName(owner: $owner),
			'zone' => $this->owners->zone(owner: $owner)->getName(),
		];
	}//end owner()

	/**
	 * The working week behind a link that holds a given day, or null for a link nobody holds.
	 *
	 * A day before this week reads as this week, a day beyond the booking
	 * horizon as the last week that can be booked, and a malformed day as
	 * this week. The week runs from Monday to the last weekday of the owner's
	 * window (Friday, or Thursday for a window without Friday).
	 *
	 * @param string $token The token from the link.
	 * @param string $date  Any day of the week, `YYYY-MM-DD` in the owner's zone; empty for this week.
	 *
	 * @return array<string, mixed>|null The week: `owner` (display name), `zone`, `slotMinutes`, `how` (the
	 *                                   owner's way of meeting, see `BookingLinkChoices::HOWS`), `monday`,
	 *                                   `previous` and `next` (their Mondays, null past the edges) and `days`
	 *                                   (`date` and `slots` per working day).
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function week(string $token, string $date): ?array {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return null;
		}

		$zone = $this->owners->zone(owner: $owner);
		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone)->setTime(0, 0);
		$first = self::mondayOf(day: $today);
		$last = self::mondayOf(day: $today->modify('+' . self::DAYS_AHEAD . ' days'));

		$asked = date_create_immutable_from_format('!Y-m-d', $date, $zone);
		$monday = $first;
		if ($asked !== false && $asked->format('Y-m-d') === $date) {
			$monday = min(max(self::mondayOf(day: $asked), $first), $last);
		}

		$choices = $this->owners->choices(owner: $owner);
		$days = [];
		for ($offset = 0; $offset < $choices['lastWeekday']; $offset++) {
			$day = $monday->modify('+' . $offset . ' days')->format('Y-m-d');
			$days[] = ['date' => $day, 'slots' => $this->freeSlots(owner: $owner, date: $day)];
		}

		$previous = null;
		if ($monday > $first) {
			$previous = $monday->modify('-7 days')->format('Y-m-d');
		}

		$next = null;
		if ($monday < $last) {
			$next = $monday->modify('+7 days')->format('Y-m-d');
		}

		return [
			'owner' => $this->owners->displayName(owner: $owner),
			'zone' => $zone->getName(),
			'slotMinutes' => $choices['duration'],
			'how' => $choices['how'],
			'monday' => $monday->format('Y-m-d'),
			'previous' => $previous,
			'next' => $next,
			'days' => $days,
		];
	}//end week()

	/**
	 * The slot a start names when it is still offered behind a link, else null.
	 *
	 * @param string $token The token from the link.
	 * @param string $start The slot's start, ISO-8601 with an offset.
	 *
	 * @return array{start: string, end: string}|null The slot.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function offered(string $token, string $start): ?array {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return null;
		}

		$moment = $this->parseStart(start: $start, owner: $owner);
		if ($moment === null) {
			return null;
		}

		foreach ($this->freeSlots(owner: $owner, date: $moment->format('Y-m-d')) as $slot) {
			if ($slot['start'] === $moment->format(DATE_ATOM)) {
				return $slot;
			}
		}

		return null;
	}//end offered()

	/**
	 * The text the booking carries in the owner's calendar.
	 *
	 * @param IL10N                 $l10n   The owner's translations.
	 * @param array<string, string> $booker `name`, `email`, and optionally `subject` and `channel`
	 *                                      (`phone`, `video`, `desk` or anything else for not said).
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private static function description(IL10N $l10n, array $booker): string {
		$lines = [$l10n->t('Booked through your booking link by %1$s (%2$s).', [$booker['name'], $booker['email']])];
		$subject = mb_substr(trim((string)($booker['subject'] ?? '')), 0, self::SUBJECT_MAX);
		if ($subject !== '') {
			$lines[] = $l10n->t('About: %s', [$subject]);
		}

		$how = (new BookingLinkText(l10n: $l10n))->how(channel: (string)($booker['channel'] ?? ''));
		if ($how !== '') {
			$lines[] = $how;
		}

		return implode("\n", $lines);
	}//end description()

	/**
	 * Midnight of the Monday of a day's week.
	 *
	 * @param DateTimeImmutable $day The day, at midnight.
	 *
	 * @return DateTimeImmutable The Monday.
	 */
	private static function mondayOf(DateTimeImmutable $day): DateTimeImmutable {
		return $day->modify('-' . ((int)$day->format('N') - 1) . ' days');
	}//end mondayOf()

	/**
	 * The free slots of one day of the owner.
	 *
	 * @param string $owner The owner's uid.
	 * @param string $date  The day, `YYYY-MM-DD`.
	 *
	 * @return array<int, array{start: string, end: string}> The slots.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function freeSlots(string $owner, string $date): array {
		$midnight = $this->bookableDay(owner: $owner, date: $date);
		if ($midnight === null) {
			return [];
		}

		$choices = $this->owners->choices(owner: $owner);
		$length = '+' . $choices['duration'] . ' minutes';
		$dayStart = $midnight->modify('+' . $choices['dayStart'] . ' minutes');
		$dayEnd = $midnight->modify('+' . $choices['dayEnd'] . ' minutes');
		$busy = $this->calendar->busy(userId: $owner, from: $dayStart, until: $dayEnd);
		$now = $this->time->getTime();

		$slots = [];
		for ($slot = $dayStart; $slot->modify($length) <= $dayEnd; $slot = $slot->modify($length)) {
			$end = $slot->modify($length);
			if ($slot->getTimestamp() < $now || self::overlaps(start: $slot->getTimestamp(), end: $end->getTimestamp(), busy: $busy) === true) {
				continue;
			}

			$slots[] = ['start' => $slot->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM)];
		}

		return $slots;
	}//end freeSlots()

	/**
	 * Midnight of a working day of the owner's window from today up to the booking horizon, in the owner's zone.
	 *
	 * @param string $owner The owner's uid.
	 * @param string $date  The day, `YYYY-MM-DD`.
	 *
	 * @return DateTimeImmutable|null Midnight, or null for a day that cannot be booked.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function bookableDay(string $owner, string $date): ?DateTimeImmutable {
		$zone = $this->owners->zone(owner: $owner);
		$day = date_create_immutable_from_format('!Y-m-d', $date, $zone);
		$lastWeekday = $this->owners->choices(owner: $owner)['lastWeekday'];
		if ($day === false || $day->format('Y-m-d') !== $date || (int)$day->format('N') > $lastWeekday) {
			return null;
		}

		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone)->setTime(0, 0);
		if ($day < $today || $day > $today->modify('+' . self::DAYS_AHEAD . ' days')) {
			return null;
		}

		return $day;
	}//end bookableDay()

	/**
	 * The start a booker sent, in the owner's zone, or null when it is no moment.
	 *
	 * @param string $start ISO-8601 with an offset.
	 * @param string $owner The owner's uid.
	 *
	 * @return DateTimeImmutable|null The start.
	 */
	private function parseStart(string $start, string $owner): ?DateTimeImmutable {
		$moment = date_create_immutable_from_format(DATE_ATOM, trim($start));
		if ($moment === false) {
			return null;
		}

		return $moment->setTimezone($this->owners->zone(owner: $owner));
	}//end parseStart()

	/**
	 * Whether a range overlaps any busy range.
	 *
	 * @param int                               $start Start, Unix timestamp.
	 * @param int                               $end   End, Unix timestamp.
	 * @param array<int, array{0: int, 1: int}> $busy  The busy ranges.
	 *
	 * @return bool True when the range cannot be booked.
	 */
	private static function overlaps(int $start, int $end, array $busy): bool {
		foreach ($busy as [$from, $until]) {
			if ($from < $end && $until > $start) {
				return true;
			}
		}

		return false;
	}//end overlaps()
}//end class
