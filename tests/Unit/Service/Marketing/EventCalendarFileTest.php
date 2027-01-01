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
use PHPUnit\Framework\TestCase;

/**
 * The calendar file of one registration.
 *
 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
 */
class EventCalendarFileTest extends TestCase {

	/**
	 * The file carries the stamp, UTC times, an escaped title and the attendee.
	 *
	 * @return void
	 */
	public function testRenderCarriesStampTimesEscapedTitleAndAttendee(): void {
		$ics = (new EventCalendarFile())->stampedAt(stamp: 1798000000)->render(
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
	 * stampedAt returns a stamped copy and leaves the builder it was called on unstamped.
	 *
	 * @return void
	 */
	public function testStampedAtLeavesTheOriginalBuilderUnchanged(): void {
		$builder = new EventCalendarFile();
		$stamped = $builder->stampedAt(stamp: 1798000000);
		$event   = ['title' => 'T', 'startAt' => '2027-03-01T10:00:00Z'];

		$this->assertNotSame(expected: $builder, actual: $stamped);
		$stamp   = 'DTSTAMP:' . gmdate(format: 'Ymd\\THis\\Z', timestamp: 1798000000);
		$this->assertStringContainsString(needle: $stamp, haystack: $stamped->render(event: $event, registration: []));
		$this->assertStringContainsString(needle: 'DTSTAMP:19700101T000000Z', haystack: $builder->render(event: $event, registration: []));
	}//end testStampedAtLeavesTheOriginalBuilderUnchanged()

	/**
	 * Without a location or an address those lines are left out.
	 *
	 * @return void
	 */
	public function testRenderLeavesOutLocationAndAttendeeWhenEmpty(): void {
		$ics = (new EventCalendarFile())->stampedAt(stamp: 1)->render(event: ['title' => 'T', 'startAt' => '2027-03-01T10:00:00Z'], registration: []);

		$this->assertStringNotContainsString('LOCATION:', $ics);
		$this->assertStringNotContainsString('ATTENDEE', $ics);
	}//end testRenderLeavesOutLocationAndAttendeeWhenEmpty()

	/**
	 * The lines come in calendar order: header, identity and stamp, times and title, then the close.
	 *
	 * @return void
	 */
	public function testRenderKeepsTheLinesInCalendarOrder(): void {
		$ics = (new EventCalendarFile())->stampedAt(stamp: 1)->render(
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
		$file = new EventCalendarFile();

		$this->assertSame(expected: 'Hall, 2', actual: $file->location(event: ['venue' => ' Hall ', 'room' => '2']));
		$this->assertSame(expected: 'Hall', actual: $file->location(event: ['venue' => 'Hall', 'room' => ' ']));
		$this->assertSame(expected: '', actual: $file->location(event: []));
	}//end testLocationJoinsVenueAndRoomAndSkipsEmptyParts()
}//end class
