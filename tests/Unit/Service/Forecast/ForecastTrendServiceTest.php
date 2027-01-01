<?php

/**
 * Unit tests for ForecastTrendService.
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

use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;
use OCA\Pipelinq\Service\FiscalPeriodService;
use OCA\Pipelinq\Service\Forecast\ForecastSlipReader;
use OCA\Pipelinq\Service\Forecast\ForecastTrendMath;
use OCA\Pipelinq\Service\Forecast\ForecastTrendService;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the forecast trend answer.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
#[CoversClass(ForecastTrendService::class)]
#[UsesClass(ForecastTrendMath::class)]
#[UsesClass(FiscalPeriodService::class)]
class ForecastTrendServiceTest extends TestCase {

	/**
	 * The trend reads the current quarter, names the sellers and scores last quarter.
	 *
	 * @return void
	 */
	public function testTheTrendNamesTheSellersAndScoresTheQuarterBefore(): void {
		$periods = new FiscalPeriodService();
		$current = $periods->currentPeriodId();
		$previous = (new ForecastTrendMath())->previousPeriodId(periodId: $current);
		$asked = [];
		$export = $this->createStub(type: ForecastExportServiceInterface::class);
		$export->method(constraint: 'exportSnapshots')->willReturnCallback(
			callback: static function (string $periodId, string $level, ?string $ownerId) use (&$asked, $current): array {
				$asked[] = [$periodId, $level, $ownerId];
				if ($periodId === $current) {
					return ['snapshots' => [
						['owner_id' => 'ann', 'as_of_date' => '2027-01-04', 'commit' => 100],
						['owner_id' => 'ann', 'as_of_date' => '2027-01-11', 'commit' => 160],
					], 'total' => 2, 'limit' => 100, 'offset' => 0];
				}

				return ['snapshots' => [
					['owner_id' => 'ann', 'as_of_date' => '2026-10-05', 'commit' => 400, 'closed_won' => 0],
					['owner_id' => 'ann', 'as_of_date' => '2026-12-28', 'commit' => 0, 'closed_won' => 300],
				], 'total' => 2, 'limit' => 200, 'offset' => 0];
			}
		);
		$user = $this->createStub(type: IUser::class);
		$user->method(constraint: 'getDisplayName')->willReturn(value: 'Ann Jansen');
		$users = $this->createStub(type: IUserManager::class);
		$users->method(constraint: 'get')->willReturn(value: $user);

		$slips = $this->createStub(type: ForecastSlipReader::class);
		$slips->method(constraint: 'slipped')->willReturn(value: [['id' => 'l1']]);
		$service = new ForecastTrendService(export: $export, periods: $periods, math: new ForecastTrendMath(), users: $users, slips: $slips);
		$answer = $service->trend(level: 'team', ownerId: null);

		$this->assertSame(expected: $current, actual: $answer['periodId']);
		$this->assertSame(expected: [[$current, 'team', null], [$previous, 'rep', null]], actual: $asked);
		$this->assertSame(expected: ['2027-01-04', '2027-01-11'], actual: array_column(array: $answer['series'], column_key: 'date'));
		$this->assertSame(expected: 'Ann Jansen', actual: $answer['movements'][0]['name']);
		$this->assertSame(expected: 60.0, actual: $answer['movements'][0]['amount']);
		$this->assertSame(expected: 0.75, actual: $answer['accuracy'][0]['score']);
		$this->assertSame(expected: [['id' => 'l1']], actual: $answer['slips']);

	}//end testTheTrendNamesTheSellersAndScoresTheQuarterBefore()

	/**
	 * A seller the user manager does not know keeps their id as the name.
	 *
	 * @return void
	 */
	public function testAnUnknownSellerKeepsTheirIdAsTheName(): void {
		$export = $this->createStub(type: ForecastExportServiceInterface::class);
		$snapshots = [
			['owner_id' => 'gone', 'as_of_date' => '2027-01-04', 'commit' => 10],
			['owner_id' => 'gone', 'as_of_date' => '2027-01-11', 'commit' => 40],
		];
		$export->method(constraint: 'exportSnapshots')->willReturn(value: ['snapshots' => $snapshots, 'total' => 2, 'limit' => 100, 'offset' => 0]);
		$users = $this->createStub(type: IUserManager::class);
		$users->method(constraint: 'get')->willReturn(value: null);

		$slips = $this->createStub(type: ForecastSlipReader::class);
		$slips->method(constraint: 'slipped')->willReturn(value: [['id' => 'l1']]);
		$periods = new FiscalPeriodService();
		$service = new ForecastTrendService(export: $export, periods: $periods, math: new ForecastTrendMath(), users: $users, slips: $slips);
		$answer = $service->trend(level: 'rep', ownerId: 'gone');

		$this->assertSame(expected: 'gone', actual: $answer['movements'][0]['name']);

	}//end testAnUnknownSellerKeepsTheirIdAsTheName()
}//end class
