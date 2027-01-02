<?php

/**
 * Guards the shape of the shipped register file the OpenRegister import reads.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The register file carries the metadata, schemas and views the import needs.
 */
#[CoversNothing]
class OpenRegisterIntegrationRegisterShapeTest extends TestCase {

	/**
	 * The decoded monolith register file.
	 *
	 * @return array The register configuration.
	 */
	private function register(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/pipelinq_register.json';
		$register = json_decode((string) file_get_contents($file), associative: true);
		$this->assertIsArray(actual: $register);

		return $register;
	}//end register()

	/**
	 * The productCategory schema defines a hierarchical, ordered grouping.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file
	 *
	 * @return void
	 */
	public function testProductCategorySchemaDefinesHierarchicalGrouping(): void {
		$schema = $this->register()['components']['schemas']['productCategory'];
		$properties = $schema['properties'];

		$this->assertSame(expected: ['name'], actual: $schema['required']);
		$this->assertSame(expected: 'string', actual: $properties['name']['type']);
		$this->assertSame(expected: 255, actual: $properties['name']['maxLength']);
		$this->assertSame(expected: 'string', actual: $properties['description']['type']);
		$this->assertSame(expected: 'string', actual: $properties['parent']['type']);
		$this->assertSame(expected: 'uuid', actual: $properties['parent']['format']);
		$this->assertSame(expected: 'productCategory', actual: $properties['parent']['$ref'], message: 'parent self-references the schema');
		$this->assertSame(expected: 'integer', actual: $properties['order']['type']);
		$this->assertSame(expected: 0, actual: $properties['order']['default']);
		$this->assertSame(expected: 'schema:DefinedTermSet', actual: $schema['x-schema-org']);
	}//end testProductCategorySchemaDefinesHierarchicalGrouping()

	/**
	 * The root carries the x-openregister application metadata block.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file-format-compliance
	 *
	 * @return void
	 */
	public function testXOpenregisterMetadataBlockIsPresent(): void {
		$meta = $this->register()['x-openregister'];

		$this->assertSame(expected: 'application', actual: $meta['type']);
		$this->assertSame(expected: 'pipelinq', actual: $meta['app']);
		$this->assertMatchesRegularExpression(pattern: '/^\^v?\d+\.\d+\.\d+$/', string: $meta['openregister']);
		$this->assertIsString(actual: $meta['description']);
		$this->assertNotSame(expected: '', actual: trim(string: $meta['description']));
	}//end testXOpenregisterMetadataBlockIsPresent()

	/**
	 * Views live under components.views with a slug, name, description and a
	 * register/schema query, and one of them is the default.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file-format-compliance
	 *
	 * @return void
	 */
	public function testViewDefinitionsAreUnderComponentsViews(): void {
		$views = $this->register()['components']['views'];
		$this->assertNotEmpty(actual: $views);

		$defaults = 0;
		foreach ($views as $key => $view) {
			$this->assertSame(expected: $key, actual: $view['slug']);
			$this->assertIsString(actual: $view['name']);
			$this->assertIsString(actual: $view['description']);
			$this->assertIsArray(actual: $view['query']['registers']);
			$this->assertIsArray(actual: $view['query']['schemas']);
			if (($view['isDefault'] ?? false) === true) {
				$defaults++;
			}
		}

		$this->assertSame(expected: 1, actual: $defaults, message: 'exactly one view is marked as the default');
	}//end testViewDefinitionsAreUnderComponentsViews()
}//end class
