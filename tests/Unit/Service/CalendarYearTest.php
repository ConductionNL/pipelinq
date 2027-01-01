<?php

/**
 * The single calendar names inside a calendar name, which may be a comma-separated composite.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CalendarYear;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * How a composite calendar name splits into its calendars.
 */
#[CoversClass(\OCA\Pipelinq\Service\CalendarYear::class)]
class CalendarYearTest extends TestCase {

	/**
	 * A single calendar name is its own only name.
	 *
	 * @return void
	 */
	public function testASingleNameIsItsOwnOnlyName(): void {
		$calendar = new CalendarYear(calendarName: 'nl-holidays', year: 2026);

		$this->assertSame(expected: ['nl-holidays'], actual: $calendar->names());
		$this->assertSame(expected: 2026, actual: $calendar->year);
	}//end testASingleNameIsItsOwnOnlyName()

	/**
	 * A composite splits on commas and every name is trimmed.
	 *
	 * @return void
	 */
	public function testACompositeSplitsAndTrimsItsNames(): void {
		$calendar = new CalendarYear(calendarName: 'nl-holidays,  office-closures ,company-days', year: 2026);

		$this->assertSame(expected: ['nl-holidays', 'office-closures', 'company-days'], actual: $calendar->names());
	}//end testACompositeSplitsAndTrimsItsNames()

	/**
	 * Empty parts are left out, and the names keep the position they had.
	 *
	 * @return void
	 */
	public function testEmptyPartsAreLeftOutAndPositionsKept(): void {
		$calendar = new CalendarYear(calendarName: 'a, ,b,', year: 2027);

		$this->assertSame(expected: [0 => 'a', 2 => 'b'], actual: $calendar->names());
		$this->assertSame(expected: [], actual: (new CalendarYear(calendarName: '', year: 2027))->names());
	}//end testEmptyPartsAreLeftOutAndPositionsKept()
}//end class
