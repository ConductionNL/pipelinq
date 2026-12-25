<?php

/**
 * Unit tests for SchemaMapService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SchemaMapService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClassConstant;

/**
 * Tests for SchemaMapService.
 */
class SchemaMapServiceTest extends TestCase {
	/**
	 * The service under test.
	 *
	 * @var SchemaMapService
	 */
	private SchemaMapService $service;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new SchemaMapService(appConfig: $this->appConfig, logger: $logger);
	}//end setUp()

	/**
	 * Let the app config answer from a key => value list; unknown keys give the default.
	 *
	 * @param array<string, string> $values The stored values.
	 *
	 * @return void
	 */
	private function storeConfig(array $values): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use ($values): string {
				if ($app !== 'pipelinq') {
					return $default;
				}

				return ($values[$key] ?? $default);
			}
		);
	}//end storeConfig()

	/**
	 * Test resolveEntityType returns null for null input.
	 *
	 * @return void
	 */
	public function testResolveEntityTypeReturnsNullForNull(): void {
		$this->appConfig->expects($this->never())->method('getValueString');
		$this->assertNull(actual: $this->service->resolveEntityType(schemaId: null));
	}//end testResolveEntityTypeReturnsNullForNull()

	/**
	 * Test resolveEntityType returns null for empty string.
	 *
	 * @return void
	 */
	public function testResolveEntityTypeReturnsNullForEmpty(): void {
		$this->assertNull(actual: $this->service->resolveEntityType(schemaId: ''));
	}//end testResolveEntityTypeReturnsNullForEmpty()

	/**
	 * Test resolveEntityType resolves client schema.
	 *
	 * @return void
	 */
	public function testResolveEntityTypeResolvesClient(): void {
		$this->storeConfig(values: [
			'client_schema' => '100',
			'contact_schema' => '101',
			'lead_schema' => '102',
			'request_schema' => '103',
			'pipeline_schema' => '104',
		]);

		$this->assertSame(expected: 'client', actual: $this->service->resolveEntityType(schemaId: '100'));
		$this->assertSame(expected: 'lead', actual: $this->service->resolveEntityType(schemaId: '102'));
		$this->assertSame(expected: 'pipeline', actual: $this->service->resolveEntityType(schemaId: '104'));
	}//end testResolveEntityTypeResolvesClient()

	/**
	 * Test resolveEntityType returns null for unknown schema.
	 *
	 * @return void
	 */
	public function testResolveEntityTypeReturnsNullForUnknown(): void {
		$this->storeConfig(values: ['client_schema' => '100']);

		$this->assertNull(actual: $this->service->resolveEntityType(schemaId: '999'));
	}//end testResolveEntityTypeReturnsNullForUnknown()

	/**
	 * Test resolveEntityType caches the schema map: one read per schema key, once.
	 *
	 * @return void
	 */
	public function testResolveEntityTypeCachesMap(): void {
		$keys = count((new ReflectionClassConstant(SchemaMapService::class, 'SCHEMA_MAPPING'))->getValue());
		$this->appConfig->expects($this->exactly(count: $keys))->method('getValueString')->willReturn('');

		// Call twice, should only read the config once.
		$this->service->resolveEntityType(schemaId: '100');
		$this->service->resolveEntityType(schemaId: '100');
	}//end testResolveEntityTypeCachesMap()

	/**
	 * Every schema key the map reads is a plain setting of SettingsService (no
	 * tunable default, no secret), so reading it from the app config answers
	 * exactly what SettingsService::getSettings() would.
	 *
	 * @return void
	 */
	public function testEverySchemaKeyIsAPlainSetting(): void {
		$mapping  = (new ReflectionClassConstant(SchemaMapService::class, 'SCHEMA_MAPPING'))->getValue();
		$plain    = (new ReflectionClassConstant(SettingsService::class, 'CONFIG_KEYS'))->getValue();
		$tunables = (new ReflectionClassConstant(SettingsService::class, 'TUNABLE_DEFAULTS'))->getValue();

		foreach (array_keys($mapping) as $key) {
			$this->assertContains(needle: $key, haystack: $plain, message: $key.' is not a plain setting');
			$this->assertArrayNotHasKey(key: $key, array: $tunables, message: $key.' has a tunable default');
		}
	}//end testEverySchemaKeyIsAPlainSetting()
}//end class
