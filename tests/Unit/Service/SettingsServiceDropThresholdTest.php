<?php

/**
 * SettingsService: the relationship types list.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\DefaultPipelineService;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The pipeline value drop threshold reads empty (off) by default, stores a
 * whole percentage and refuses anything else without changing the stored value.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Alert\PipelineValueDropAlert::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsValueGuard::class)]
class SettingsServiceDropThresholdTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	/**
	 * Service under test.
	 *
	 * @var SettingsService
	 */
	private SettingsService $service;

	/**
	 * Build the service over an in-memory app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			callback: function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$this->service = new SettingsService(
			appConfig: $appConfig,
			config: $this->createMock(originalClassName: IConfig::class),
			settingsLoadService: $this->createMock(originalClassName: SettingsLoadService::class),
			pipelineService: $this->createMock(originalClassName: DefaultPipelineService::class),
			skillService: $this->createMock(originalClassName: DefaultSkillService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Without a stored value the threshold reads empty: no alert.
	 *
	 * @return void
	 */
	public function testTheThresholdDefaultsToEmpty(): void {
		$this->assertSame(expected: '', actual: $this->service->getSettings()['alert_pipeline_drop_percent']);
	}//end testTheThresholdDefaultsToEmpty()

	/**
	 * A whole percentage is stored, and empty switches the alert off again.
	 *
	 * @return void
	 */
	public function testAPercentageIsStoredAndEmptyClearsIt(): void {
		$this->assertSame(expected: '20', actual: $this->service->updateSettings(['alert_pipeline_drop_percent' => '20'])['alert_pipeline_drop_percent']);
		$this->assertSame(expected: '', actual: $this->service->updateSettings(['alert_pipeline_drop_percent' => ''])['alert_pipeline_drop_percent']);
	}//end testAPercentageIsStoredAndEmptyClearsIt()

	/**
	 * Out of range or not a whole number is refused; the stored value stays.
	 *
	 * @return void
	 */
	public function testAValueOutOfRangeIsRefused(): void {
		$this->store['alert_pipeline_drop_percent'] = '20';

		foreach (['0', '101', '2.5', 'abc'] as $value) {
			try {
				$this->service->updateSettings(['alert_pipeline_drop_percent' => $value]);
				$this->fail(message: $value . ' must be refused');
			} catch (UnexpectedValueException $e) {
				$this->assertSame(expected: 'Enter a number from 1 to 100, or leave it empty', actual: $e->getMessage());
			}
		}

		$this->assertSame(expected: '20', actual: $this->store['alert_pipeline_drop_percent']);
	}//end testAValueOutOfRangeIsRefused()
}//end class
