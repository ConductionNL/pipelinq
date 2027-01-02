<?php

/**
 * Parity tests for AbTestStatistics against src/services/abTest.js.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\AbTestStatistics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The expected values below were computed by running `chiSquarePValue()` and
 * `erfc()` from `src/services/abTest.js` in node on the same inputs, so a
 * difference between the browser and the server answer fails here.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
class AbTestStatisticsTest extends TestCase {
	/**
	 * Fixtures: the four counts and the p-value abTest.js answers.
	 *
	 * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: float|null}>
	 */
	public static function pValueFixtures(): array {
		return [
			'clear winner' => [50, 1000, 80, 1000, 0.006506701683122507],
			'no difference' => [10, 500, 12, 500, 0.6663443360956642],
			'strong difference' => [120, 600, 60, 600, 0.0000012318627368168578],
			'unequal sizes' => [7, 700, 21, 650, 0.004057832594827282],
			'every mail clicked' => [500, 500, 400, 500, 0.0],
			'no clicks at all' => [0, 500, 0, 500, null],
			'nothing delivered' => [5, 0, 5, 100, null],
			'more clicks than deliveries' => [30, 20, 1, 100, null],
			'vitest fixture one' => [60, 600, 12, 600, 5.4091743306727835e-9],
			'vitest fixture two' => [30, 500, 31, 500, 0.8948811968232554],
			'vitest fixture three' => [10, 100, 20, 100, 0.04767024215002069],
			'no non-clicks at all' => [10, 10, 5, 5, null],
		];
	}//end pValueFixtures()

	/**
	 * The server p-value equals the browser's for the same counts.
	 *
	 * @param int        $aClicks    Variant A clicks.
	 * @param int        $aDelivered Variant A delivered.
	 * @param int        $bClicks    Variant B clicks.
	 * @param int        $bDelivered Variant B delivered.
	 * @param float|null $expected   The browser's answer.
	 *
	 * @return void
	 */
	#[DataProvider('pValueFixtures')]
	public function testThePValueEqualsTheBrowsers(int $aClicks, int $aDelivered, int $bClicks, int $bDelivered, ?float $expected): void {
		$actual = (new AbTestStatistics())->chiSquarePValue(
			a: ['clicked' => $aClicks, 'delivered' => $aDelivered],
			b: ['clicked' => $bClicks, 'delivered' => $bDelivered]
		);

		if ($expected === null) {
			$this->assertNull($actual);
			return;
		}

		$this->assertEqualsWithDelta($expected, $actual, 1e-12);
	}//end testThePValueEqualsTheBrowsers()

	/**
	 * erfc matches the browser's approximation, negative inputs included.
	 *
	 * @return void
	 */
	public function testErfcEqualsTheBrowsers(): void {
		$statistics = new AbTestStatistics();
		$fixtures   = [
			[-1.2, 1.9103140355062125],
			[0.0, 0.999999999],
			[0.5, 0.4794999836952528],
			[1.0, 0.15729931025241006],
			[2.5, 0.0004070354633940454],
		];
		foreach ($fixtures as [$x, $expected]) {
			$this->assertEqualsWithDelta($expected, $statistics->erfc($x), 1e-12, 'erfc(' . $x . ')');
		}
	}//end testErfcEqualsTheBrowsers()

	/**
	 * A variant's stats read its totals, with a zero rate without deliveries.
	 *
	 * @return void
	 */
	public function testVariantStatsReadTheTotals(): void {
		$statistics = new AbTestStatistics();

		$this->assertSame(
			['delivered' => 400, 'clicked' => 30, 'clickRate' => 0.075],
			$statistics->variantStats(['totals' => ['delivered' => 400, 'clicked' => 30]])
		);
		$this->assertSame(
			['delivered' => 0, 'clicked' => 0, 'clickRate' => 0.0],
			$statistics->variantStats(['totals' => 'not a list'])
		);
	}//end testVariantStatsReadTheTotals()

	/**
	 * The higher click rate wins; a tie names no variant.
	 *
	 * @return void
	 */
	public function testHigherVariantNamesTheBetterClickRate(): void {
		$statistics = new AbTestStatistics();

		$this->assertSame('a', $statistics->higherVariant(['clickRate' => 0.2], ['clickRate' => 0.1]));
		$this->assertSame('b', $statistics->higherVariant(['clickRate' => 0.1], ['clickRate' => 0.2]));
		$this->assertNull($statistics->higherVariant(['clickRate' => 0.1], ['clickRate' => 0.1]));
	}//end testHigherVariantNamesTheBetterClickRate()
}//end class
