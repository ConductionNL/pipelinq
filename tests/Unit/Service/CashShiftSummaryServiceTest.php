<?php

/**
 * CashShiftSummaryService: unreadable shifts and shifts without a till day.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CashShiftService;
use OCA\Pipelinq\Service\CashShiftSummaryService;
use OCP\AppFramework\OCS\OCSNotFoundException;
use PHPUnit\Framework\TestCase;

/**
 * The summary service over a mocked shift service.
 *
 * @covers \OCA\Pipelinq\Service\CashShiftSummaryService
 */
class CashShiftSummaryServiceTest extends TestCase {

	/**
	 * A shift that cannot be found is left out of the summaries.
	 *
	 * @return void
	 */
	public function testAnUnreadableShiftIsLeftOut(): void {
		$shifts = $this->createMock(CashShiftService::class);
		$shifts->method('fetchShift')->willReturnCallback(
			static function (string $id): array {
				if ($id === 'gone') {
					throw new OCSNotFoundException('Shift not found');
				}

				return ['status' => 'open', 'floatAmount' => 100];
			}
		);
		$shifts->method('fetchByShift')->willReturn([]);

		$summaries = (new CashShiftSummaryService($shifts))->summarise(shiftIds: ['gone', 's-1', '', 's-1']);

		$this->assertSame(['s-1'], array_keys($summaries));
		$this->assertSame('open', $summaries['s-1']['outcome']);
		$this->assertSame(100.0, $summaries['s-1']['floatAmount']);
	}//end testAnUnreadableShiftIsLeftOut()

	/**
	 * A shift without a drawer has no Z reports, and none are read.
	 *
	 * @return void
	 */
	public function testAShiftWithoutADrawerHasNoZReports(): void {
		$shifts = $this->createMock(CashShiftService::class);
		$shifts->method('fetchShift')->willReturn(['status' => 'closed', 'floatAt' => '2026-12-01T08:00:00Z']);
		$shifts->method('fetchByShift')->willReturn([]);
		$shifts->expects($this->never())->method('fetchWhere');

		$summary = (new CashShiftSummaryService($shifts))->shiftSummary(shiftId: 's-1');

		$this->assertSame([], $summary['zReports']);
		$this->assertSame('counted', $summary['outcome']);
		$this->assertSame([['id' => 'sales', 'count' => 0]], $summary['sales']);
	}//end testAShiftWithoutADrawerHasNoZReports()

	/**
	 * Only the Z reports of the drawer's own till and of the shift's day are listed: another
	 * till, a report without a till and a report of another day are left out.
	 *
	 * @return void
	 */
	public function testOnlyTheDrawersOwnZReportsOfTheDayAreListed(): void {
		$shifts = $this->createMock(CashShiftService::class);
		$shifts->method('fetchShift')->willReturn(['status' => 'closed', 'drawer' => 'Balie 3, stadskantoor', 'floatAt' => '2026-12-01T08:00:00Z']);
		$shifts->method('fetchByShift')->willReturn([]);
		$shifts->method('fetchWhere')->willReturn([
			['id' => 'z-1', 'reference' => 'Z1', 'reportDate' => '2026-12-01T18:00:00Z', 'terminalId' => ' Balie 3 '],
			['id' => 'z-2', 'reference' => 'Z2', 'reportDate' => '2026-12-01T18:00:00Z', 'terminalId' => 'Balie 4'],
			['id' => 'z-3', 'reference' => 'Z3', 'reportDate' => '2026-12-01T18:00:00Z', 'terminalId' => ''],
			['id' => 'z-4', 'reference' => 'Z4', 'reportDate' => '2026-12-02T18:00:00Z', 'terminalId' => 'Balie 3'],
		]);

		$summary = (new CashShiftSummaryService($shifts))->shiftSummary(shiftId: 's-1');

		$this->assertSame(
			[['id' => 'z-1', 'reference' => 'Z1', 'reportDate' => '2026-12-01T18:00:00Z', 'terminalId' => 'Balie 3']],
			$summary['zReports']
		);
	}//end testOnlyTheDrawersOwnZReportsOfTheDayAreListed()
}//end class
