<?php

/**
 * Party indicators as the register ships them: declared apart, held as values.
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
 * @spec openspec/specs/party-fields-and-indicators/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A new concern is declared as an indicator and held as a value against a party,
 * so the party schemas never gain a property for it (REQ-PFI-002, REQ-PFI-003).
 * The schemas are read through the loader OpenRegister's import uses, so the
 * fragments are merged.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class PartyIndicatorModelTest extends TestCase {

	/**
	 * The schemas as the import composes them.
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
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$this->schemas = ($register['components']['schemas'] ?? []);
	}//end setUp()

	/**
	 * Declaring an indicator is a record of the indicator schema, held against a
	 * party through the value schema, with no property on the party schemas.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-fields-and-indicators/spec.md#scenario-a-new-concern-needs-no-schema-change
	 */
	public function testANewConcernNeedsNoPartyProperty(): void {
		$this->assertArrayHasKey('partyIndicator', $this->schemas);
		$value = $this->schemas['partyIndicatorValue'];
		$this->assertSame('string', $value['properties']['party']['type']);
		$this->assertSame('string', $value['properties']['indicator']['type']);
		$this->assertSame(['party', 'indicator', 'validFrom'], $value['required']);

		foreach (['client', 'contact'] as $party) {
			foreach (array_keys($this->schemas[$party]['properties']) as $property) {
				$this->assertDoesNotMatchRegularExpression(
					'/indicator|blocksOutbound|blocksAddressPublication|requiresAcknowledgement/i',
					(string)$property,
					"the {$party} schema carries '{$property}', a concern that belongs in an indicator value"
				);
			}
		}
	}//end testANewConcernNeedsNoPartyProperty()

	/**
	 * Indicator values exist only as the value schema against a party: no other
	 * schema holds a copy of them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-fields-and-indicators/spec.md#scenario-no-copies-exist-to-go-stale
	 */
	public function testIndicatorValuesExistOnlyAsTheValueSchema(): void {
		$holders = [];
		foreach ($this->schemas as $slug => $schema) {
			$properties = array_keys(($schema['properties'] ?? []));
			if (in_array('indicator', $properties, true) === true && in_array('validFrom', $properties, true) === true) {
				$holders[] = $slug;
			}
		}

		$this->assertSame(['partyIndicatorValue'], $holders);

		foreach ($this->schemas as $slug => $schema) {
			if (str_starts_with((string)$slug, 'partyIndicator') === true) {
				continue;
			}

			foreach (array_keys(($schema['properties'] ?? [])) as $property) {
				$this->assertDoesNotMatchRegularExpression(
					'/^(partyIndicators?|indicatorValues?)$/i',
					(string)$property,
					"the {$slug} schema stores a copy of party indicators in '{$property}'"
				);
			}
		}
	}//end testIndicatorValuesExistOnlyAsTheValueSchema()
}//end class
