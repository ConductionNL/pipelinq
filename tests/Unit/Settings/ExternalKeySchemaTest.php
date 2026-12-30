<?php

/**
 * A lead and a ticket carry the key of the record they were imported from.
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
 * @spec openspec/specs/crm-setup-set/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The lead and ticket schemas, as OpenRegister's import composes them from the
 * monolith and every register.d fragment, carry an optional externalKey and
 * externalSystem, and their versions move so the import updates them.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ExternalKeySchemaTest extends TestCase {

	/**
	 * One schema as the import composes it.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(string $slug): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas'][$slug] ?? null);
		$this->assertIsArray($schema, 'The '.$slug.' schema was not read.');

		return $schema;
	}//end schema()

	/**
	 * Both schemas carry the two optional string properties.
	 *
	 * @return void
	 */
	public function testLeadAndTicketCarryTheExternalKey(): void {
		foreach (['lead', 'ticket'] as $slug) {
			$schema = $this->schema(slug: $slug);
			foreach (['externalKey', 'externalSystem'] as $property) {
				$this->assertArrayHasKey($property, $schema['properties'], $slug.' lacks '.$property);
				$this->assertSame('string', $schema['properties'][$property]['type']);
				$this->assertNotContains($property, ($schema['required'] ?? []), $slug.'.'.$property.' must stay optional');
			}
		}
	}//end testLeadAndTicketCarryTheExternalKey()

	/**
	 * The fragment's versions win the merge, so the import updates the schemas.
	 *
	 * @return void
	 */
	public function testTheSchemaVersionsMove(): void {
		// A later fragment may move either further (1.28.0 adds the ticket's appName); never back.
		$this->assertTrue(version_compare($this->schema(slug: 'lead')['version'], '1.19.0', '>='));
		$this->assertTrue(version_compare($this->schema(slug: 'ticket')['version'], '1.27.0', '>='));
	}//end testTheSchemaVersionsMove()

	/**
	 * The fragment only adds: properties the lead already had are still there.
	 *
	 * @return void
	 */
	public function testExistingPropertiesSurviveTheMerge(): void {
		$lead = $this->schema(slug: 'lead');
		$this->assertArrayHasKey('title', $lead['properties']);
		$this->assertGreaterThan(10, count($lead['properties']));
	}//end testExistingPropertiesSurviveTheMerge()
}//end class
