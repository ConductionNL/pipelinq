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
		$ics = (new EventCalendarFile())->render(
			event: ['uuid' => 'e1', 'title' => 'Open, day; 1', 'startAt' => '2027-03-01T10:00:00+01:00', 'venue' => 'Hall', 'room' => '2'],
			registration: ['uuid' => 'r1', 'name' => 'Sam', 'email' => 'sam@example.org'],
			stamp: 1798000000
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
		$ics = (new EventCalendarFile())->render(event: ['title' => 'T', 'startAt' => '2027-03-01T10:00:00Z'], registration: [], stamp: 1);

		$this->assertStringNotContainsString('LOCATION:', $ics);
		$this->assertStringNotContainsString('ATTENDEE', $ics);
	}//end testRenderLeavesOutLocationAndAttendeeWhenEmpty()
}//end class
