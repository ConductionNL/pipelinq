<?php

/**
 * Tests for RenderedReport.
 *
 * Reading a rendered template by section key.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\RenderedReport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A section is found by the key its template gives it, whatever its position, and a missing one is named.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
final class RenderedReportTest extends TestCase {
	/**
	 * A report over two sections, the second one a table.
	 *
	 * @return RenderedReport
	 */
	private static function report(): RenderedReport {
		return new RenderedReport(
			template: ['slug' => 'demo', 'sections' => [['key' => 'byStatus'], ['key' => 'list']]],
			document: ['sections' => [
				['groups' => [['key' => 'won', 'value' => 2], ['key' => 'lost', 'value' => '1.5'], ['value' => 4]]],
				['table' => ['rows' => [[1, 2, 3, 4], ['cut']]]],
			]],
		);
	}//end report()

	/**
	 * The groups of a section come back in order, and the values keyed by group with a float each.
	 *
	 * @return void
	 */
	public function testGroupsAndValuesFollowTheSectionKey(): void {
		$report = self::report();

		self::assertCount(expectedCount: 3, haystack: $report->groups(key: 'byStatus'));
		self::assertSame(expected: ['won' => 2.0, 'lost' => 1.5, '' => 4.0], actual: $report->values(key: 'byStatus'));
	}//end testGroupsAndValuesFollowTheSectionKey()

	/**
	 * A table section answers its rows, and a section without a table none.
	 *
	 * @return void
	 */
	public function testRowsOfATableSection(): void {
		$report = self::report();

		self::assertSame(expected: [[1, 2, 3, 4], ['cut']], actual: $report->rows(key: 'list'));
		self::assertSame(expected: [], actual: $report->rows(key: 'byStatus'));
	}//end testRowsOfATableSection()

	/**
	 * Sections are read by key, in the order asked for.
	 *
	 * @return void
	 */
	public function testSectionsByKey(): void {
		$sections = self::report()->sections(keys: ['list', 'byStatus']);

		self::assertSame(['list', 'byStatus'], array_keys($sections));
		self::assertArrayHasKey(key: 'table', array: $sections['list']);
	}//end testSectionsByKey()

	/**
	 * A key the template lacks names the template and the key.
	 *
	 * @return void
	 */
	public function testAMissingSectionIsNamed(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The report template demo lacks the sections nope');

		self::report()->groups(key: 'nope');
	}//end testAMissingSectionIsNamed()

	/**
	 * The template that was rendered is handed back as it was.
	 *
	 * @return void
	 */
	public function testTheTemplateIsKept(): void {
		self::assertSame(expected: 'demo', actual: self::report()->template()['slug']);
	}//end testTheTemplateIsKept()
}
