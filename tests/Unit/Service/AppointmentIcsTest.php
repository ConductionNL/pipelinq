<?php

/**
 * Unit tests for AppointmentIcs.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AppointmentIcs;
use PHPUnit\Framework\TestCase;

/**
 * Verify the iCalendar body of an appointment email.
 */
class AppointmentIcsTest extends TestCase {
	/**
	 * A full email context.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function context(): array {
		return [
			'bookingId'      => 'b-42',
			'booking'        => ['startAt' => '2027-01-05T10:00:00+01:00', 'endAt' => '2027-01-05T10:30:00+01:00', 'notes' => "Bring ID, passport;\nthanks"],
			'service'        => ['name' => 'Advice, intake; first'],
			'customerName'   => 'Jan Jansen',
			'recipientEmail' => 'jan@example.org',
			'organiserEmail' => 'desk@example.org',
		];
	}//end context()

	/**
	 * The event lines of a body, in order.
	 *
	 * @param string $body The ics body.
	 *
	 * @return list<string> The lines.
	 */
	private function lines(string $body): array {
		return explode("\r\n", rtrim($body, "\r\n"));
	}//end lines()

	/**
	 * The body is a CRLF-terminated calendar with one confirmed event.
	 *
	 * @return void
	 */
	public function testTheBodyIsOneConfirmedEventWithCrlfLineEndings(): void {
		$body  = (new AppointmentIcs())->event(context: $this->context(), now: '2027-01-01T08:00:00Z');
		$lines = $this->lines(body: $body);

		self::assertStringEndsWith("\r\n", $body);
		self::assertSame('BEGIN:VCALENDAR', $lines[0]);
		self::assertSame('BEGIN:VEVENT', $lines[5]);
		self::assertContains('STATUS:CONFIRMED', $lines);
		self::assertSame('END:VCALENDAR', end($lines));
		self::assertSame(0, substr_count(str_replace("\r\n", '', $body), "\n"));
	}//end testTheBodyIsOneConfirmedEventWithCrlfLineEndings()

	/**
	 * The uid is stable and the times are written in UTC.
	 *
	 * @return void
	 */
	public function testTheUidIsStableAndTheTimesAreUtc(): void {
		$lines = $this->lines(body: (new AppointmentIcs())->event(context: $this->context(), now: '2027-01-01T09:00:00+01:00'));

		self::assertContains('UID:b-42@pipelinq', $lines);
		self::assertContains('DTSTAMP:20270101T080000Z', $lines);
		self::assertContains('DTSTART:20270105T090000Z', $lines);
		self::assertContains('DTEND:20270105T093000Z', $lines);
	}//end testTheUidIsStableAndTheTimesAreUtc()

	/**
	 * Commas, semicolons and line breaks are escaped in the text fields.
	 *
	 * @return void
	 */
	public function testTextFieldsAreEscaped(): void {
		$lines = $this->lines(body: (new AppointmentIcs())->event(context: $this->context(), now: '2027-01-01T08:00:00Z'));

		self::assertContains('SUMMARY:Advice\\, intake\\; first', $lines);
		self::assertContains('DESCRIPTION:Bring ID\\, passport\\;\\nthanks', $lines);
		self::assertContains('ATTENDEE;CN=Jan Jansen;RSVP=TRUE:mailto:jan@example.org', $lines);
		self::assertContains('ORGANIZER:mailto:desk@example.org', $lines);
	}//end testTextFieldsAreEscaped()

	/**
	 * A backslash is doubled before the other characters are escaped.
	 *
	 * @return void
	 */
	public function testABackslashIsDoubled(): void {
		$context                    = $this->context();
		$context['service']['name'] = 'A\\B, C';

		$lines = $this->lines(body: (new AppointmentIcs())->event(context: $context, now: '2027-01-01T08:00:00Z'));

		self::assertContains('SUMMARY:A\\\\B\\, C', $lines);
	}//end testABackslashIsDoubled()

	/**
	 * Lines without a value are left out and a missing service reads Booking.
	 *
	 * @return void
	 */
	public function testEmptyOptionalLinesAreLeftOut(): void {
		$body = (new AppointmentIcs())->event(
			context: ['bookingId' => 'b-1', 'booking' => ['startAt' => '2027-01-05T10:00:00Z', 'endAt' => '2027-01-05T11:00:00Z']],
			now: '2027-01-01T08:00:00Z'
		);

		self::assertStringContainsString("SUMMARY:Booking\r\n", $body);
		self::assertStringNotContainsString('DESCRIPTION:', $body);
		self::assertStringNotContainsString('ATTENDEE', $body);
		self::assertStringNotContainsString('ORGANIZER', $body);
	}//end testEmptyOptionalLinesAreLeftOut()

	/**
	 * A time that cannot be read is written as an empty value, not as an error.
	 *
	 * @return void
	 */
	public function testAnUnreadableTimeIsWrittenEmpty(): void {
		$context                    = $this->context();
		$context['booking']['startAt'] = 'not a date';

		$lines = $this->lines(body: (new AppointmentIcs())->event(context: $context, now: '2027-01-01T08:00:00Z'));

		self::assertContains('DTSTART:', $lines);
		self::assertContains('DTEND:20270105T093000Z', $lines);
	}//end testAnUnreadableTimeIsWrittenEmpty()
}//end class
