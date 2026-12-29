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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The summary service over a mocked shift service.
 */
#[CoversClass(\OCA\Pipelinq\Service\CashShiftSummaryService::class)]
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
}//end class
