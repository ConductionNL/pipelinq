<?php

/**
 * The voorbeeldzaken example set gives Pipelinq the ministry's relations.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the ministry set: relations, contact moments and settings.
 */
class VoorbeeldzakenExampleSetTest extends TestCase {

	/**
	 * The set as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/voorbeeldzaken.json'), true);
	}//end set()

	/**
	 * A ministry has relations, not sales: no leads, quotes or pipelines.
	 *
	 * @return void
	 */
	public function testTheMinistryHasNoSales(): void {
		$schemas = array_unique(array_column($this->set()['objects'], 'schema'));
		sort($schemas);

		self::assertSame(expected: ['client', 'contact', 'crmTask', 'ticket'], actual: $schemas);
	}//end testTheMinistryHasNoSales()

	/**
	 * Every client carries the master entity ref Dossiq's voorbeeldzaken fragment gives it.
	 *
	 * @return void
	 */
	public function testClientsCarryTheSharedMasterEntityRefs(): void {
		$refs = [];
		foreach ($this->set()['objects'] as $object) {
			if ($object['schema'] === 'client') {
				$refs[$object['key']] = $object['data']['masterEntityRef'];
			}
		}

		self::assertSame(
			expected: [
				'mvz-client-voorbode'            => '6b766b00-0000-4000-8003-000000000001',
				'mvz-client-voorbeeldkamer'      => '6b766b00-0000-4000-8003-000000000002',
				'mvz-client-groenewijken'        => '6b766b00-0000-4000-8003-000000000003',
				'mvz-client-energiekwesterbroek' => '6b766b00-0000-4000-8003-000000000004',
				'mvz-client-zuiddrecht'          => '6b766b00-0000-4000-8003-000000000005',
				'mvz-client-koepel'              => '6b766b00-0000-4000-8003-000000000006',
				'mvz-client-esther'              => '6b766b00-0000-4000-8004-000000000001',
			],
			actual: $refs
		);
	}//end testClientsCarryTheSharedMasterEntityRefs()

	/**
	 * Every object reference points at an object of the set.
	 *
	 * @return void
	 */
	public function testObjectReferencesResolveInsideTheSet(): void {
		$set  = $this->set();
		$keys = array_column($set['objects'], 'key');
		preg_match_all('/\{\{object:([a-z0-9-]+)\.id\}\}/', (string)json_encode($set), $matches);

		self::assertSame(expected: [], actual: array_values(array_diff(array_unique($matches[1]), $keys)));
	}//end testObjectReferencesResolveInsideTheSet()

	/**
	 * Case handlers are the CRM group; the tour and wizard stay out of the way.
	 *
	 * @return void
	 */
	public function testTheAppSettings(): void {
		$config = array_column($this->set()['appConfig'], 'value', 'key');

		self::assertSame(expected: '{{cast:behandelaars.gid}}', actual: ($config['crm_group'] ?? null));
		self::assertSame(expected: '{{cast:medewerkers.gid}}', actual: ($config['crm_read_group'] ?? null));
		self::assertSame(expected: 'false', actual: ($config['walkthrough_autostart'] ?? null));
		self::assertSame(expected: '1', actual: ($config['setup_dismissed_version'] ?? null));
	}//end testTheAppSettings()

	/**
	 * The koepel of board rijkshuisstijl/PqOrganisation: Femke keeps the relation, Hanna Veldkamp is the fixed contact of four.
	 *
	 * @return void
	 */
	public function testTheKoepelHasItsContactsAndItsConsultationResponse(): void {
		$objects  = $this->set()['objects'];
		$clientId = '{{object:mvz-client-koepel.id}}';
		$byKey    = array_column($objects, null, 'key');

		self::assertSame(expected: '{{cast:femke.uid}}', actual: $byKey['mvz-client-koepel']['data']['accountOwner']);

		$contacts = array_values(array_filter($objects, static fn (array $o): bool => $o['schema'] === 'contact' && $o['data']['client'] === $clientId));
		self::assertCount(expectedCount: 4, haystack: $contacts);
		$main = array_values(array_filter($contacts, static fn (array $o): bool => $o['data']['mainContact'] === true));
		self::assertSame(expected: ['{{cast:hanna.displayName}}'], actual: array_map(static fn (array $o): string => $o['data']['name'], $main));

		self::assertStringContainsString(needle: 'Wdto', haystack: $byKey['mvz-moment-hanna-consultatie']['data']['title']);
		self::assertSame(expected: $clientId, actual: $byKey['mvz-moment-hanna-consultatie']['data']['client']);
	}//end testTheKoepelHasItsContactsAndItsConsultationResponse()
}//end class
