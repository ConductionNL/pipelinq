<?php

/**
 * Pipelinq BookingLinkText.
 *
 * Days, times and notices on the page behind a booking link: the column
 * heading of a day, a date in the visitor's language, a slot's line and the
 * `H:i` of a moment, all in the time zone of the link's owner; and how the
 * meeting takes place, for the event and the confirmation mails.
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

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCP\IL10N;

/**
 * Days and times on the booking link page.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkText {

	/**
	 * The notice for a slot that is no longer free.
	 *
	 * @var string
	 */
	public const TAKEN = 'taken';

	/**
	 * The notice for a form without a name or a valid address.
	 *
	 * @var string
	 */
	public const INCOMPLETE = 'incomplete';

	/**
	 * The notice for a booking that could not be written.
	 *
	 * @var string
	 */
	public const UNAVAILABLE = 'unavailable';

	/**
	 * The notice over the week after the booker cancelled to pick a new moment.
	 *
	 * @var string
	 */
	public const MOVING = 'moving';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The visitor's translations.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * A notice on the page, in the visitor's language.
	 *
	 * @param string $key One of the notice constants of this class.
	 *
	 * @return string The notice.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function notice(string $key): string {
		return match ($key) {
			self::INCOMPLETE => $this->l10n->t('Fill in your name and a valid email address.'),
			self::UNAVAILABLE => $this->l10n->t('The appointment could not be booked right now. Try again later.'),
			self::MOVING => $this->l10n->t('Your earlier appointment is cancelled. Pick a new moment.'),
			default => $this->l10n->t('That moment is no longer free. Pick another one.'),
		};
	}//end notice()

	/**
	 * The chosen slot as the page shows it.
	 *
	 * @param array{start: string, end: string} $slot The slot.
	 * @param string                            $zone The owner's zone.
	 *
	 * @return array{start: string, label: string} The slot's start and its line, e.g. "Tuesday 17 November 2026, 10:30 to 11:00".
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function slot(array $slot, string $zone): array {
		$label = $this->l10n->t(
			'%1$s, %2$s to %3$s',
			[
				$this->dateLabel(date: substr($slot['start'], 0, 10), zone: $zone, width: 'full'),
				$this->localTime(moment: $slot['start'], zone: $zone),
				$this->localTime(moment: $slot['end'], zone: $zone),
			]
		);

		return ['start' => $slot['start'], 'label' => $label];
	}//end slot()

	/**
	 * A day's column heading: its short weekday name and day of the month.
	 *
	 * @param string $date The day, `YYYY-MM-DD`.
	 * @param string $zone The owner's zone.
	 *
	 * @return string The heading, e.g. "Tue 17".
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function dayLabel(string $date, string $zone): string {
		$day = new DateTimeImmutable($date, new DateTimeZone($zone));
		$names = [
			1 => $this->l10n->t('Mon'),
			2 => $this->l10n->t('Tue'),
			3 => $this->l10n->t('Wed'),
			4 => $this->l10n->t('Thu'),
			5 => $this->l10n->t('Fri'),
		];

		return ($names[(int)$day->format('N')] ?? '') . ' ' . $day->format('j');
	}//end dayLabel()

	/**
	 * A day in the visitor's language.
	 *
	 * @param string $date  The day, `YYYY-MM-DD`.
	 * @param string $zone  The owner's zone.
	 * @param string $width `full` or `long`.
	 *
	 * @return string The date.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function dateLabel(string $date, string $zone, string $width): string {
		$day = new DateTime($date . ' 12:00', new DateTimeZone($zone));
		return (string)$this->l10n->l('date', $day, ['width' => $width]);
	}//end dateLabel()

	/**
	 * How the meeting takes place, as a line of the event or the confirmation.
	 *
	 * @param string $channel `phone`, `video` or `desk`; anything else is not said.
	 *
	 * @return string The line, e.g. "How: phone call", or '' when it is not said.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function how(string $channel): string {
		return match ($channel) {
			'phone' => $this->l10n->t('How: phone call'),
			'video' => $this->l10n->t('How: video call'),
			'desk' => $this->l10n->t('How: at the desk'),
			default => '',
		};
	}//end how()

	/**
	 * The `H:i` of a moment in the owner's zone.
	 *
	 * @param string $moment ISO-8601 with an offset.
	 * @param string $zone   The owner's zone.
	 *
	 * @return string The time.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function localTime(string $moment, string $zone): string {
		return (new DateTimeImmutable($moment))->setTimezone(new DateTimeZone($zone))->format('H:i');
	}//end localTime()
}//end class
