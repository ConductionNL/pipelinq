<?php

/**
 * Unit tests for how ForecastService applies manager overrides to roll-up figures.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ExchangeRateService;
use OCA\Pipelinq\Service\ForecastRollupService;
use OCA\Pipelinq\Service\ForecastService;
use OCA\Pipelinq\Service\QuotaService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that an override changes the presented figure and nothing underneath it.
 */
class ForecastServiceOverridesTest extends TestCase {
	/**
	 * Build a service whose override query answers with the given rows per category.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsByCategory The override rows per category.
	 * @param array<int, array<string, mixed>>                $seenFilters    Receives the filters of every query.
	 * @param ObjectServiceInterface|null                     $objects        Receives the object service double.
	 *
	 * @return ForecastService
	 */
	private function service(array $rowsByCategory, array &$seenFilters, ?ObjectServiceInterface &$objects = null): ForecastService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $a, string $k, string $d = ''): string {
				if (in_array($k, ['register', 'forecastOverride_schema'], true) === true) {
					return 'configured';
				}

				return $d;
			}
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($rowsByCategory, &$seenFilters): array {
				$seenFilters[] = $config['filters'];
				return ($rowsByCategory[$config['filters']['category']] ?? []);
			}
		);

		return new ForecastService(
			appConfig: $appConfig,
			quotaService: $this->createMock(QuotaService::class),
			rollup: new ForecastRollupService(exchangeRate: new ExchangeRateService(appConfig: $appConfig)),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	/**
	 * An override replaces the presented commit; the original figure stays beside it and nothing is written.
	 *
	 * @return void
	 */
	public function testAnOverrideChangesThePresentedFigureAndKeepsTheOriginal(): void {
		$seen = [];
		$objects = null;
		$service = $this->service(
			rowsByCategory: ['commit' => [['uuid' => 'ov-1', 'override_amount' => 60000, 'reason' => 'Deal slipped']]],
			seenFilters: $seen,
			objects: $objects
		);
		$objects->expects($this->never())->method('saveObject');

		$figures = [
			'commit' => 75000.0,
			'original_commit' => 75000.0,
			'best_case' => 90000.0,
			'original_best_case' => 90000.0,
		];
		$scope = ['owner_id' => 'rep-1', 'period_id' => '2026-Q4', 'level' => 'rep'];
		$result = $service->applyOverrides(figures: $figures, scope: $scope);

		$this->assertSame(60000.0, $result['commit']);
		$this->assertSame(75000.0, $result['original_commit']);
		$this->assertSame('ov-1', $result['commit_override_id']);
		$this->assertSame('Deal slipped', $result['commit_override_reason']);
		$this->assertSame(90000.0, $result['best_case']);
		$this->assertSame(90000.0, $result['original_best_case']);
		$this->assertSame('rep-1', $seen[0]['override_owner_id']);
		$this->assertSame('2026-Q4', $seen[0]['period_id']);
	}//end testAnOverrideChangesThePresentedFigureAndKeepsTheOriginal()

	/**
	 * Without an override row the figures come back untouched, as after the override is deleted.
	 *
	 * @return void
	 */
	public function testWithoutAnOverrideTheFiguresStandAsCalculated(): void {
		$seen = [];
		$service = $this->service(rowsByCategory: [], seenFilters: $seen);

		$figures = ['commit' => 75000.0, 'original_commit' => 75000.0, 'best_case' => 1.0, 'original_best_case' => 1.0];
		$result = $service->applyOverrides(
			figures: $figures,
			scope: ['owner_id' => 'rep-1', 'period_id' => '2026-Q4', 'level' => 'rep']
		);

		$this->assertSame($figures, $result);
		$this->assertSame(['commit', 'best_case'], array_column($seen, 'category'));
	}//end testWithoutAnOverrideTheFiguresStandAsCalculated()

	/**
	 * A division-level override is looked up at its own level and replaces the division figure.
	 *
	 * @return void
	 */
	public function testADivisionOverrideIsLookedUpAtDivisionLevel(): void {
		$seen = [];
		$service = $this->service(
			rowsByCategory: ['commit' => [['uuid' => 'ov-9', 'override_amount' => 700000, 'reason' => 'Macro headwinds']]],
			seenFilters: $seen
		);

		$result = $service->applyOverrides(
			figures: ['commit' => 750000.0, 'original_commit' => 750000.0, 'best_case' => 0.0, 'original_best_case' => 0.0],
			scope: ['owner_id' => 'north', 'period_id' => '2026-Q4', 'level' => 'division']
		);

		$this->assertSame(700000.0, $result['commit']);
		$this->assertSame(750000.0, $result['original_commit']);
		$this->assertSame('division', $seen[0]['level']);
		$this->assertSame('north', $seen[0]['override_owner_id']);
	}//end testADivisionOverrideIsLookedUpAtDivisionLevel()
}//end class
