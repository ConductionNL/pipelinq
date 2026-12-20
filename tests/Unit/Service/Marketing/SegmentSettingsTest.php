<?php

/**
 * Unit tests for SegmentSettings: the app-config slugs and the size-estimate cache.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\SegmentObjectStore;
use OCA\Pipelinq\Service\Marketing\SegmentSettings;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for SegmentSettings.
 */
class SegmentSettingsTest extends TestCase {

	/**
	 * Settings over a fixed app config and one cache.
	 *
	 * @param array<string, string> $config The app-config values.
	 * @param ICache|null           $cache  The cache, or null when none can be made.
	 *
	 * @return SegmentSettings
	 */
	private function settings(array $config, ?ICache $cache): SegmentSettings {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($config[$key] ?? $default)
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		if ($cache === null) {
			$factory->method('createDistributed')->willThrowException(new \Exception('no redis'));
			$factory->method('createLocal')->willThrowException(new \Exception('no apcu'));
		} else {
			$factory->method('createDistributed')->willReturn($cache);
		}

		return new SegmentSettings($appConfig, $factory, $this->createMock(LoggerInterface::class));
	}//end settings()

	/**
	 * Unset keys fall back to the defaults; set keys win, first key first.
	 *
	 * @return void
	 */
	public function testSlugs(): void {
		$defaults = $this->settings([], null);
		$this->assertSame('pipelinq', $defaults->registerSlug());
		$this->assertSame('segment', $defaults->segmentSchemaSlug());
		$this->assertNull($defaults->configuredSlug(['customer_schema', 'client_schema']));

		$set = $this->settings(['register' => 'crm', 'segment_schema' => 'seg', 'client_schema' => 'klant'], null);
		$this->assertSame('crm', $set->registerSlug());
		$this->assertSame('seg', $set->segmentSchemaSlug());
		$this->assertSame('klant', $set->configuredSlug(['customer_schema', 'client_schema']));
	}//end testSlugs()

	/**
	 * The estimate read: no cache, ints, numeric strings and misses.
	 *
	 * @return void
	 */
	public function testCachedEstimate(): void {
		$this->assertNull($this->settings([], null)->cachedEstimate('s1'));
		$answers = [[12, 12], ['7', 7], ['3.9', 3], [null, null], ['x', null], [[1], null]];
		foreach ($answers as $i => [$stored, $expected]) {
			$cache = $this->createMock(ICache::class);
			$cache->expects($this->once())->method('get')->with('estimate:s1')->willReturn($stored);
			$this->assertSame($expected, $this->settings([], $cache)->cachedEstimate('s1'), 'case ' . $i);
		}
	}//end testCachedEstimate()

	/**
	 * The estimate is cached for the configured TTL, 3600s when it is unset or invalid.
	 *
	 * @return void
	 */
	public function testCacheEstimateTtl(): void {
		$ttls = [[null, 3600], ['120', 120], ['0', 0], ['-5', 3600], ['', 3600], ['abc', 3600]];
		foreach ($ttls as $i => [$configured, $expected]) {
			$config = [];
			if ($configured !== null) {
				$config['segment.estimate_ttl_seconds'] = $configured;
			}

			$cache = $this->createMock(ICache::class);
			$cache->expects($this->once())->method('set')->with('estimate:s1', 9, $expected);
			$this->settings($config, $cache)->cacheEstimate('s1', 9);
			$this->addToAssertionCount(1);
		}

		$this->settings([], null)->cacheEstimate('s1', 9);
	}//end testCacheEstimateTtl()

	/**
	 * A save that answered null is refused; a saved row passes.
	 *
	 * @return void
	 */
	public function testRequireSaved(): void {
		$store = new SegmentObjectStore($this->createMock(LoggerInterface::class));
		$store->requireSaved(['id' => 's1']);

		$this->expectException(RuntimeException::class);
		$store->requireSaved(null);
	}//end testRequireSaved()
}//end class
