<?php

/**
 * Unit tests for EventCalendarFile.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\EventCalendarFile;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The calendar file of one registration.
 *
 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
 */
class EventCalendarFileTest extends TestCase {

	/**
	 * The calendar file on a clock that reads the given moment.
	 *
	 * @param int $stamp The clock's now, as a unix time.
	 *
	 * @return EventCalendarFile
	 */
	private function calendar(int $stamp = 1): EventCalendarFile {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($stamp);

		return new EventCalendarFile(time: $time);
	}//end calendar()

	/**
	 * The file carries the stamp, UTC times, an escaped title and the attendee.
	 *
	 * @return void
	 */
	public function testRenderCarriesStampTimesEscapedTitleAndAttendee(): void {
		$ics = $this->calendar(stamp: 1798000000)->render(
			event: ['uuid' => 'e1', 'title' => 'Open, day; 1', 'startAt' => '2027-03-01T10:00:00+01:00', 'venue' => 'Hall', 'room' => '2'],
			registration: ['uuid' => 'r1', 'name' => 'Sam', 'email' => 'sam@example.org']
		);

		$this->assertStringEndsWith("\r\n", $ics);
		$this->assertStringContainsString('UID:event-e1-r1@pipelinq', $ics);
		$this->assertStringContainsString('DTSTAMP:' . gmdate('Ymd\THis\Z', 1798000000), $ics);
		$this->assertStringContainsString('DTSTART:20270301T090000Z', $ics);
		$this->assertStringContainsString('DTEND:20270301T090000Z', $ics);
		$this->assertStringContainsString('SUMMARY:Open\\, day\\; 1', $ics);
		$this->assertStringContainsString('LOCATION:Hall\\, 2', $ics);
		$this->assertStringContainsString('ATTENDEE;CN=Sam;RSVP=FALSE:mailto:sam@example.org', $ics);
	}//end testRenderCarriesStampTimesEscapedTitleAndAttendee()

	/**
	 * Without a location or an address those lines are left out.
	 *
	 * @return void
	 */
	public function testRenderLeavesOutLocationAndAttendeeWhenEmpty(): void {
		$ics = $this->calendar(stamp: 1)->render(event: ['title' => 'T', 'startAt' => '2027-03-01T10:00:00Z'], registration: []);

		$this->assertStringNotContainsString('LOCATION:', $ics);
		$this->assertStringNotContainsString('ATTENDEE', $ics);
	}//end testRenderLeavesOutLocationAndAttendeeWhenEmpty()

	/**
	 * The lines come in calendar order: header, identity and stamp, times and title, then the close.
	 *
	 * @return void
	 */
	public function testRenderKeepsTheLinesInCalendarOrder(): void {
		$ics = $this->calendar(stamp: 1)->render(
			event: ['id' => 'e2', 'title' => 'T', 'startAt' => '2027-03-01T10:00:00Z', 'endAt' => '2027-03-01T12:00:00Z'],
			registration: ['id' => 'r2']
		);

		$this->assertSame(
			expected: [
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Conduction//Pipelinq//EN',
				'CALSCALE:GREGORIAN',
				'METHOD:REQUEST',
				'BEGIN:VEVENT',
				'UID:event-e2-r2@pipelinq',
				'DTSTAMP:19700101T000001Z',
				'DTSTART:20270301T100000Z',
				'DTEND:20270301T120000Z',
				'SUMMARY:T',
				'STATUS:CONFIRMED',
				'END:VEVENT',
				'END:VCALENDAR',
				'',
			],
			actual: explode("\r\n", $ics)
		);
	}//end testRenderKeepsTheLinesInCalendarOrder()

	/**
	 * The location joins venue and room, leaving out the empty one.
	 *
	 * @return void
	 */
	public function testLocationJoinsVenueAndRoomAndSkipsEmptyParts(): void {
		$file = $this->calendar();

		$this->assertSame(expected: 'Hall, 2', actual: $file->location(event: ['venue' => ' Hall ', 'room' => '2']));
		$this->assertSame(expected: 'Hall', actual: $file->location(event: ['venue' => 'Hall', 'room' => ' ']));
		$this->assertSame(expected: '', actual: $file->location(event: []));
	}//end testLocationJoinsVenueAndRoomAndSkipsEmptyParts()
}//end class
