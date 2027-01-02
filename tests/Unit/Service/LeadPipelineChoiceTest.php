<?php

/**
 * Unit tests for LeadPipelineChoice: the lead pipeline and its first open stage.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/lead-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Service\LeadPipelineChoice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins which pipelines hold leads, which one is the default, and the first open stage.
 */
#[CoversClass(LeadPipelineChoice::class)]
class LeadPipelineChoiceTest extends TestCase {

	/**
	 * A pipeline scoped by entity type, by schema map, or not at all.
	 *
	 * @return void
	 */
	public function testAppliesToLeads(): void {
		$choice = new LeadPipelineChoice();
		$this->assertTrue($choice->appliesToLeads(pipeline: []));
		$this->assertTrue($choice->appliesToLeads(pipeline: ['entityType' => 'both']));
		$this->assertTrue($choice->appliesToLeads(pipeline: ['entityType' => 'lead']));
		$this->assertFalse($choice->appliesToLeads(pipeline: ['entityType' => 'request']));
	}//end testAppliesToLeads()

	/**
	 * The default lead pipeline wins; otherwise the first lead pipeline; a pipeline without an id or for requests never.
	 *
	 * @return void
	 */
	public function testDefaultPipeline(): void {
		$choice   = new LeadPipelineChoice();
		$requests = ['id' => 'p-req', 'entityType' => 'request', 'isDefault' => true];
		$first    = ['id' => 'p-1', 'entityType' => 'lead'];
		$marked   = ['id' => 'p-2', 'entityType' => 'lead', 'isDefault' => true];
		$noId     = ['id' => ' ', 'entityType' => 'lead', 'isDefault' => true];

		$this->assertSame('p-2', $choice->defaultPipeline(pipelines: [$requests, $noId, $first, $marked])['id']);
		$this->assertSame('p-1', $choice->defaultPipeline(pipelines: [$requests, $first])['id']);
		$this->assertNull($choice->defaultPipeline(pipelines: [$requests, $noId]));
		$this->assertNull($choice->defaultPipeline(pipelines: []));
	}//end testDefaultPipeline()

	/**
	 * The lowest order wins, a missing order reads as 1, and no stages gives null.
	 *
	 * @return void
	 */
	public function testLowestStage(): void {
		$choice = new LeadPipelineChoice();
		$this->assertSame(
			['name' => 'B', 'order' => 2],
			$choice->lowestStage(stages: [['name' => 'C', 'order' => 5], ['name' => 'B', 'order' => '2'], ['name' => 'D', 'order' => 9]])
		);
		$this->assertSame(['name' => 'Only', 'order' => 1], $choice->lowestStage(stages: ['x' => ['name' => 'Only']]));
		$this->assertNull($choice->lowestStage(stages: []));
	}//end testLowestStage()

	/**
	 * Closed and unnamed stages are passed over when picking the first open stage.
	 *
	 * @return void
	 */
	public function testFirstOpenStageSkipsClosedAndUnnamedStages(): void {
		$choice   = new LeadPipelineChoice();
		$pipeline = [
			'stages' => [
				['name' => 'Lost', 'order' => 1, 'isClosed' => true],
				['name' => '', 'order' => 2],
				'junk',
				['name' => 'Open', 'order' => 4],
				['name' => 'Later', 'order' => 6],
			],
		];
		$this->assertSame(['name' => 'Open', 'order' => 4], $choice->firstOpenStage(pipeline: $pipeline));
	}//end testFirstOpenStageSkipsClosedAndUnnamedStages()
}//end class
