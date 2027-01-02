<?php

/**
 * ForecastSlipRule: impossible close dates never slip.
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

use OCA\Pipelinq\Service\FiscalPeriodService;
use OCA\Pipelinq\Service\ForecastSlipRule;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The slip rule over a mocked fiscal calendar.
 */
#[CoversClass(\OCA\Pipelinq\Service\ForecastSlipRule::class)]
class ForecastSlipRuleTest extends TestCase {

	/**
	 * A close date shaped like a date but not on the calendar is no date, so nothing slips.
	 *
	 * @return void
	 */
	public function testAnImpossibleCloseDateNeverSlips(): void {
		$periods = $this->createMock(FiscalPeriodService::class);
		$periods->expects($this->never())->method('periodIdFor');
		$rule = new ForecastSlipRule($periods);

		$this->assertFalse(
			$rule->slips(
				oldData: ['expectedCloseDate' => '2026-02-30'],
				newData: ['forecast_category' => 'commit', 'expectedCloseDate' => '2026-09-01']
			)
		);
		$this->assertFalse(
			$rule->slips(
				oldData: ['expectedCloseDate' => '2026-03-31'],
				newData: ['forecast_category' => 'best_case', 'expectedCloseDate' => '2026-13-01']
			)
		);
	}//end testAnImpossibleCloseDateNeverSlips()
}//end class
