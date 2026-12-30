<?php

/**
 * Pipelinq AppointmentIcs.
 *
 * The RFC-5545 calendar attachment of an appointment email.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Build the `.ics` body of an appointment email.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class AppointmentIcs {

	/**
	 * Build a RFC-5545 iCalendar attachment body.
	 *
	 * The format is intentionally minimal but RFC-compliant — DTSTAMP / UID /
	 * DTSTART / DTEND / SUMMARY / DESCRIPTION / ATTENDEE / ORGANIZER, CRLF line
	 * endings as the spec requires, and event UID stable across resends so
	 * Outlook/Gmail can update the calendar entry on reschedule.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 * @param string               $now     The current moment (ISO-8601), the DTSTAMP.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function event(array $context, string $now): string {
		$lines = array_merge(
			['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Conduction//Pipelinq//EN', 'CALSCALE:GREGORIAN', 'METHOD:REQUEST', 'BEGIN:VEVENT'],
			[
				'UID:' . (string)($context['bookingId'] ?? '') . '@pipelinq',
				'DTSTAMP:' . $this->toIcsDateTime(iso: $now),
				'DTSTART:' . $this->toIcsDateTime(iso: (string)($context['booking']['startAt'] ?? '')),
				'DTEND:' . $this->toIcsDateTime(iso: (string)($context['booking']['endAt'] ?? '')),
				'SUMMARY:' . $this->icsEscape(value: (string)($context['service']['name'] ?? 'Booking')),
			],
			$this->icsOptionalLines(context: $context),
			['STATUS:CONFIRMED', 'END:VEVENT', 'END:VCALENDAR']
		);

		// RFC 5545 mandates CRLF line endings.
		return implode("\r\n", $lines) . "\r\n";
	}//end event()


	/**
	 * The DESCRIPTION, ATTENDEE and ORGANIZER lines of the event, each only when it has a value.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return list<string> The lines.
	 */
	private function icsOptionalLines(array $context): array {
		$attendee = 'ATTENDEE;CN=' . $this->icsEscape(value: (string)($context['customerName'] ?? '')) . ';RSVP=TRUE:mailto:';
		$optional = [
			'DESCRIPTION:' => $this->icsEscape(value: (string)($context['booking']['notes'] ?? '')),
			$attendee => (string)($context['recipientEmail'] ?? ''),
			'ORGANIZER:mailto:' => (string)($context['organiserEmail'] ?? ''),
		];

		$lines = [];
		foreach ($optional as $prefix => $value) {
			if ($value !== '') {
				$lines[] = $prefix . $value;
			}
		}

		return $lines;
	}//end icsOptionalLines()


	/**
	 * Convert an ISO timestamp to iCalendar UTC `YYYYMMDDTHHMMSSZ` format.
	 *
	 * @param string $iso ISO-8601 timestamp.
	 *
	 * @return string
	 */
	private function toIcsDateTime(string $iso): string {
		try {
			$dateTime = new DateTimeImmutable($iso);
			$dateTime = $dateTime->setTimezone(new DateTimeZone('UTC'));
			return $dateTime->format('Ymd\THis\Z');
		} catch (\Throwable $e) {
			return '';
		}
	}//end toIcsDateTime()


	/**
	 * Escape a string for an iCalendar text field per RFC 5545 § 3.3.11.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function icsEscape(string $value): string {
		$value = str_replace('\\', '\\\\', $value);
		$value = str_replace([',', ';'], ['\\,', '\\;'], $value);
		$value = str_replace(["\r\n", "\n", "\r"], '\\n', $value);
		return $value;
	}//end icsEscape()

}//end class
