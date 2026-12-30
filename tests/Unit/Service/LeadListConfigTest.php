<?php

/**
 * Unit tests for LeadListConfig.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LeadListConfig;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Leads list's app config values.
 */
#[CoversClass(LeadListConfig::class)]
class LeadListConfigTest extends TestCase {

	/**
	 * A config service whose stale threshold is stored as the given text.
	 *
	 * @param string $stored The stored value.
	 *
	 * @return LeadListConfig
	 */
	private function configWith(string $stored): LeadListConfig {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')
			->with('pipelinq', 'lead_stale_threshold_days', '')
			->willReturn($stored);

		return new LeadListConfig(appConfig: $appConfig);
	}//end configWith()

	/**
	 * A stored positive whole number is the threshold.
	 *
	 * @return void
	 */
	public function testStoredThresholdIsUsed(): void {
		$this->assertSame(expected: ['lead_stale_threshold_days' => 21], actual: $this->configWith(stored: '21')->values());
	}//end testStoredThresholdIsUsed()

	/**
	 * Surrounding whitespace in the stored value is ignored.
	 *
	 * @return void
	 */
	public function testWhitespaceIsTrimmed(): void {
		$this->assertSame(expected: 7, actual: $this->configWith(stored: ' 7 ')->staleThresholdDays());
	}//end testWhitespaceIsTrimmed()

	/**
	 * Anything but a positive whole number falls back to 14 days.
	 *
	 * @param string $stored The stored value.
	 *
	 * @return void
	 */
	#[DataProvider('unusableValues')]
	public function testUnusableValueFallsBackToFourteenDays(string $stored): void {
		$this->assertSame(expected: 14, actual: $this->configWith(stored: $stored)->staleThresholdDays());
	}//end testUnusableValueFallsBackToFourteenDays()

	/**
	 * Stored values that are not a positive whole number.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unusableValues(): array {
		return [
			'unset'    => [''],
			'zero'     => ['0'],
			'negative' => ['-3'],
			'decimal'  => ['2.5'],
			'text'     => ['two weeks'],
		];
	}//end unusableValues()
}//end class
