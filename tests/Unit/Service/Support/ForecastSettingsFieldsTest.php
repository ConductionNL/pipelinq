<?php

/**
 * Tests for the ForecastSettingsFields table.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ForecastSettingsFields;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The plain forecast settings: their save order, bounds and the reads of the schedule and accuracy values.
 */
#[CoversClass(ForecastSettingsFields::class)]
class ForecastSettingsFieldsTest extends TestCase {
	public function testTheFieldsSaveInOrderWithTheirBounds(): void {
		$this->assertSame(
			expected: [
				'commit_threshold',
				'pipeline_target',
				'generation_timezone',
				'generation_day',
				'generation_hour',
				'accuracy_green',
				'accuracy_amber',
				'at_risk_percent',
				'at_risk_days',
			],
			actual: array_keys(ForecastSettingsFields::FIELDS)
		);
		$this->assertSame(expected: [1, 7], actual: [ForecastSettingsFields::FIELDS['generation_day']['min'], ForecastSettingsFields::FIELDS['generation_day']['max']]);
		$this->assertSame(expected: [0, 23], actual: [ForecastSettingsFields::FIELDS['generation_hour']['min'], ForecastSettingsFields::FIELDS['generation_hour']['max']]);
		$this->assertSame(expected: 'forecast_commit_threshold', actual: ForecastSettingsFields::FIELDS['commit_threshold']['key']);
		$this->assertSame(expected: 'float', actual: ForecastSettingsFields::FIELDS['accuracy_green']['type']);
	}

	public function testScheduleReadsTheDefaultsWhenNothingIsStored(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => $default);

		$this->assertSame(
			expected: [
				'commit_threshold' => 50000,
				'pipeline_target' => 0,
				'generation_timezone' => 'UTC',
				'generation_day' => 1,
				'generation_hour' => 6,
			],
			actual: (new ForecastSettingsFields(appConfig: $config))->schedule()
		);
	}

	public function testScheduleReadsTheStoredValues(): void {
		$stored = ['forecast_commit_threshold' => 12000, 'pipeline_target' => 99, 'forecast_generation_day' => 3, 'forecast_generation_hour' => 22];
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $stored[$key] ?? $default);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => $key === 'forecast_generation_timezone' ? 'Europe/Amsterdam' : $default);

		$schedule = (new ForecastSettingsFields(appConfig: $config))->schedule();

		$this->assertSame(expected: 12000, actual: $schedule['commit_threshold']);
		$this->assertSame(expected: 99, actual: $schedule['pipeline_target']);
		$this->assertSame(expected: 'Europe/Amsterdam', actual: $schedule['generation_timezone']);
		$this->assertSame(expected: 3, actual: $schedule['generation_day']);
		$this->assertSame(expected: 22, actual: $schedule['generation_hour']);
	}

	public function testAccuracyReadsTheDefaultsAndTheStoredValues(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $key === 'forecast_at_risk_days' ? 14 : $default);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => $key === 'forecast_accuracy_amber' ? '0.6' : $default);

		$this->assertSame(
			expected: [
				'accuracy_green' => '0.9',
				'accuracy_amber' => '0.6',
				'at_risk_percent' => 90,
				'at_risk_days' => 14,
			],
			actual: (new ForecastSettingsFields(appConfig: $config))->accuracy()
		);
	}
}//end class
