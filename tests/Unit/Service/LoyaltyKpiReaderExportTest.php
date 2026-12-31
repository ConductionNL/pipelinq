<?php

/**
 * Unit tests for LoyaltyKpiReader::export(), the loyalty report as a file from the engine's own writer.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LoyaltyKpiReader::export().
 */
class LoyaltyKpiReaderExportTest extends TestCase {

	/**
	 * An export renders the bound template in the asked format, over the asked period.
	 *
	 * @return void
	 */
	public function testExportRendersTheBoundTemplateInTheAskedFormat(): void {
		$engine = new LoyaltyTemplateEngineFake(
			rows: [
				'customerLoyaltyAccount' => [
					['programmeId' => 'prog-1', 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 40],
					['programmeId' => 'prog-1', 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 60],
					['programmeId' => 'prog-2', 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 500],
				],
				'pointsLedgerEntry' => [],
			]
		);

		$file = $this->reader(engine: $engine)->export(query: ['programmeId' => 'prog-1', 'from' => '2026-01-01', 'to' => '2026-12-31'], format: 'XLSX');

		$this->assertSame('xlsx', $engine->format);
		$this->assertSame('2026-01-01', $engine->period?->from);
		$this->assertSame('2026-12-31', $engine->period?->to);

		$sections = [];
		foreach (json_decode($file['bytes'], true, 512, JSON_THROW_ON_ERROR)['sections'] as $section) {
			$sections[$section['key']] = $section;
		}

		$this->assertArrayHasKey('activeAccounts', $sections);
		$this->assertStringNotContainsString('500', json_encode($sections['outstandingPoints'], JSON_THROW_ON_ERROR));
	}//end testExportRendersTheBoundTemplateInTheAskedFormat()

	/**
	 * Every file format the engine writes is accepted; json and unknown formats are refused.
	 *
	 * @return void
	 */
	public function testExportAcceptsOnlyTheEngineFileFormats(): void {
		$engine = LoyaltyTemplateEngineFake::forProgramme(programmeId: 'prog-1', accounts: [], entriesByType: []);
		$reader = $this->reader(engine: $engine);
		foreach (LoyaltyKpiReader::EXPORT_FORMATS as $format) {
			$reader->export(query: ['programmeId' => 'prog-1'], format: $format);
			$this->assertSame($format, $engine->format);
		}

		$this->expectException(InvalidArgumentException::class);
		$reader->export(query: ['programmeId' => 'prog-1'], format: 'json');
	}//end testExportAcceptsOnlyTheEngineFileFormats()

	/**
	 * A reader over the shipped template and the given engine.
	 *
	 * @param LoyaltyTemplateEngineFake $engine The fake engine.
	 *
	 * @return LoyaltyKpiReader
	 */
	private function reader(LoyaltyTemplateEngineFake $engine): LoyaltyKpiReader {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([LoyaltyTemplateEngineFake::shippedTemplate()]);

		return new LoyaltyKpiReader(objectService: $objects, generator: $engine, parameters: new ReportParameters());
	}//end reader()
}//end class
