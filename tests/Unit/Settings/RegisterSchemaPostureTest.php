<?php

/**
 * Register schema posture: ticket archival guard and non-translatable client data.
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
 * @spec openspec/specs/request-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * OpenRegister refuses a DELETE with SCHEMA_ARCHIVAL_IMMUTABLE for a schema that
 * declares archival and has archiving enabled; a ticket leaves the register only
 * through its retention term. The schema is read through the loader the import uses.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class RegisterSchemaPostureTest extends TestCase {

	/**
	 * The ticket schema configuration as the import composes it.
	 *
	 * @var array<string, mixed>
	 */
	private array $configuration;

	/**
	 * All schemas as the import composes them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the merged register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$this->schemas = ($register['components']['schemas'] ?? []);
		$this->configuration = ($register['components']['schemas']['ticket']['configuration'] ?? []);
	}//end setUp()

	/**
	 * A delete through the API is refused: the ticket schema has archiving on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/request-management/spec.md#scenario-a-delete-through-the-api-is-refused
	 */
	public function testTheTicketSchemaIsArchivalSoADeleteIsRefused(): void {
		$this->assertTrue($this->configuration['x-openregister-archive']['enabled'] ?? false);
		$this->assertIsArray($this->configuration['x-openregister-archival'] ?? null);
		$this->assertNotEmpty($this->configuration['x-openregister-archival']);
	}//end testTheTicketSchemaIsArchivalSoADeleteIsRefused()

	/**
	 * Client and contact properties are plain values, never language-keyed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-client-and-contact-data-is-not-translatable
	 */
	public function testClientAndContactPropertiesAreNotTranslatable(): void {
		foreach (['client', 'contact'] as $slug) {
			$properties = ($this->schemas[$slug]['properties'] ?? []);
			$this->assertNotEmpty($properties, $slug);
			foreach ($properties as $name => $property) {
				$this->assertNotTrue(($property['translatable'] ?? false), $slug.'.'.$name);
			}
		}

		$this->assertArrayHasKey('name', $this->schemas['client']['properties']);
	}//end testClientAndContactPropertiesAreNotTranslatable()
}//end class
