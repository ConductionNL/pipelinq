<?php

/**
 * Deleting a manager override puts the calculated figure back in the roll-up.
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
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#scenario-delete-override-reverts-to-calculated-amount-req-frc-006-06
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ExchangeRateService;
use OCA\Pipelinq\Service\ForecastOverrideService;
use OCA\Pipelinq\Service\ForecastRollupService;
use OCA\Pipelinq\Service\ForecastService;
use OCA\Pipelinq\Service\QuotaService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An override of 75K to 60K is read back as 60K; once it is deleted the same roll-up reads 75K again.
 */
class ForecastOverrideRevertTest extends TestCase {

	/**
	 * The roll-up reads 60K with the override and 75K again after its deletion.
	 *
	 * @return void
	 */
	public function testDeletingTheOverrideRestoresTheCalculatedAmount(): void {
		$store = [['uuid' => 'ov-1', 'override_amount' => 60000, 'reason' => 'Deal slipped']];

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $a, string $k, string $d = ''): string {
				return in_array($k, ['register', 'forecastOverride_schema'], true) === true ? 'configured' : $d;
			}
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$store): array {
				return $config['filters']['category'] === 'commit' ? $store : [];
			}
		);
		$objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			static function () use (&$store): bool {
				$store = [];
				return true;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$forecast = new ForecastService(
			appConfig: $appConfig,
			quotaService: $this->createMock(QuotaService::class),
			rollup: new ForecastRollupService(exchangeRate: new ExchangeRateService(appConfig: $appConfig)),
			logger: $logger,
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
		$overrides = new ForecastOverrideService(
			appConfig: $appConfig,
			forecastService: $forecast,
			logger: $logger,
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		$figures = ['commit' => 75000.0, 'original_commit' => 75000.0, 'best_case' => 0.0, 'original_best_case' => 0.0];
		$scope = ['owner_id' => 'rep-1', 'period_id' => '2026-Q4', 'level' => 'rep'];

		$this->assertSame(60000.0, $forecast->applyOverrides(figures: $figures, scope: $scope)['commit']);
		$this->assertTrue($overrides->deleteOverride('ov-1'));
		$this->assertSame(75000.0, $forecast->applyOverrides(figures: $figures, scope: $scope)['commit']);

	}//end testDeletingTheOverrideRestoresTheCalculatedAmount()
}//end class
