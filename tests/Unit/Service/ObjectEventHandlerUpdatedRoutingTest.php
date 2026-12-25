<?php

/**
 * Routing test for ObjectEventHandlerService::handleUpdated().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCA\Pipelinq\Service\SchemaMapService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Pins which diff checks handleUpdated() runs per entity type.
 *
 * @spec openspec/specs/openregister-integration/spec.md#scenario-objecteventhandlerservice-processes-updated-objects
 */
class ObjectEventHandlerUpdatedRoutingTest extends TestCase {

	/**
	 * Build the service for one entity type with the given diff-service mock.
	 *
	 * @param string                  $entityType  The type the schema map resolves to.
	 * @param ObjectUpdateDiffService $diffService The diff-service mock.
	 *
	 * @return ObjectEventHandlerService
	 */
	private function buildService(string $entityType, ObjectUpdateDiffService $diffService): ObjectEventHandlerService {
		$schemaMap = $this->createMock(originalClassName: SchemaMapService::class);
		$schemaMap->method('resolveEntityType')->willReturn($entityType);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(originalClassName: ObjectEventDispatcher::class));

		return new ObjectEventHandlerService(
			schemaMapService: $schemaMap,
			container: $container,
			diffService: $diffService,
		);
	}//end buildService()

	/**
	 * Build a minimal updated-object entity.
	 *
	 * @return object
	 */
	private function newEntity(): object {
		return new class {
			/**
			 * @return string
			 */
			public function getSchema(): string {
				return '7';
			}//end getSchema()

			/**
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['title' => 'X', 'assignee' => 'u2', 'stage' => 'Won', 'status' => 'done'];
			}//end getObject()

			/**
			 * @return int
			 */
			public function getId(): int {
				return 1;
			}//end getId()
		};
	}//end newEntity()

	/**
	 * Build a minimal pre-update entity.
	 *
	 * @return object
	 */
	private function oldEntity(): object {
		return new class {
			/**
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['title' => 'X', 'assignee' => 'u1', 'stage' => 'New', 'status' => 'new'];
			}//end getObject()
		};
	}//end oldEntity()

	/**
	 * A lead update checks assignee and stage, never request status.
	 *
	 * @return void
	 */
	public function testLeadUpdateChecksAssigneeAndStage(): void {
		$diff = $this->createMock(originalClassName: ObjectUpdateDiffService::class);
		$diff->expects($this->once())->method('dispatchAssigneeChangeIfNeeded');
		$diff->expects($this->once())->method('dispatchStageChangeIfNeeded');
		$diff->expects($this->never())->method('dispatchStatusChangeIfNeeded');

		$this->buildService(entityType: 'lead', diffService: $diff)->handleUpdated(
			newObject: $this->newEntity(),
			oldObject: $this->oldEntity()
		);
	}//end testLeadUpdateChecksAssigneeAndStage()

	/**
	 * A request update checks assignee and status, never lead stage.
	 *
	 * @return void
	 */
	public function testRequestUpdateChecksAssigneeAndStatus(): void {
		$diff = $this->createMock(originalClassName: ObjectUpdateDiffService::class);
		$diff->expects($this->once())->method('dispatchAssigneeChangeIfNeeded');
		$diff->expects($this->never())->method('dispatchStageChangeIfNeeded');
		$diff->expects($this->once())->method('dispatchStatusChangeIfNeeded');

		$this->buildService(entityType: 'request', diffService: $diff)->handleUpdated(
			newObject: $this->newEntity(),
			oldObject: $this->oldEntity()
		);
	}//end testRequestUpdateChecksAssigneeAndStatus()
}//end class
