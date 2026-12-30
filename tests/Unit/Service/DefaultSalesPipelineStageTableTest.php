<?php

/**
 * Pins the default Sales Pipeline's full stage table.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PipelineStageData;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The default Sales Pipeline holds exactly the seven documented stages.
 */
#[CoversClass(\OCA\Pipelinq\Service\PipelineStageData::class)]
class DefaultSalesPipelineStageTableTest extends TestCase {

	/**
	 * Every stage's order, probability, closed/won flags and colour match the
	 * documented table; the pipeline is the default and totals in EUR.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-default-pipeline-data-integrity
	 *
	 * @return void
	 */
	public function testSalesPipelineHasTheDocumentedStageTable(): void {
		$data = (new PipelineStageData())->getSalesPipelineData();

		$expected = [
			['New', 0, 10, false, false, '#3b82f6'],
			['Contacted', 1, 20, false, false, '#8b5cf6'],
			['Qualified', 2, 40, false, false, '#f59e0b'],
			['Proposal', 3, 60, false, false, '#f97316'],
			['Negotiation', 4, 80, false, false, '#ef4444'],
			['Won', 5, 100, true, true, '#22c55e'],
			['Lost', 6, 0, true, false, '#6b7280'],
		];

		$actual = array_map(
			static fn (array $stage): array => [
				$stage['name'],
				$stage['order'],
				$stage['probability'],
				$stage['isClosed'],
				$stage['isWon'],
				$stage['color'],
			],
			$data['stages']
		);

		$this->assertSame(expected: $expected, actual: $actual);
		$this->assertTrue(condition: $data['isDefault']);
		$this->assertSame(expected: 'EUR', actual: $data['totalsLabel']);
	}//end testSalesPipelineHasTheDocumentedStageTable()
}//end class
