<?php

/**
 * Coverage tests for SettingsLoadService: the portal and SLA register ids
 * and the default view written after an import.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsMapBuilder;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for SettingsLoadService.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsLoadService::class)]
#[UsesClass(\OCA\Pipelinq\Service\OpenRegisterAppImport::class)]
class SettingsLoadServiceCoverageTest extends TestCase {
	/**
	 * The portal and SLA register ids and the default view are written from the import result.
	 *
	 * @return void
	 */
	public function testWritesPortalSlaRegistersAndDefaultView(): void {
		$portal = new class implements JsonSerializable {
			/**
			 * The register as an array.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['slug' => 'pipelinq-portal', 'id' => 7];
			}
		};
		$registers = [
			'junk',
			$portal,
			['slug' => 'sla'],
			['slug' => 'sla', 'uuid' => 'sla-uuid'],
		];
		$fileLoader = $this->createMock(ConfigFileLoaderService::class);
		$fileLoader->method('loadConfigurationFile')->willReturn([]);
		$fileLoader->method('ensureSourceType')->willReturnArgument(0);
		$configService = $this->createMock(ConfigurationService::class);
		$imported = ['registers' => $registers, 'schemas' => [], 'views' => ['v']];
		$configService->method('importFromApp')->willReturn($imported);
		// OpenRegister builds since importApp(AppImport) route the import there.
		if (method_exists(ConfigurationService::class, 'importApp') === true) {
			$configService->method('importApp')->willReturn($imported);
		}
		$mapBuilder = $this->createMock(SettingsMapBuilder::class);
		$mapBuilder->method('buildSchemaSlugMap')->willReturn(['client' => 3, 'salesContract' => 9]);
		$mapBuilder->method('findRegisterIdBySlug')->willReturn(null);
		$mapBuilder->method('findDefaultViewId')->willReturn('42');
		$written = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;
				return true;
			}
		);

		$service = new SettingsLoadService($appConfig, $this->createMock(IAppManager::class), $mapBuilder, $fileLoader, $configService);
		$service->loadSettings();

		$this->assertSame(
			['portal_register' => '7', 'sla_register' => 'sla-uuid', 'client_schema' => '3', 'contract_schema' => '9', 'default_view' => '42'],
			$written
		);
	}//end testWritesPortalSlaRegistersAndDefaultView()
}//end class
