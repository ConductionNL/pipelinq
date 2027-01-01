<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Trust tiers belong to OpenRegister's trust-configuration register, so the
 * pipelinq register and code tree hold no local copy of them.
 *
 * @spec openspec/specs/master-data-management/spec.md#scenario-local-trust-schema-and-service-are-removed
 */
#[CoversClass(ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
class NoLocalTrustConfigurationTest extends TestCase {

	/**
	 * The merged register, fragments included.
	 *
	 * @return array<string, mixed>
	 */
	private function register(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		return (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
	}//end register()

	/**
	 * No `trustConfiguration` schema is declared or listed in the register's schemas.
	 *
	 * @return void
	 */
	public function testTheRegisterDeclaresNoTrustConfigurationSchema(): void {
		$register = $this->register();

		$this->assertArrayNotHasKey(key: 'trustConfiguration', array: $register['components']['schemas']);
		$listed = ($register['components']['registers']['pipelinq']['schemas'] ?? []);
		$this->assertNotContains(needle: 'trustConfiguration', haystack: $listed);
		$this->assertStringNotContainsString(needle: 'trustConfiguration', haystack: json_encode($register['components']['schemas']));
		$this->assertStringNotContainsString(needle: 'trustConfiguration', haystack: json_encode($register['components']['objects'] ?? []));
	}//end testTheRegisterDeclaresNoTrustConfigurationSchema()

	/**
	 * No local trust service class exists.
	 *
	 * @return void
	 */
	public function testThereIsNoTrustConfigurationServiceClass(): void {
		$this->assertFalse(condition: class_exists('OCA\\Pipelinq\\Service\\TrustConfigurationService'));
		$this->assertFileDoesNotExist(filename: dirname(__DIR__, 3).'/lib/Service/TrustConfigurationService.php');
	}//end testThereIsNoTrustConfigurationServiceClass()
}//end class
