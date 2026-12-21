<?php

/**
 * Pins the default pipelines' property mappings and the service request stages.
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
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PipelineStageData;
use PHPUnit\Framework\TestCase;

/**
 * The two pipelines a fresh install gets: how they place leads and requests,
 * and the five stages a service request moves through.
 */
final class PipelineStageDefaultsTest extends TestCase {

	/**
	 * The Sales pipeline places leads and requests by their stage, and totals leads by value.
	 *
	 * @return void
	 */
	public function testTheSalesPipelineCarriesExactlyTwoPropertyMappings(): void {
		$sales = (new PipelineStageData())->getSalesPipelineData();

		$this->assertCount(2, $sales['propertyMappings']);
		$this->assertSame('lead', $sales['propertyMappings'][0]['schemaSlug']);
		$this->assertSame('stage', $sales['propertyMappings'][0]['columnProperty']);
		$this->assertSame('value', $sales['propertyMappings'][0]['totalsProperty']);
		$this->assertSame('request', $sales['propertyMappings'][1]['schemaSlug']);
		$this->assertSame('stage', $sales['propertyMappings'][1]['columnProperty']);
		$this->assertNull($sales['propertyMappings'][1]['totalsProperty'] ?? null, 'requests have no stage total');
		$this->assertTrue($sales['isDefault']);

	}//end testTheSalesPipelineCarriesExactlyTwoPropertyMappings()

	/**
	 * The Service Requests pipeline has five stages in order, with the closed and won flags and colours.
	 *
	 * @return void
	 */
	public function testTheServiceRequestsPipelineHasTheFiveStagesInOrder(): void {
		$pipeline = (new PipelineStageData())->getServiceRequestsPipelineData();

		$this->assertFalse($pipeline['isDefault']);
		$this->assertCount(1, $pipeline['propertyMappings']);
		$this->assertSame('request', $pipeline['propertyMappings'][0]['schemaSlug']);
		$this->assertSame('status', $pipeline['propertyMappings'][0]['columnProperty']);
		$this->assertNull($pipeline['propertyMappings'][0]['totalsProperty'] ?? null);

		$expected = [
			['New', 0, false, false, '#3b82f6'],
			['In Progress', 1, false, false, '#f59e0b'],
			['Completed', 2, true, true, '#22c55e'],
			['Rejected', 3, true, false, '#ef4444'],
			['Converted to Case', 4, true, false, '#8b5cf6'],
		];
		$actual = array_map(
			static fn (array $s): array => [$s['name'], $s['order'], $s['isClosed'], $s['isWon'], $s['color']],
			$pipeline['stages']
		);
		$this->assertSame($expected, $actual);

	}//end testTheServiceRequestsPipelineHasTheFiveStagesInOrder()
}//end class
