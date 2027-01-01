<?php

/**
 * Register-shape test for the skill schema and the agent's skill list.
 *
 * An admin creates a skill as an OpenRegister object of the `skill` schema.
 * The schema declares schema:DefinedTerm, which OpenRegister's JSON-LD output
 * carries as the object's @type, and an agent profile holds the skills that
 * are assigned to a user as a list of skill UUIDs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The skill schema and the agent profile's skills property, as the register file declares them.
 */
#[CoversNothing]
class SkillRegisterShapeTest extends TestCase {

	/**
	 * The schemas of the monolith register file.
	 *
	 * @return array<string, array<string, mixed>> The schemas by name.
	 */
	private function schemas(): array {
		$file = dirname(path: __DIR__, levels: 3) . '/lib/Settings/pipelinq_register.json';
		$register = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
		$this->assertIsArray(actual: $register);

		return $register['components']['schemas'];
	}//end schemas()

	/**
	 * A skill with a title and categories is a schema:DefinedTerm object.
	 *
	 * @spec openspec/specs/skill-routing/spec.md
	 *
	 * @return void
	 */
	public function testASkillIsADefinedTermWithATitleAndCategories(): void {
		$skill = $this->schemas()['skill'];

		$this->assertSame(expected: 'schema:DefinedTerm', actual: $skill['x-schema-org']);
		$this->assertSame(expected: ['title'], actual: $skill['required']);
		$this->assertSame(expected: 'string', actual: $skill['properties']['title']['type']);
		$this->assertSame(expected: 'array', actual: $skill['properties']['categories']['type']);
		$this->assertSame(expected: 'string', actual: $skill['properties']['categories']['items']['type']);
		$this->assertSame(expected: 'boolean', actual: $skill['properties']['isActive']['type']);
	}//end testASkillIsADefinedTermWithATitleAndCategories()

	/**
	 * An agent profile assigns skills to a user as a list of skill UUIDs.
	 *
	 * @spec openspec/specs/skill-routing/spec.md
	 *
	 * @return void
	 */
	public function testAnAgentProfileHoldsTheSkillsAssignedToAUser(): void {
		$skills = $this->schemas()['agentProfile']['properties']['skills'];

		$this->assertSame(expected: 'array', actual: $skills['type']);
		$this->assertSame(expected: ['type' => 'string', 'format' => 'uuid'], actual: $skills['items']);
		$this->assertSame(expected: [], actual: $skills['default']);
	}//end testAnAgentProfileHoldsTheSkillsAssignedToAUser()
}//end class
