<?php

/**
 * The brpPersoon schema accepts the person a BRP lookup caches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * Found live: every lookup answered 503 because caching the person failed on
 * the brpPersoon schema (a four-digit BRP country code against maxLength 2,
 * and two uuids the first write cannot fill yet).
 *
 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
 */
class BrpPersonCacheSchemaTest extends TestCase {
	/**
	 * The brpPersoon schema as the register import composes it.
	 *
	 * @return array<string, mixed>
	 */
	private function person(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schema = ($register['components']['schemas']['brpPersoon'] ?? null);
		$this->assertIsArray(actual: $schema, message: 'The brpPersoon schema was not read.');

		return $schema;
	}//end person()

	/**
	 * The country of birth holds the BRP's four-digit country code (6030 is Nederland).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
	 */
	public function testTheCountryOfBirthHoldsTheBrpCountryCode(): void {
		$person = $this->person();

		$this->assertSame(expected: 4, actual: $person['properties']['birthCountry']['maxLength']);
		// The four-digit code shipped in 1.1.0; later schema changes raise the version and keep it.
		$this->assertTrue(condition: version_compare(version1: $person['version'], version2: '1.1.0', operator: '>='));
	}//end testTheCountryOfBirthHoldsTheBrpCountryCode()

	/**
	 * The lookup request and the linked contact are filled after the first write, or never.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
	 */
	public function testTheLookupRequestAndTheContactAreNotRequired(): void {
		$person = $this->person();

		$this->assertNotContains(needle: 'lookupRequestId', haystack: $person['required']);
		$this->assertNotContains(needle: 'gekoppeldContact', haystack: $person['required']);
		$this->assertContains(needle: 'bsnHash', haystack: $person['required']);
		$this->assertSame(expected: 'uuid', actual: $person['properties']['lookupRequestId']['format']);
		$this->assertSame(expected: 'uuid', actual: $person['properties']['gekoppeldContact']['format']);
	}//end testTheLookupRequestAndTheContactAreNotRequired()
}//end class
