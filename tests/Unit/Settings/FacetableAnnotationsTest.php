<?php

/**
 * The register marks its categorical properties facetable and leaves free text alone.
 *
 * The facet sidebar and the board filters read `facetable` from the schemas OpenRegister
 * receives (the monolith with every fragment merged on top), so this test reads them there.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/openregister-integration/spec.md#scenario-facetable-properties-are-annotated
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class FacetableAnnotationsTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * One schema as OpenRegister receives it, fragments merged over the monolith.
	 *
	 * @param string $name The schema key.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(string $name): array {
		$fragments = glob(pattern: self::SETTINGS . '/register.d/*.json');
		sort(array: $fragments);
		$schema = [];
		foreach (array_merge([self::SETTINGS . '/pipelinq_register.json'], $fragments) as $file) {
			$register = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
			$schema   = array_replace_recursive($schema, ($register['components']['schemas'][$name] ?? []));
		}

		return $schema;
	}//end schema()

	/**
	 * Every categorical property the filters offer is facetable.
	 *
	 * @return void
	 */
	public function testCategoricalPropertiesAreFacetable(): void {
		$categorical = [
			'client'  => ['type', 'industry'],
			'contact' => ['role'],
			'lead'    => ['source', 'assignee', 'priority', 'stage', 'status'],
			'ticket'  => ['status', 'priority', 'assignee', 'category', 'channel'],
			'product' => ['category', 'type', 'status'],
		];

		foreach ($categorical as $name => $properties) {
			$schema = $this->schema(name: $name);
			foreach ($properties as $property) {
				$this->assertTrue(
					condition: ($schema['properties'][$property]['facetable'] ?? false),
					message: $name . '.' . $property . ' is facetable'
				);
			}
		}
	}//end testCategoricalPropertiesAreFacetable()

	/**
	 * Names, e-mail addresses and notes are free text and are not facetable.
	 *
	 * @return void
	 */
	public function testFreeTextPropertiesAreNotFacetable(): void {
		$freeText = [
			'client'  => ['name', 'email', 'notes'],
			'contact' => ['name', 'email'],
			'lead'    => ['title', 'notes'],
			'product' => ['name', 'description'],
		];

		foreach ($freeText as $name => $properties) {
			$schema = $this->schema(name: $name);
			foreach ($properties as $property) {
				$this->assertArrayHasKey(key: $property, array: $schema['properties'], message: $name . '.' . $property . ' exists');
				$this->assertFalse(
					condition: ($schema['properties'][$property]['facetable'] ?? false),
					message: $name . '.' . $property . ' is free text'
				);
			}
		}
	}//end testFreeTextPropertiesAreNotFacetable()
}//end class
