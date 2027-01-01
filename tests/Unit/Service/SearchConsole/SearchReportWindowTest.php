<?php

/**
 * Unit tests for the date window of the search query report.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\SearchConsole
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\SearchConsole;

use OCA\Pipelinq\Service\SearchConsole\SearchReportWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Valid explicit days win; otherwise the window ends today and spans the default days.
 */
#[CoversClass(SearchReportWindow::class)]
class SearchReportWindowTest extends TestCase {
	/**
	 * The default window ends today (UTC) and starts the default number of days earlier.
	 *
	 * @return void
	 */
	public function testTheDefaultWindowEndsToday(): void {
		$now = strtotime('2026-12-27T23:30:00+00:00');

		$this->assertSame(
			expected: ['2026-11-29', '2026-12-27'],
			actual: (new SearchReportWindow())->between(requested: ['from' => null, 'to' => null], clock: ['now' => $now, 'defaultDays' => 28])
		);
	}//end testTheDefaultWindowEndsToday()

	/**
	 * Explicit valid days win, an inverted range collapses to its end, and a bad date is ignored.
	 *
	 * @return void
	 */
	public function testExplicitDaysWinAndBadOnesAreIgnored(): void {
		$window = new SearchReportWindow();
		$now = strtotime('2026-12-27T00:00:00+00:00');

		$this->assertSame(expected: ['2026-12-01', '2026-12-10'], actual: $window->between(requested: ['from' => '2026-12-01', 'to' => '2026-12-10'], clock: ['now' => $now, 'defaultDays' => 28]));
		$this->assertSame(expected: ['2026-12-10', '2026-12-10'], actual: $window->between(requested: ['from' => '2026-12-20', 'to' => '2026-12-10'], clock: ['now' => $now, 'defaultDays' => 28]));
		$this->assertSame(expected: ['2026-11-29', '2026-12-27'], actual: $window->between(requested: ['from' => '2026-02-30', 'to' => 'soon'], clock: ['now' => $now, 'defaultDays' => 28]));
	}//end testExplicitDaysWinAndBadOnesAreIgnored()

	/**
	 * The day after rolls over month ends.
	 *
	 * @return void
	 */
	public function testDayAfterRollsOver(): void {
		$this->assertSame(expected: '2027-01-01', actual: (new SearchReportWindow())->dayAfter(day: '2026-12-31'));
	}//end testDayAfterRollsOver()
}//end class
