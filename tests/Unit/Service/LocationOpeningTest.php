<?php

/**
 * Tests for LocationOpening.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LocationOpening;
use PHPUnit\Framework\TestCase;

/**
 * The opening window and resource rules of an appointment location.
 */
class LocationOpeningTest extends TestCase {

	private const LOCATION = [
		'status' => 'active',
		'openingHours' => [['day' => 'Monday', 'openTime' => '09:00', 'closeTime' => '17:00']],
		'closingDays' => [['date' => '2026-04-27', 'reason' => 'King\'s Day']],
	];

	public function testAnOpenWeekdayGivesItsWindow(): void {
		$window = (new LocationOpening())->windowFor(location: self::LOCATION, weekDay: 'monday', date: '2026-06-01');

		$this->assertSame(expected: ['openTime' => '09:00', 'closeTime' => '17:00'], actual: $window);
	}//end testAnOpenWeekdayGivesItsWindow()

	public function testAClosingDayGivesNoWindow(): void {
		$this->assertNull(actual: (new LocationOpening())->windowFor(location: self::LOCATION, weekDay: 'monday', date: '2026-04-27'));
	}//end testAClosingDayGivesNoWindow()

	public function testAWeekdayWithoutAnEntryIsClosed(): void {
		$this->assertNull(actual: (new LocationOpening())->windowFor(location: self::LOCATION, weekDay: 'sunday', date: '2026-06-07'));
	}//end testAWeekdayWithoutAnEntryIsClosed()

	public function testAnInactiveLocationGivesNoWindow(): void {
		$inactive = array_merge(self::LOCATION, ['status' => 'inactive']);

		$this->assertNull(actual: (new LocationOpening())->windowFor(location: $inactive, weekDay: 'monday', date: '2026-06-01'));
	}//end testAnInactiveLocationGivesNoWindow()

	public function testAnEntryWithoutTimesGivesNoWindow(): void {
		$broken = array_merge(self::LOCATION, ['openingHours' => [['day' => 'monday', 'openTime' => '09:00']]]);

		$this->assertNull(actual: (new LocationOpening())->windowFor(location: $broken, weekDay: 'monday', date: '2026-06-01'));
	}//end testAnEntryWithoutTimesGivesNoWindow()

	public function testAResourceWorksAtItsOwnLocationOrWhenUntied(): void {
		$this->assertTrue(condition: (new LocationOpening())->resourceWorksAt(resource: ['locationId' => 'a'], locationId: 'a'));
		$this->assertTrue(condition: (new LocationOpening())->resourceWorksAt(resource: [], locationId: 'a'));
		$this->assertFalse(condition: (new LocationOpening())->resourceWorksAt(resource: ['locationId' => 'b'], locationId: 'a'));
	}//end testAResourceWorksAtItsOwnLocationOrWhenUntied()

	public function testClipKeepsOnlySlotsWhollyInsideTheWindow(): void {
		$slots = [
			['startTime' => '08:45', 'endTime' => '09:15', 'durationMinutes' => 30],
			['startTime' => '09:00', 'endTime' => '09:30', 'durationMinutes' => 30],
			['startTime' => '16:45', 'endTime' => '17:15', 'durationMinutes' => 30],
		];

		$kept = (new LocationOpening())->clip(slots: $slots, window: ['openTime' => '09:00', 'closeTime' => '17:00']);

		$this->assertSame(expected: [$slots[1]], actual: $kept);
	}//end testClipKeepsOnlySlotsWhollyInsideTheWindow()
}//end class
