<?php

/**
 * Pipelinq EventCalendarFile.
 *
 * The RFC 5545 calendar file that goes with an event mail: one VEVENT with the
 * identity, the time, the title, the location and the attendee of one registration.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Build the calendar file of an event for one attendee.
 *
 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
 */
class EventCalendarFile {

	/**
	 * The calendar header, up to the start of the event.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_LINES = [
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Conduction//Pipelinq//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:REQUEST',
		'BEGIN:VEVENT',
	];

	/**
	 * The creation moment the file is stamped with, as a unix time.
	 *
	 * @var integer
	 */
	private int $stamp = 0;

	/**
	 * A copy of this builder that stamps its files with the given moment.
	 *
	 * @param int $stamp The creation moment as a unix time.
	 *
	 * @return self The stamped builder.
	 *
	 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
	 */
	public function stampedAt(int $stamp): self {
		$stamped        = clone $this;
		$stamped->stamp = $stamp;

		return $stamped;
	}//end stampedAt()

	/**
	 * The RFC 5545 calendar file of an event, for one attendee, with the stamp set by stampedAt.
	 *
	 * @param array<string, mixed> $event        The event.
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return string The `.ics` body, CRLF line endings.
	 *
	 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
	 */
	public function render(array $event, array $registration): string {
		$lines = array_merge(
			self::OPEN_LINES,
			[
				'UID:event-' . $this->uid(event: $event, registration: $registration) . '@pipelinq',
				'DTSTAMP:' . gmdate('Ymd\THis\Z', $this->stamp),
			],
			$this->icsTimes(event: $event),
			$this->icsOptional(event: $event, registration: $registration),
			['STATUS:CONFIRMED', 'END:VEVENT', 'END:VCALENDAR']
		);

		return implode("\r\n", $lines) . "\r\n";
	}//end render()

	/**
	 * The venue and room.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return string The location, or ''.
	 *
	 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
	 */
	public function location(array $event): string {
		$parts = array_filter(
			[trim((string)($event['venue'] ?? '')), trim((string)($event['room'] ?? ''))],
			static fn (string $part): bool => $part !== ''
		);
		return implode(', ', $parts);
	}//end location()

	/**
	 * The event's identity in the calendar: the event id and the registration id.
	 *
	 * @param array<string, mixed> $event        The event.
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return string The id, without prefix or domain.
	 */
	private function uid(array $event, array $registration): string {
		return (string)($event['uuid'] ?? $event['id'] ?? '') . '-' . (string)($registration['uuid'] ?? $registration['id'] ?? '');
	}//end uid()

	/**
	 * The start, end and title lines of the event.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return array<int, string> The lines.
	 */
	private function icsTimes(array $event): array {
		return [
			'DTSTART:' . $this->icsTime(iso: (string)($event['startAt'] ?? '')),
			'DTEND:' . $this->icsTime(iso: $this->icsEnd(event: $event)),
			'SUMMARY:' . $this->icsEscape(value: trim((string)($event['title'] ?? ''))),
		];
	}//end icsTimes()

	/**
	 * When the event ends; its start when it has no end.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return string The ISO moment.
	 */
	private function icsEnd(array $event): string {
		$end = (string)($event['endAt'] ?? '');
		if ($end === '') {
			return (string)($event['startAt'] ?? '');
		}

		return $end;
	}//end icsEnd()

	/**
	 * The location and the attendee lines, each only when there is something to say.
	 *
	 * @param array<string, mixed> $event        The event.
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return array<int, string> The lines.
	 */
	private function icsOptional(array $event, array $registration): array {
		$lines    = [];
		$location = $this->location(event: $event);
		if ($location !== '') {
			$lines[] = 'LOCATION:' . $this->icsEscape(value: $location);
		}

		$email = trim((string)($registration['email'] ?? ''));
		if ($email !== '') {
			$lines[] = 'ATTENDEE;CN=' . $this->icsEscape(value: (string)($registration['name'] ?? '')) . ';RSVP=FALSE:mailto:' . $email;
		}

		return $lines;
	}//end icsOptional()

	/**
	 * An ISO time as iCalendar UTC.
	 *
	 * @param string $iso The time.
	 *
	 * @return string `YYYYMMDDTHHMMSSZ`, or '' when unreadable.
	 */
	private function icsTime(string $iso): string {
		try {
			return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
		} catch (Throwable $e) {
			return '';
		}
	}//end icsTime()

	/**
	 * Escape an iCalendar text value (RFC 5545 3.3.11).
	 *
	 * @param string $value The value.
	 *
	 * @return string The escaped value.
	 */
	private function icsEscape(string $value): string {
		return str_replace(['\\', ',', ';', "\r\n", "\n", "\r"], ['\\\\', '\\,', '\\;', '\\n', '\\n', '\\n'], $value);
	}//end icsEscape()
}//end class
