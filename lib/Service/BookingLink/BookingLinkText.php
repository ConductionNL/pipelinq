<?php

/**
 * Pipelinq BookingLinkText.
 *
 * Days and times on the page behind a booking link: the column heading of a
 * day, a date in the visitor's language, a slot's line and the `H:i` of a
 * moment, all in the time zone of the link's owner.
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
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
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
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkText {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The visitor's translations.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The chosen slot as the page shows it.
	 *
	 * @param array{start: string, end: string} $slot The slot.
	 * @param string                            $zone The owner's zone.
	 *
	 * @return array{start: string, label: string} The slot's start and its line, e.g. "Tuesday 17 November 2026, 10:30 to 11:00".
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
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
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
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
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function dateLabel(string $date, string $zone, string $width): string {
		$day = new DateTime($date . ' 12:00', new DateTimeZone($zone));
		return (string)$this->l10n->l('date', $day, ['width' => $width]);
	}//end dateLabel()

	/**
	 * The `H:i` of a moment in the owner's zone.
	 *
	 * @param string $moment ISO-8601 with an offset.
	 * @param string $zone   The owner's zone.
	 *
	 * @return string The time.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function localTime(string $moment, string $zone): string {
		return (new DateTimeImmutable($moment))->setTimezone(new DateTimeZone($zone))->format('H:i');
	}//end localTime()
}//end class
