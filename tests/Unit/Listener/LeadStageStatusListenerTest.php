<?php

/**
 * Unit tests for LeadStageStatusListener.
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
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\LeadStageEntry;
use OCA\Pipelinq\Listener\LeadStageStatusListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A lead's status follows the stage it is moved to (lead-management 33-36).
 */
class LeadStageStatusListenerTest extends TestCase {

	/**
	 * The listener over one pipeline.
	 *
	 * @param bool|null $readable       Whether the pipeline can be read; null when it finds nothing.
	 * @param string    $pipelineSchema The configured pipeline schema id.
	 *
	 * @return LeadStageStatusListener The listener.
	 */
	private function listener(?bool $readable = true, string $pipelineSchema = 's-pipeline'): LeadStageStatusListener {
		$pipeline = new ObjectEntity();
		$pipeline->setUuid('p-1');
		$pipeline->setObject(
			[
				'title' => 'Sales',
				'stages' => [
					['name' => 'Contacted', 'order' => 1, 'isClosed' => false],
					['name' => 'Negotiation', 'order' => 2],
					['name' => 'Won', 'order' => 3, 'isClosed' => true, 'isWon' => true],
					['name' => 'Lost', 'order' => 4, 'isClosed' => true, 'isWon' => false, 'offPath' => true],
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

		return new LeadStageStatusListener(new LeadStageEntry($objects, $config, $this->createMock(LoggerInterface::class), new RegisterResolverService($config)));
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
	 * Scenario 35: a lost lead moved back to an open stage is open again; a won one too.
	 *
	 * @return void
	 */
	public function testAClosedLeadMovedToAnOpenStageReopens(): void {
		$this->assertSame(
			['status' => 'open'],
			$this->move(
				['pipeline' => 'p-1', 'stage' => 'Contacted', 'status' => 'lost'],
				['pipeline' => 'p-1', 'stage' => 'Lost', 'status' => 'lost']
			)
		);
		$this->assertSame(
			['status' => 'open'],
			$this->move(
				['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'won'],
				['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'won']
			)
		);
	}//end testAClosedLeadMovedToAnOpenStageReopens()

	/**
	 * Scenarios 33, 34 and 36: an open lead moved to the won stage is won, to another closed stage lost.
	 *
	 * @return void
	 */
	public function testAClosedStageClosesTheLead(): void {
		$this->assertSame(['status' => 'won'], $this->move(['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'open'], ['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'open']));
		$this->assertSame(['status' => 'lost'], $this->move(['pipeline' => 'p-1', 'stage' => 'Lost', 'status' => 'open'], ['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'open']));
		$this->assertSame(['status' => 'lost'], $this->move(['pipeline' => 'p-1', 'stage' => 'Lost', 'status' => 'won'], ['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'won']));
	}//end testAClosedStageClosesTheLead()

	/**
	 * A move whose status already fits, or a write that stays in its stage, adds nothing.
	 *
	 * @return void
	 */
	public function testAFittingStatusOrTheSameStageChangesNothing(): void {
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'open'], ['pipeline' => 'p-1', 'stage' => 'Contacted', 'status' => 'open']));
		// A lead closed through the lifecycle keeps its stage: the close is not undone.
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'lost'], ['pipeline' => 'p-1', 'stage' => 'Negotiation', 'status' => 'open']));
	}//end testAFittingStatusOrTheSameStageChangesNothing()

	/**
	 * Other schemas, a lead without a stage, an unknown stage, an unreadable pipeline and other events are left alone.
	 *
	 * @return void
	 */
	public function testLeavesEverythingElseAlone(): void {
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'open'], ['pipeline' => 'p-1', 'stage' => 'Contacted'], true, 's-ticket'));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => '', 'status' => 'lost'], ['pipeline' => 'p-1', 'stage' => 'Lost']));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Elsewhere', 'status' => 'lost'], ['pipeline' => 'p-1', 'stage' => 'Lost']));
		$this->assertSame([], $this->move(['pipeline' => 'p-1', 'stage' => 'Contacted', 'status' => 'lost'], ['pipeline' => 'p-1', 'stage' => 'Lost'], false));

		$creating = new ObjectCreatingEvent($this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'open']));
		$this->listener()->handle($creating);
		$this->assertSame([], (array)$creating->getModifiedData());
	}//end testLeavesEverythingElseAlone()

	/**
	 * Without a configured pipeline schema there is no stage to read, so a
	 * move to a closing stage leaves the lead's status alone.
	 *
	 * @return void
	 */
	public function testNoPipelineSchemaLeavesTheStatus(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'open']),
			$this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Contacted', 'status' => 'open'])
		);
		$this->listener(true, '')->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());

		$event = new ObjectUpdatingEvent(
			$this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Won', 'status' => 'open']),
			$this->entity('s-lead', ['pipeline' => 'p-1', 'stage' => 'Contacted', 'status' => 'open'])
		);
		$this->listener()->handle($event);
		$this->assertNotSame([], (array)$event->getModifiedData(), 'the same move with the schema configured does close the lead');
	}//end testNoPipelineSchemaLeavesTheStatus()
}//end class
