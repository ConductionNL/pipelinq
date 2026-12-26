<?php

/**
 * Unit tests for LeadStageProbabilityListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\LeadStageEntry;
use OCA\Pipelinq\Listener\LeadStageProbabilityListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A lead moved to a stage takes the stage's probability (pipeline 43-45).
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
 */
class LeadStageProbabilityListenerTest extends TestCase {

	/**
	 * The listener over one pipeline.
	 *
	 * @param bool|null $readable       Whether the pipeline can be read; null when it finds nothing.
	 * @param string    $pipelineSchema The configured pipeline schema id.
	 *
	 * @return LeadStageProbabilityListener The listener.
	 */
	private function listener(?bool $readable = true, string $pipelineSchema = 's-pipeline'): LeadStageProbabilityListener {
		$pipeline = new ObjectEntity();
		$pipeline->setUuid('p-1');
		$pipeline->setObject(
			[
				'title' => 'Sales',
				'stages' => [
					['name' => 'Contacted', 'order' => 1, 'probability' => 20],
					['name' => 'Qualified', 'order' => 2, 'probability' => 40],
					['name' => 'Custom Review', 'order' => 3],
					['name' => 'Odd', 'order' => 4, 'probability' => 120],
					['name' => 'Likely', 'order' => 5, 'probability' => '66.6'],
				],
			]
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($readable === true) {
			$objects->method('find')->willReturn($pipeline);
		} else if ($readable === null) {
			$objects->method('find')->willReturn(null);
		} else {
			$objects->method('find')->willThrowException(new RuntimeException('gone'));
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => [
				'register' => 'r-1',
				'pipeline_schema' => $pipelineSchema,
				'lead_schema' => 's-lead',
			][$key] ?? $default
		);

		return new LeadStageProbabilityListener(new LeadStageEntry($objects, $config, $this->createMock(LoggerInterface::class), new RegisterResolverService($config)));
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('l-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Move a lead and return the data the listener added.
	 *
	 * @param array<string, mixed> $new      The lead as saved.
	 * @param array<string, mixed> $old      The lead as it was.
	 * @param bool                 $readable Whether the pipeline can be read.
	 * @param string               $schema   The schema id.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function move(array $new, array $old, bool $readable = true, string $schema = 's-lead'): array {
		$event = new ObjectUpdatingEvent($this->entity($schema, $new), $this->entity($schema, $old));
		$this->listener($readable)->handle($event);
		return (array)$event->getModifiedData();
	}//end move()

	/**
	 * Scenario 43: Contacted (20) to Qualified (40) sets the lead's probability to 40.
	 *
	 * @return void
	 */
	public function testAMoveTakesTheStageProbability(): void {
		$this->assertSame(
			['probability' => 40],
			$this->move(
				['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 20],
				['pipeline' => 'p-1', 'stage' => 'Contacted', 'probability' => 20]
			)
		);
	}//end testAMoveTakesTheStageProbability()

	/**
	 * Scenario 44: a stage without a probability, or with an invalid one, leaves the lead's value.
	 *
	 * @return void
	 */
	public function testAStageWithoutProbabilityLeavesTheLead(): void {
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Custom Review', 'probability' => 60], ['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 60]));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Odd', 'probability' => 60], ['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 60]));
	}//end testAStageWithoutProbabilityLeavesTheLead()

	/**
	 * A fractional or numeric-string stage probability is stored as the nearest whole percentage.
	 *
	 * @return void
	 */
	public function testAFractionalProbabilityIsRounded(): void {
		$this->assertSame(
			['probability' => 67],
			$this->move(
				new: ['pipeline' => 'p-1', 'stage' => 'Likely', 'probability' => 40],
				old: ['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 40]
			)
		);
	}//end testAFractionalProbabilityIsRounded()

	/**
	 * Scenario 45: a write that stays in its stage keeps a hand-set probability.
	 *
	 * @return void
	 */
	public function testStayingInTheStageKeepsTheProbability(): void {
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 55], ['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 40]));
	}//end testStayingInTheStageKeepsTheProbability()

	/**
	 * A lead moved onto another pipeline takes its new stage's probability.
	 *
	 * @return void
	 */
	public function testAPipelineChangeCountsAsAMove(): void {
		$this->assertSame(['probability' => 20], $this->move(['pipeline' => 'p-1', 'stage' => 'Contacted'], ['pipeline' => 'p-0', 'stage' => 'Contacted', 'probability' => 75]));
	}//end testAPipelineChangeCountsAsAMove()

	/**
	 * Other schemas, a lead without a stage, an unreadable pipeline and other events are left alone.
	 *
	 * @return void
	 */
	public function testLeavesEverythingElseAlone(): void {
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Qualified'], ['pipeline' => 'p-1', 'stage' => 'Contacted'], true, 's-ticket'));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => ''], ['pipeline' => 'p-1', 'stage' => 'Contacted']));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Qualified'], ['pipeline' => 'p-1', 'stage' => 'Contacted'], false));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 40], ['pipeline' => 'p-1', 'stage' => 'Contacted']));

		$creating = new ObjectCreatingEvent($this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Qualified']));
		$this->listener()->handle($creating);
		$this->assertSame([], (array)$creating->getModifiedData());
	}//end testLeavesEverythingElseAlone()

	/**
	 * Without a configured pipeline schema, or with a pipeline id that finds
	 * nothing, there is no stage to read, so the lead's probability stays.
	 *
	 * @return void
	 */
	public function testNoPipelineSchemaOrNoPipelineLeavesTheLead(): void {
		$new = $this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Qualified', 'probability' => 20]);
		$old = $this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Contacted', 'probability' => 20]);

		$event = new ObjectUpdatingEvent($new, $old);
		$this->listener(true, '')->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());

		$event = new ObjectUpdatingEvent($new, $old);
		$this->listener(null)->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());
	}//end testNoPipelineSchemaOrNoPipelineLeavesTheLead()
}//end class
