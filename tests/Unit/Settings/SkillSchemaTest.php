<?php

/**
 * Guards the shape of the skill schema that a created skill is stored under.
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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A skill is an OpenRegister object of the schema:DefinedTerm skill schema.
 */
#[CoversNothing]
class SkillSchemaTest extends TestCase {

	/**
	 * The skill schema of the monolith register file.
	 *
	 * @return array The skill schema.
	 */
	private function skillSchema(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/pipelinq_register.json';
		$register = json_decode((string) file_get_contents($file), associative: true);
		$this->assertIsArray(actual: $register);

		return $register['components']['schemas']['skill'];
	}//end skillSchema()

	/**
	 * A skill with a title and category tags is a schema:DefinedTerm object, active and so available for routing.
	 *
	 * @spec openspec/specs/skill-routing/spec.md#scenario-create-a-skill
	 *
	 * @return void
	 */
	public function testASkillWithTitleAndCategoriesIsAnActiveDefinedTerm(): void {
		$schema = $this->skillSchema();
		$properties = $schema['properties'];

		$this->assertSame(expected: 'schema:DefinedTerm', actual: $schema['x-schema-org']);
		$this->assertSame(expected: ['title'], actual: $schema['required'], message: 'a title is all an admin has to give');
		$this->assertSame(expected: 'string', actual: $properties['title']['type']);
		$this->assertSame(expected: 1, actual: $properties['title']['minLength']);
		$this->assertSame(expected: 'array', actual: $properties['categories']['type']);
		$this->assertSame(expected: 'string', actual: $properties['categories']['items']['type']);
		$this->assertSame(expected: 'boolean', actual: $properties['isActive']['type']);
		$this->assertTrue(condition: $properties['isActive']['default'], message: 'a new skill is active, so routing and assignment see it');
	}//end testASkillWithTitleAndCategoriesIsAnActiveDefinedTerm()
}//end class
