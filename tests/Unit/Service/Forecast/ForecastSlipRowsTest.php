<?php

/**
 * Unit tests for ForecastSlipRows.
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

use OCA\Pipelinq\Service\Forecast\ForecastSlipRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the slipped-deals rows.
 *
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */
#[CoversClass(ForecastSlipRows::class)]
class ForecastSlipRowsTest extends TestCase {

	/**
	 * A lead that slipped on a day, for that reason, out of a close date.
	 *
	 * @param string $id     The lead id
	 * @param string $from   The day it slipped from
	 * @param string $reason The slip reason
	 * @param string $close The expected close date
	 *
	 * @return array<string, string> The lead
	 */
	private function lead(string $id, string $from, string $reason, string $close=''): array {
		return [
			'id'                => $id,
			'title'             => 'Deal '.$id,
			'slipped_from'      => $from,
			'expectedCloseDate' => $close,
			'slip_reason'       => $reason,
			'slipped_at'        => substr($from.'T09:00:00', 0, 19),
		];

	}//end lead()

	/**
	 * A quarter runs from its first day to the first day after it, the fourth into the next year.
	 *
	 * @return void
	 */
	public function testAQuarterRunsToTheFirstDayAfterIt(): void {
		$slips = new ForecastSlipRows();

		$first = $slips->periodBounds(periodId: 'Q1-2027');
		$fourth = $slips->periodBounds(periodId: 'Q4-2027');

		$this->assertSame(expected: ['start' => '2027-01-01', 'end' => '2027-04-01'], actual: $first);
		$this->assertSame(expected: ['start' => '2027-10-01', 'end' => '2028-01-01'], actual: $fourth);
		$this->assertNull(actual: $slips->periodBounds(periodId: 'next quarter'));

	}//end testAQuarterRunsToTheFirstDayAfterIt()

	/**
	 * Only deals with a reason that slipped out of the quarter are listed, latest slip first.
	 *
	 * @return void
	 */
	public function testOnlySlipsWithAReasonInTheQuarterAreListedLatestFirst(): void {
		$leads = [
			$this->lead(id: 'a', from: '2027-01-20T10:00:00', reason: ' Budget ', close: '2027-05-01'),
			$this->lead(id: 'b', from: '2027-03-30', reason: 'Legal', close: '2027-04-15'),
			$this->lead(id: 'c', from: '2027-02-01', reason: ''),
			$this->lead(id: 'd', from: '2027-04-01', reason: 'Late'),
			['@self' => ['id' => 'e'], 'slipped_from' => '2027-02-10', 'slip_reason' => 'Scope', 'slipped_at' => '2027-02-10T09:00:00'],
		];

		$rows = (new ForecastSlipRows())->rows(leads: $leads, periodId: 'Q1-2027');

		$this->assertSame(expected: ['b', 'e', 'a'], actual: array_column(array: $rows, column_key: 'id'));
		$this->assertSame(expected: 'Budget', actual: $rows[2]['reason']);
		$this->assertSame(expected: '2027-01-20', actual: $rows[2]['slippedFrom']);
		$this->assertSame(expected: '2027-05-01', actual: $rows[2]['closeDate']);

	}//end testOnlySlipsWithAReasonInTheQuarterAreListedLatestFirst()

	/**
	 * An unreadable period lists nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadablePeriodListsNothing(): void {
		$this->assertSame(expected: [], actual: (new ForecastSlipRows())->rows(leads: [['slip_reason' => 'x']], periodId: ''));

	}//end testAnUnreadablePeriodListsNothing()
}//end class
