<?php

/**
 * Unit tests for the stage counter behind the stage limit.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Listener\PipelineStageCounter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * How a pipeline names the schemas and columns its stages are counted on.
 */
#[CoversClass(PipelineStageCounter::class)]
class PipelineStageCounterTest extends TestCase {
	/**
	 * Build a counter over mocks.
	 *
	 * @return PipelineStageCounter
	 */
	private function counter(): PipelineStageCounter {
		return new PipelineStageCounter(
			objectService: $this->createMock(ObjectServiceInterface::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end counter()

	/**
	 * A pipeline without property mappings counts leads and requests on the stage column.
	 *
	 * @return void
	 */
	public function testAnUnmappedPipelineCountsLeadsAndRequests(): void {
		$this->assertSame(
			expected: [
				['schemaSlug' => 'lead', 'columnProperty' => 'stage'],
				['schemaSlug' => 'request', 'columnProperty' => 'stage'],
			],
			actual: $this->counter()->mappings(pipeline: [])
		);
		$this->assertSame(
			expected: [['schemaSlug' => 'lead', 'columnProperty' => 'stage']],
			actual: $this->counter()->mappings(pipeline: ['entityType' => 'lead'])
		);
	}//end testAnUnmappedPipelineCountsLeadsAndRequests()

	/**
	 * Declared mappings keep their column, default a blank one to stage, and skip a mapping without a schema.
	 *
	 * @return void
	 */
	public function testDeclaredMappingsKeepTheirColumn(): void {
		$pipeline = ['propertyMappings' => [
			['schemaSlug' => 'ticket', 'columnProperty' => 'phase'],
			['schemaSlug' => 'lead'],
			['columnProperty' => 'orphan'],
		]];

		$this->assertSame(
			expected: [
				['schemaSlug' => 'ticket', 'columnProperty' => 'phase'],
				['schemaSlug' => 'lead', 'columnProperty' => 'stage'],
			],
			actual: $this->counter()->mappings(pipeline: $pipeline)
		);
	}//end testDeclaredMappingsKeepTheirColumn()
}//end class
