<?php

/**
 * The lead schema lets a lead be saved without a source.
 *
 * OpenRegister validates a saved lead against the schema it receives (the monolith with every
 * fragment merged on top), so a lead without a source saves exactly when `source` is no required
 * property. This test reads the required list and the source property from that merged config.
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
 * @spec openspec/specs/lead-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class LeadSourceSchemaTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The merged lead schema: its properties and the union of every required list.
	 *
	 * @return array{properties: array<string, array<string, mixed>>, required: array<int, string>}
	 */
	private function lead(): array {
		$fragments = glob(pattern: self::SETTINGS . '/register.d/*.json');
		sort(array: $fragments);
		$properties = [];
		$required   = [];
		foreach (array_merge([self::SETTINGS . '/pipelinq_register.json'], $fragments) as $file) {
			$register   = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
			$lead       = $register['components']['schemas']['lead'] ?? [];
			$properties = array_replace_recursive($properties, ($lead['properties'] ?? []));
			$required   = array_merge($required, ($lead['required'] ?? []));
		}

		return ['properties' => $properties, 'required' => array_values(array: array_unique(array: $required))];
	}//end lead()

	/**
	 * A lead saves without a source: the field is a string and no required list names it.
	 *
	 * @return void
	 */
	public function testALeadCanBeSavedWithoutASource(): void {
		$lead = $this->lead();

		$this->assertSame(expected: 'string', actual: $lead['properties']['source']['type']);
		$this->assertNotContains(needle: 'source', haystack: $lead['required']);
		$this->assertSame(expected: ['title', 'pipeline'], actual: $lead['required']);
	}//end testALeadCanBeSavedWithoutASource()
}//end class
