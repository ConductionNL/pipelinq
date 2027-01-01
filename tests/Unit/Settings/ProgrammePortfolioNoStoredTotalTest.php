<?php

/**
 * The programme portfolio schemas store no hours total.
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
 * Pins the register fragment of the programme portfolio: no schema carries an
 * hours total, so the figure only exists as a read.
 */
#[CoversNothing]
class ProgrammePortfolioNoStoredTotalTest extends TestCase {

	/**
	 * No total is stored: the programme, its work items, tasks and estimates
	 * carry no hours or total property, and the estimate holds one point per role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#scenario-no-total-is-stored
	 */
	public function testNoHoursTotalIsStoredOnAnyPortfolioSchema(): void {
		$file     = dirname(path: __DIR__, levels: 3).'/lib/Settings/register.d/62-programme-portfolio.json';
		$fragment = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
		$schemas  = $fragment['components']['schemas'];

		$this->assertNotEmpty(actual: $schemas);
		foreach ($schemas as $name => $schema) {
			foreach (array_keys($schema['properties']) as $property) {
				$this->assertDoesNotMatchRegularExpression(
					pattern: '/hours|total|sum|effortTotal/i',
					string: (string) $property,
					message: 'Schema '.$name.' stores a total as `'.$property.'`; the figure must stay a read.'
				);
			}
		}

		$this->assertSame(
			expected: ['workItem', 'role', 'point', 'scale'],
			actual: array_keys($schemas['programmeEstimate']['properties'])
		);
	}//end testNoHoursTotalIsStoredOnAnyPortfolioSchema()
}//end class
