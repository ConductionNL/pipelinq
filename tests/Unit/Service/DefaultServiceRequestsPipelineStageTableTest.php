<?php

/**
 * Unit test for the default Service Requests pipeline's stage table.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-default-pipelines-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PipelineStageData;
use PHPUnit\Framework\TestCase;

/**
 * The shipped Service Requests pipeline matches the documented stage table.
 */
class DefaultServiceRequestsPipelineStageTableTest extends TestCase {

	/**
	 * Every stage's title, order and closed/won flags match Scenario 11's
	 * table, no stage carries a probability, and the pipeline maps requests only.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-default-pipelines-mvp
	 *
	 * @return void
	 */
	public function testServiceRequestsPipelineHasTheDocumentedStageTable(): void {
		$data = (new PipelineStageData())->getServiceRequestsPipelineData();

		$expected = [
			['New', 0, false, false],
			['In Progress', 1, false, false],
			['Completed', 2, true, true],
			['Rejected', 3, true, false],
			['Converted to Case', 4, true, false],
		];

		$actual = array_map(
			static fn (array $stage): array => [
				$stage['name'],
				$stage['order'],
				$stage['isClosed'],
				$stage['isWon'],
			],
			$data['stages']
		);

		$this->assertSame(expected: 'Service Requests', actual: $data['title']);
		$this->assertSame(expected: $expected, actual: $actual);
		foreach ($data['stages'] as $stage) {
			$this->assertArrayNotHasKey(key: 'probability', array: $stage);
		}

		$this->assertSame(expected: ['request'], actual: array_column($data['propertyMappings'], 'schemaSlug'));
	}//end testServiceRequestsPipelineHasTheDocumentedStageTable()
}//end class
