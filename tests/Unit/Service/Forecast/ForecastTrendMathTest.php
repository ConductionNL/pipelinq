<?php

/**
 * Unit tests for ForecastTrendMath.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Forecast
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Forecast;

use OCA\Pipelinq\Service\Forecast\ForecastTrendMath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the forecast trend figures.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
#[CoversClass(ForecastTrendMath::class)]
class ForecastTrendMathTest extends TestCase {

	/**
	 * Two sellers on the same Monday become one point with the summed amounts.
	 *
	 * @return void
	 */
	public function testTheSeriesSumsSnapshotsByDate(): void {
		$rows = [
			['owner_id' => 'ann', 'as_of_date' => '2027-01-11', 'commit' => 100, 'best_case' => 50, 'pipeline' => 10, 'closed_won' => 5],
			['owner_id' => 'bob', 'as_of_date' => '2027-01-04', 'commit' => 1, 'best_case' => 2, 'pipeline' => 3, 'closed_won' => 4],
			['owner_id' => 'bob', 'as_of_date' => '2027-01-11', 'commit' => 20, 'best_case' => 0, 'pipeline' => 5, 'closed_won' => 0],
		];

		$series = (new ForecastTrendMath())->seriesByDate(snapshots: $rows);

		$this->assertSame(expected: ['2027-01-04', '2027-01-11'], actual: array_column($series, 'date'));
		$this->assertSame(expected: 120.0, actual: $series[1]['commit']);
		$this->assertSame(expected: 50.0, actual: $series[1]['best_case']);
		$this->assertSame(expected: 15.0, actual: $series[1]['pipeline']);
		$this->assertSame(expected: 5.0, actual: $series[1]['closed_won']);

	}//end testTheSeriesSumsSnapshotsByDate()

	/**
	 * A commit that rose or fell between the last two dates is a movement, biggest first.
	 *
	 * @return void
	 */
	public function testMovementsCompareTheLastTwoDatesBiggestFirst(): void {
		$rows = [
			['owner_id' => 'ann', 'as_of_date' => '2027-01-04', 'commit' => 100],
			['owner_id' => 'bob', 'as_of_date' => '2027-01-04', 'commit' => 300],
			['owner_id' => 'cor', 'as_of_date' => '2027-01-04', 'commit' => 50],
			['owner_id' => 'ann', 'as_of_date' => '2027-01-11', 'commit' => 150],
			['owner_id' => 'bob', 'as_of_date' => '2027-01-11', 'commit' => 100],
			['owner_id' => 'cor', 'as_of_date' => '2027-01-11', 'commit' => 50],
		];

		$moves = (new ForecastTrendMath())->commitMovements(snapshots: $rows);

		$expected = [['owner_id' => 'bob', 'direction' => 'out', 'amount' => 200.0], ['owner_id' => 'ann', 'direction' => 'into', 'amount' => 50.0]];
		$this->assertSame(expected: $expected, actual: $moves);

	}//end testMovementsCompareTheLastTwoDatesBiggestFirst()

	/**
	 * One snapshot date has nothing to compare against.
	 *
	 * @return void
	 */
	public function testOneDateHasNoMovements(): void {
		$rows = [['owner_id' => 'ann', 'as_of_date' => '2027-01-04', 'commit' => 100]];

		$this->assertSame(expected: [], actual: (new ForecastTrendMath())->commitMovements(snapshots: $rows));

	}//end testOneDateHasNoMovements()

	/**
	 * The quarter before wraps over the year and refuses an id it cannot read.
	 *
	 * @return void
	 */
	public function testThePreviousPeriodWrapsOverTheYear(): void {
		$math = new ForecastTrendMath();

		$this->assertSame(expected: 'Q4-2026', actual: $math->previousPeriodId(periodId: 'Q1-2027'));
		$this->assertSame(expected: 'Q2-2027', actual: $math->previousPeriodId(periodId: 'Q3-2027'));
		$this->assertSame(expected: '', actual: $math->previousPeriodId(periodId: '2027-Q3'));

	}//end testThePreviousPeriodWrapsOverTheYear()

	/**
	 * Accuracy sets the first commit against the last closed-won; a seller without two snapshots or a first commit has none.
	 *
	 * @return void
	 */
	public function testAccuracyIsTheFirstCommitAgainstWhatClosed(): void {
		$rows = [
			['owner_id' => 'ann', 'as_of_date' => '2026-12-28', 'commit' => 1000, 'closed_won' => 900],
			['owner_id' => 'ann', 'as_of_date' => '2026-10-05', 'commit' => 400, 'closed_won' => 0],
			['owner_id' => 'bob', 'as_of_date' => '2026-10-05', 'commit' => 500, 'closed_won' => 0],
			['owner_id' => 'cor', 'as_of_date' => '2026-10-05', 'commit' => 0, 'closed_won' => 0],
			['owner_id' => 'cor', 'as_of_date' => '2026-12-28', 'commit' => 0, 'closed_won' => 70],
		];

		$out = (new ForecastTrendMath())->accuracyRows(snapshots: $rows);

		$this->assertSame(expected: [['owner_id' => 'ann', 'weekOneCommit' => 400.0, 'actual' => 900.0, 'score' => 2.25]], actual: $out);

	}//end testAccuracyIsTheFirstCommitAgainstWhatClosed()
}//end class
