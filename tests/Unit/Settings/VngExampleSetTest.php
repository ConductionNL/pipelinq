<?php

/**
 * The vng example set gives Pipelinq the four municipalities of the VNG demo
 * with their contact persons.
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
 *
 * @spec exclude example-set data integrity; no requirement covers the demo set
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the organisations and contacts of the vng set.
 *
 * @spec exclude example-set data integrity; no requirement covers the demo set
 */
class VngExampleSetTest extends TestCase {

	/**
	 * The objects of one schema in the set.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/vng.json'), true);
		$this->assertIsArray(actual: $set);
		$this->assertSame(expected: 'vng', actual: $set['set']);

		return array_values(array_filter($set['objects'], static fn (array $o): bool => $o['schema'] === $schema));
	}//end objectsOf()

	/**
	 * The four municipalities are organisations with the master entity refs Dossiq's set uses.
	 *
	 * @return void
	 */
	public function testTheFourMunicipalitiesAreOrganisations(): void {
		$clients = $this->objectsOf(schema: 'client');

		$this->assertSame(
			expected: ['Gemeente Berkelrode', 'Gemeente Lindenmark', 'Gemeente Oosterwolde-Zuid', 'Gemeente Waterland-Oost'],
			actual: array_map(static fn (array $o): string => $o['data']['name'], $clients)
		);
		foreach ($clients as $index => $client) {
			$this->assertSame(expected: 'organization', actual: $client['data']['type']);
			$this->assertSame(expected: 'overheid', actual: $client['data']['legalForm']);
			$this->assertSame(
				expected: sprintf('76e60000-0000-4000-8000-%012d', ($index + 1)),
				actual: $client['data']['masterEntityRef']
			);
		}
	}//end testTheFourMunicipalitiesAreOrganisations()

	/**
	 * Every municipality has its contact persons, with exactly one main contact each.
	 *
	 * @return void
	 */
	public function testEveryMunicipalityHasItsContactPersons(): void {
		$names = [];
		foreach ($this->objectsOf(schema: 'client') as $client) {
			$names['{{object:' . $client['key'] . '.id}}'] = $client['data']['name'];
		}

		$people = [];
		$main   = [];
		foreach ($this->objectsOf(schema: 'contact') as $contact) {
			$this->assertArrayHasKey(key: $contact['data']['client'], array: $names);
			$municipality = $names[$contact['data']['client']];
			$people[$municipality][] = $contact['data']['name'];
			if ($contact['data']['mainContact'] === true) {
				$main[$municipality][] = $contact['data']['name'];
			}
		}

		$this->assertSame(
			expected: [
				'Gemeente Berkelrode'       => ['Noor van Dijk', 'Joost Kramer'],
				'Gemeente Lindenmark'       => ['Ruud Hendriks'],
				'Gemeente Oosterwolde-Zuid' => ['Esther Bakker'],
				'Gemeente Waterland-Oost'   => ['Femke Visser'],
			],
			actual: $people
		);
		$this->assertSame(expected: ['Noor van Dijk'], actual: $main['Gemeente Berkelrode']);
		$this->assertCount(expectedCount: 4, haystack: $main);
	}//end testEveryMunicipalityHasItsContactPersons()
}//end class
