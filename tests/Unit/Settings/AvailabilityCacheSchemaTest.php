<?php

/**
 * The availability cache schema is part of the shipped register.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/appointment-booking/spec.md#scenario-availabilitycache-schema-is-registered
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The register as the import composes it carries the free-slots cache schema with
 * the fields the availability service writes and the portal reads.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class AvailabilityCacheSchemaTest extends TestCase {

	/**
	 * The cache schema as the import composes it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function cacheSchema(): array {
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$schema = ($register['components']['schemas']['availabilityCache'] ?? null);
		$this->assertIsArray($schema, 'The availability cache schema was not read.');

		return $schema;
	}//end cacheSchema()

	/**
	 * The schema has the five fields and the four block fields of the spec.
	 *
	 * @return void
	 */
	public function testTheCacheSchemaCarriesResourceDateBlocksAndTimestamps(): void {
		$schema = $this->cacheSchema();

		$this->assertSame(
			['resourceId', 'date', 'freeBlocks', 'generatedAt', 'expiresAt'],
			array_keys($schema['properties'])
		);
		$this->assertSame('array', $schema['properties']['freeBlocks']['type']);
		$this->assertSame(
			['startTime', 'endTime', 'durationMinutes', 'bookable'],
			array_keys($schema['properties']['freeBlocks']['items']['properties'])
		);

	}//end testTheCacheSchemaCarriesResourceDateBlocksAndTimestamps()

	/**
	 * The cache is internal: the portal reads it through the service, a user never queries it.
	 *
	 * @return void
	 */
	public function testTheCacheIsInternalAndNotUserQueryable(): void {
		$schema = $this->cacheSchema();

		$this->assertTrue($schema['x-openregister']['internal']);
		$this->assertFalse($schema['x-openregister']['userQueryable']);
		$this->assertSame(['resourceId', 'date', 'generatedAt'], $schema['required']);

	}//end testTheCacheIsInternalAndNotUserQueryable()
}//end class
