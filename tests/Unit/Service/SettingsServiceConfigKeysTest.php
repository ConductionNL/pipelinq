<?php

/**
 * SettingsService: the configuration keys the frontend reads.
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
 * @spec openspec/specs/openregister-integration/spec.md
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * getSettings() answers every register and schema key as a key-value map, and a
 * key that was never stored reads as an empty string.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Relationship\RelationshipTypes::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsValueGuard::class)]
class SettingsServiceConfigKeysTest extends TestCase {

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
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$this->service = new SettingsService(
			$appConfig,
			$this->createMock(IConfig::class),
			$this->createMock(SettingsLoadService::class),
			$this->createMock(DefaultPipelineService::class),
			$this->createMock(DefaultSkillService::class),
			$this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Every register and schema key the frontend needs comes back with its stored value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-settingsservice-exposes-all-config-keys-to-the-frontend
	 */
	public function testEveryRegisterAndSchemaKeyIsExposed(): void {
		$keys = ['register', 'client_schema', 'contact_schema', 'lead_schema', 'ticket_schema', 'pipeline_schema', 'product_schema', 'productCategory_schema', 'leadProduct_schema'];
		foreach ($keys as $key) {
			$this->store[$key] = 'stored-' . $key;
		}

		$settings = $this->service->getSettings();

		foreach ($keys as $key) {
			$this->assertSame('stored-' . $key, $settings[$key], "'{$key}' is not exposed with its stored value");
		}
	}//end testEveryRegisterAndSchemaKeyIsExposed()

	/**
	 * A key that was never stored reads as an empty string, never missing or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-settingsservice-exposes-all-config-keys-to-the-frontend
	 */
	public function testMissingKeysDefaultToAnEmptyString(): void {
		$settings = $this->service->getSettings();

		foreach (['register', 'client_schema', 'contact_schema', 'lead_schema', 'ticket_schema', 'pipeline_schema', 'product_schema', 'productCategory_schema', 'leadProduct_schema'] as $key) {
			$this->assertArrayHasKey($key, $settings);
			$this->assertSame('', $settings[$key]);
		}
	}//end testMissingKeysDefaultToAnEmptyString()
}//end class
