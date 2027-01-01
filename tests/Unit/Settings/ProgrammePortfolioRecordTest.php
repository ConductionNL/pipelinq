<?php

/**
 * The programme portfolio is a record with a team and tasks of its own.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Pins how the register models a programme (the spec's "project"): its own schema,
 * with the team and the tasks as records that point at it.
 */
#[CoversNothing]
class ProgrammePortfolioRecordTest extends TestCase {

	/**
	 * Every schema of the base register and of its fragments, by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function allSchemas(): array {
		$root  = dirname(path: __DIR__, levels: 3).'/lib/Settings';
		$files = array_merge([$root.'/pipelinq_register.json'], glob(pattern: $root.'/register.d/*.json') ?: []);
		$all   = [];
		foreach ($files as $file) {
			$document = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
			foreach (($document['components']['schemas'] ?? []) as $name => $schema) {
				$all[$name] = $schema;
			}
		}

		return $all;
	}//end allSchemas()

	/**
	 * A programme holds a team and its own tasks: the team member and the task each
	 * require the programme, the programme carries neither, and no other schema
	 * (a case included) points at a programme.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#scenario-a-programme-holds-a-team-and-its-own-tasks
	 */
	public function testATeamAndTasksResolveFromTheProgrammeAndNotFromACase(): void {
		$schemas = $this->allSchemas();

		$this->assertContains(needle: 'programme', haystack: $schemas['programmeTeamMember']['required']);
		$this->assertContains(needle: 'programme', haystack: $schemas['programmeTask']['required']);

		$programmeProperties = array_keys($schemas['deliveryProgramme']['properties']);
		$this->assertSame(expected: [], actual: array_values(array_intersect($programmeProperties, ['team', 'tasks', 'members', 'teamMembers'])));

		$pointing = [];
		foreach ($schemas as $name => $schema) {
			if (isset($schema['properties']['programme']) === true) {
				$pointing[] = $name;
			}
		}

		sort(array: $pointing);
		$this->assertSame(
			expected: ['programmeTask', 'programmeTeamMember', 'programmeWorkItem'],
			actual: $pointing
		);
	}//end testATeamAndTasksResolveFromTheProgrammeAndNotFromACase()

	/**
	 * A project is a record: the programme is a schema of its own with a required
	 * name, and no other schema expresses it as a tag or a label.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#scenario-a-project-is-a-record
	 */
	public function testAProgrammeIsASchemaOfItsOwnAndNotATag(): void {
		$schemas = $this->allSchemas();

		$this->assertArrayHasKey(key: 'deliveryProgramme', array: $schemas);
		$this->assertContains(needle: 'name', haystack: $schemas['deliveryProgramme']['required']);

		foreach ($schemas as $name => $schema) {
			foreach (['tags', 'labels'] as $listProperty) {
				$definition = $schema['properties'][$listProperty] ?? null;
				if ($definition === null) {
					continue;
				}

				$this->assertStringNotContainsStringIgnoringCase(
					needle: 'programme',
					haystack: (string) json_encode(value: $definition),
					message: 'Schema '.$name.' expresses a programme through `'.$listProperty.'`.'
				);
			}
		}
	}//end testAProgrammeIsASchemaOfItsOwnAndNotATag()
}//end class
