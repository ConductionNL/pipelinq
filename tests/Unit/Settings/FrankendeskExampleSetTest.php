<?php

/**
 * The frankendesk example set gives Pipelinq the bureau's navigation.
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
 * @spec openspec/changes/frankendesk-navigation/specs/example-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the set's manifest_delta.
 *
 * @spec openspec/changes/frankendesk-navigation/specs/example-data/spec.md
 */
class FrankendeskExampleSetTest extends TestCase {

	/**
	 * The set's app settings by key.
	 *
	 * @return array<string, string>
	 */
	private function appConfig(): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/frankendesk.json'), true);

		$config = [];
		foreach ($set['appConfig'] as $entry) {
			$config[$entry['key']] = $entry['value'];
		}

		return $config;
	}//end appConfig()

	/**
	 * The delta carries the board's menu words and drops the municipal items.
	 *
	 * @return void
	 */
	public function testTheBureauCarriesItsOwnNavigation(): void {
		$config = $this->appConfig();
		$delta  = json_decode((string)($config['manifest_delta'] ?? ''), true);
		self::assertIsArray(actual: $delta);

		$labels  = [];
		$removed = [];
		foreach ($delta['menu'] as $item) {
			if (($item['$op'] ?? '') === 'remove') {
				$removed[] = $item['id'];
				continue;
			}

			$labels[$item['id']] = $item['label'];
		}

		self::assertSame(expected: 'Mijn opvolging', actual: ($labels['MyWork'] ?? null));
		self::assertSame(expected: 'Opvolging team', actual: ($labels['Queue'] ?? null));
		self::assertSame(expected: 'Organisaties', actual: ($labels['OrganisationsMenu'] ?? null));
		self::assertSame(expected: 'Personen', actual: ($labels['Clients'] ?? null));
		self::assertSame(expected: 'Trajecten', actual: ($labels['TrajectsCaption'] ?? null));
		self::assertSame(expected: 'Verlengingen', actual: ($labels['RenewalsMenu'] ?? null));
		self::assertSame(expected: 'Relaties', actual: ($labels['RelationsCaption'] ?? null));
		self::assertSame(expected: 'Contactmomenten', actual: ($labels['ContactMomentsMenu'] ?? null));
		self::assertSame(expected: 'Onboardings', actual: ($labels['OnboardingsMenu'] ?? null));
		// The order the board draws: Organisaties, Personen and Contactmomenten under
		// Relaties, then Onboardings and Verlengingen under Trajecten.
		self::assertSame(
			expected: ['RelationsCaption', 'OrganisationsMenu', 'Clients', 'ContactMomentsMenu', 'TrajectsCaption', 'OnboardingsMenu', 'RenewalsMenu'],
			actual: array_values(array_intersect(array_keys($labels), ['RelationsCaption', 'OrganisationsMenu', 'Clients', 'ContactMomentsMenu', 'TrajectsCaption', 'OnboardingsMenu', 'RenewalsMenu']))
		);
		self::assertSame(expected: 'Nieuw contactmoment', actual: $delta['nav']['primaryAction']['label']);
		self::assertSame(expected: ['ContactCaption', 'Tickets', 'AppointmentsMenu', 'Municipalities'], actual: $removed);
	}//end testTheBureauCarriesItsOwnNavigation()

	/**
	 * The getting-started tour and the setup wizard stay out of the way, as in the other sets.
	 *
	 * @return void
	 */
	public function testTheTourAndWizardAreAnswered(): void {
		$config = $this->appConfig();

		self::assertSame(expected: 'false', actual: ($config['walkthrough_autostart'] ?? null));
		self::assertSame(expected: '1', actual: ($config['setup_dismissed_version'] ?? null));
	}//end testTheTourAndWizardAreAnswered()
	/**
	 * Stadt Freiburg carries the master entity ref Dossiq's frankendesk set gives it, so the Zaken card lists its cases.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-data/spec.md#requirement-the-la-frankendesk-organisation-page-lists-the-organisations-cases
	 */
	public function testFreiburgCarriesTheMasterEntityRefOfItsCases(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/frankendesk.json'), true);

		$client = null;
		foreach ($set['objects'] as $object) {
			if ($object['key'] === 'fd-client-freiburg') {
				$client = $object['data'];
			}
		}

		self::assertIsArray(actual: $client);
		self::assertSame(expected: '6b766b00-0000-4000-8002-000000000087', actual: ($client['masterEntityRef'] ?? null));
	}//end testFreiburgCarriesTheMasterEntityRefOfItsCases()
}//end class
