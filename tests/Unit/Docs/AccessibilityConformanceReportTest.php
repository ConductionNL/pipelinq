<?php

/**
 * The accessibility conformance report reads per criterion and names a fix for every gap.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/accessibility-conformance/spec.md#scenario-a-procurement-officer-checks-a-tender-requirement
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads docs/compliance/accessibility-conformance-report.md the way a procurement officer does.
 */
#[CoversNothing]
class AccessibilityConformanceReportTest extends TestCase {

	private const LEVELS = ['Supports', 'Partially supports', 'Does not support', 'Not applicable', 'Not evaluated'];

	/**
	 * The rows of the per criterion table, as cells.
	 *
	 * @return array<int, array<int, string>> One list of trimmed cells per criterion.
	 */
	private function rows(): array {
		$report = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/compliance/accessibility-conformance-report.md');
		$section = explode('## Per criterion', $report, 2)[1] ?? '';
		$rows = [];
		foreach (explode("\n", $section) as $line) {
			if (preg_match('/^\| \d+\.\d+\.\d+ /', $line) !== 1) {
				continue;
			}

			$rows[] = array_map('trim', explode('|', trim($line, " |\n")));
		}

		return $rows;
	}//end rows()

	/**
	 * Every criterion says one of the five conformance levels.
	 *
	 * @return void
	 */
	public function testEveryCriterionStatesOneOfTheFiveLevels(): void {
		$rows = $this->rows();

		$this->assertNotEmpty($rows);
		foreach ($rows as $cells) {
			$this->assertContains($cells[2], self::LEVELS, $cells[0] . ' states a level');
		}
	}//end testEveryCriterionStatesOneOfTheFiveLevels()

	/**
	 * Each partial or failing row names the issue that addresses it.
	 *
	 * @return void
	 */
	public function testEveryPartialOrFailingRowNamesItsIssue(): void {
		$gaps = 0;
		foreach ($this->rows() as $cells) {
			if (in_array($cells[2], ['Partially supports', 'Does not support'], true) === false) {
				continue;
			}

			$gaps++;
			$this->assertMatchesRegularExpression('/\[#\d+\]\(https:\/\/github\.com\/ConductionNL\/pipelinq\/issues\/\d+\)/', $cells[4], $cells[0] . ' names its issue');
		}

		$this->assertGreaterThan(0, $gaps, 'the report lists at least one gap');
	}//end testEveryPartialOrFailingRowNamesItsIssue()
}//end class
