<?php

/**
 * Tests for EngineReportFigures.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\EngineReportFigures;
use PHPUnit\Framework\TestCase;

/**
 * The figures of a rendered total section: the last cells of its one row, as numbers.
 */
final class EngineReportFiguresTest extends TestCase {

	/**
	 * A leading label cell is skipped and each figure keeps its number type.
	 *
	 * @return void
	 */
	public function testALeadingLabelCellIsSkipped(): void {
		$row = $this->figures()->row(section: ['table' => ['rows' => [['Recurring revenue', 750.5, '3', 1]]]], names: ['mrr', 'active', 'expiring']);

		self::assertSame(['mrr' => 750.5, 'active' => 3.0, 'expiring' => 1], $row);
	}//end testALeadingLabelCellIsSkipped()

	/**
	 * A missing or non-numeric cell reads as zero, and an empty table gives zeros.
	 *
	 * @return void
	 */
	public function testAMissingOrNonNumericCellIsZero(): void {
		$figures = $this->figures();

		self::assertSame(['a' => 0, 'b' => 0], $figures->row(section: ['table' => ['rows' => [['x']]]], names: ['a', 'b']));
		self::assertSame(['a' => 0, 'b' => 0], $figures->row(section: [], names: ['a', 'b']));
	}//end testAMissingOrNonNumericCellIsZero()

	/**
	 * Numbers keep int or float, numeric strings become floats and anything else is zero.
	 *
	 * @return void
	 */
	public function testNumber(): void {
		self::assertSame(5, EngineReportFigures::number(cell: 5));
		self::assertSame(2.5, EngineReportFigures::number(cell: '2.5'));
		self::assertSame(0, EngineReportFigures::number(cell: 'n/a'));
	}//end testNumber()

	/**
	 * A figures reader over engine doubles.
	 *
	 * @return EngineReportFigures
	 */
	private function figures(): EngineReportFigures {
		return new EngineReportFigures(
			objectService: $this->createStub(ObjectServiceInterface::class),
			generator: $this->createStub(ReportTemplateGenerator::class),
			slug: 'contract-figures'
		);
	}//end figures()
}//end class
