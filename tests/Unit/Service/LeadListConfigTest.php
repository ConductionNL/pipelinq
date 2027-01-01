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
use OCA\Pipelinq\Service\LeadPipelineDefault;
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
	 * @param string $stored  The stored value.
	 * @param string $opening The lead pipeline the list opens on.
	 *
	 * @return LeadListConfig
	 */
	private function configWith(string $stored, string $opening = ''): LeadListConfig {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')
			->with('pipelinq', 'lead_stale_threshold_days', '')
			->willReturn($stored);

		$pipelineDefaults = $this->createMock(originalClassName: LeadPipelineDefault::class);
		$pipelineDefaults->method('openingPipelineId')->willReturn($opening);

		return new LeadListConfig(appConfig: $appConfig, pipelineDefaults: $pipelineDefaults);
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
	 * The lead pipeline the list opens on is carried as `defaultPipeline`.
	 *
	 * @return void
	 */
	public function testOpeningPipelineIsCarried(): void {
		$this->assertSame(
			expected: ['lead_stale_threshold_days' => 14, 'defaultPipeline' => 'p-demo'],
			actual: $this->configWith(stored: '', opening: 'p-demo')->values()
		);
	}//end testOpeningPipelineIsCarried()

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
	/**
	 * The values are computed on the app's own pages and on an unknown path.
	 *
	 * @param string $path The request path.
	 *
	 * @return void
	 */
	#[DataProvider('appPaths')]
	public function testAppPagesAreServed(string $path): void {
		$this->assertTrue(condition: $this->configWith(stored: '')->servesPath(path: $path));
	}//end testAppPagesAreServed()

	/**
	 * Another app's page does not pay for the Leads list's values.
	 *
	 * @param string $path The request path.
	 *
	 * @return void
	 */
	#[DataProvider('otherPaths')]
	public function testOtherAppPagesAreNotServed(string $path): void {
		$this->assertFalse(condition: $this->configWith(stored: '')->servesPath(path: $path));
	}//end testOtherAppPagesAreNotServed()

	/**
	 * On this app's pages the values come with the pipeline; on another app's page there are none.
	 *
	 * @return void
	 */
	public function testValuesComeOnlyOnThisAppsPages(): void {
		$config = $this->configWith(stored: '21', opening: 'p2');
		$this->assertSame(
			expected: ['lead_stale_threshold_days' => 21, 'defaultPipeline' => 'p2'],
			actual: $config->valuesForPath(path: '/apps/pipelinq/leads')
		);
		$this->assertSame(expected: [], actual: $config->valuesForPath(path: '/apps/files/'));
	}//end testValuesComeOnlyOnThisAppsPages()

	/**
	 * An app id that merely starts with this app's id is not this app.
	 *
	 * @return void
	 */
	public function testAnAppIdThatStartsWithOursIsNotServed(): void {
		$config = $this->configWith(stored: '');
		$this->assertFalse(condition: $config->servesPath(path: '/apps/pipelinqx/'));
		$this->assertTrue(condition: $config->servesPath(path: '/apps/pipelinq'));
	}//end testAnAppIdThatStartsWithOursIsNotServed()

	/**
	 * Paths of this app's pages.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function appPaths(): array {
		return [
			'unknown' => [''],
			'leads'   => ['/apps/pipelinq/leads'],
			'root'    => ['/apps/pipelinq/'],
		];
	}//end appPaths()

	/**
	 * Paths of other apps' pages.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function otherPaths(): array {
		return [
			'files'     => ['/apps/files/'],
			'dashboard' => ['/apps/dashboard/'],
			'talk'      => ['/call/abc123'],
		];
	}//end otherPaths()
}//end class
