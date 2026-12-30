<?php

/**
 * Register test: party indicators are data held once, as values against a party.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * An indicator is a row of the partyIndicator schema, and its value a
 * partyIndicatorValue against a party. No schema carries a copy of either.
 *
 * @spec openspec/specs/party-fields-and-indicators/spec.md
 */
#[CoversNothing]
class PartyIndicatorRegisterTest extends TestCase {
	/**
	 * Every schema of the register and its fragments, by name.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The schema definitions per name.
	 */
	private function schemas(): array {
		$root = __DIR__ . '/../../../lib/Settings/';
		$files = array_merge([$root . 'pipelinq_register.json'], glob($root . 'register.d/*.json') ?: []);
		$schemas = [];
		foreach ($files as $file) {
			$document = json_decode((string) file_get_contents($file), true);
			if (is_array($document) === false) {
				continue;
			}

			foreach ((array) ($document['components']['schemas'] ?? []) as $name => $schema) {
				$schemas[(string) $name][] = (array) $schema;
			}
		}

		return $schemas;
	}//end schemas()

	/**
	 * A new concern is a partyIndicator row: its code is free text, not an enum of known concerns.
	 *
	 * @return void
	 */
	public function testANewConcernIsARowNotAProperty(): void {
		$indicator = $this->schemas()['partyIndicator'][0];
		$code = (array) $indicator['properties']['code'];

		$this->assertSame('string', $code['type']);
		$this->assertArrayNotHasKey('enum', $code, 'a code list in the schema would need a schema change per concern');
		$this->assertContains('code', $indicator['required']);
		$this->assertContains('label', $indicator['required']);
	}//end testANewConcernIsARowNotAProperty()

	/**
	 * The values point at a party and an indicator, and no other schema carries an indicator or its flags.
	 *
	 * @return void
	 */
	public function testNoCopiesExistToGoStale(): void {
		$schemas = $this->schemas();
		$value = $schemas['partyIndicatorValue'][0];
		$this->assertSame('uuid', $value['properties']['party']['format']);
		$this->assertArrayHasKey('indicator', $value['properties']);

		$holders = [];
		foreach ($schemas as $name => $definitions) {
			foreach ($definitions as $definition) {
				foreach (array_keys((array) ($definition['properties'] ?? [])) as $property) {
					if (preg_match('/indicator|blocksOutbound|blocksAddressPublication|requiresAcknowledgement/i', (string) $property) === 1) {
						$holders[$name][] = $property;
					}
				}
			}
		}

		$this->assertSame(['partyIndicator', 'partyIndicatorValue'], array_keys($holders));
		$this->assertSame(['indicator'], $holders['partyIndicatorValue']);
	}//end testNoCopiesExistToGoStale()
}//end class
