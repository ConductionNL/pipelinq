<?php

/**
 * ProgrammeController: closing an estimation cycle, linking work, and how an
 * object that cannot be read is refused.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Controller\ProgrammeController;
use OCA\Pipelinq\Kernel\Contracts\ProgrammeEstimationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProgrammePortfolioServiceInterface;
use OCP\App\IAppManager;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Controller\ProgrammeController::class)]
class ProgrammeControllerCycleTest extends TestCase {

	/**
	 * Portfolio service double.
	 *
	 * @var ProgrammePortfolioServiceInterface&MockObject
	 */
	private ProgrammePortfolioServiceInterface&MockObject $portfolio;

	/**
	 * Estimation service double.
	 *
	 * @var ProgrammeEstimationServiceInterface&MockObject
	 */
	private ProgrammeEstimationServiceInterface&MockObject $estimation;

	/**
	 * Object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * App manager double.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $apps;

	/**
	 * Set up the doubles and the controller's collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->portfolio = $this->createMock(ProgrammePortfolioServiceInterface::class);
		$this->estimation = $this->createMock(ProgrammeEstimationServiceInterface::class);
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->apps = $this->createMock(IAppManager::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @param array<string, string> $requestParams The request parameters the action reads.
	 *
	 * @return ProgrammeController
	 */
	private function controller(array $requestParams = []): ProgrammeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $requestParams[$key] ?? $default
		);

		return new ProgrammeController($request, $this->portfolio, $this->estimation, $this->objects, $this->apps);
	}//end controller()

	/**
	 * An entity that serialises to the value given.
	 *
	 * @param mixed $data The serialised value.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(mixed $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * A cycle's chart reads the planninq iteration and the programme tasks in it.
	 *
	 * @return void
	 */
	public function testCycleChartReadsTheIterationWithItsTasks(): void {
		$iteration = ['id' => 'it-1', 'name' => 'Sprint 4', 'status' => 'closed', 'snapshots' => [['version' => 1, 'done' => 3, 'total' => 5]]];
		$this->objects->expects($this->once())->method('find')->with(...LegacyObjectArgs::with(method: 'find', expected: [
				'id' => 'it-1',
			]))->willReturn($this->entity($iteration));
		$this->portfolio->expects($this->once())->method('read')->with(schemaKey: 'programmeTask_schema', filters: ['cycle' => 'it-1'])->willReturn([['id' => 't-1']]);
		$this->estimation->expects($this->once())->method('chartFor')
			->with(cycle: $iteration, tasks: [['id' => 't-1']])
			->willReturn(['chart' => ['done' => 3], 'live' => ['done' => 0, 'total' => 1], 'source' => 'snapshot']);

		$response = $this->controller()->cycleChart(' it-1 ');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('snapshot', $response->getData()['source']);
	}//end testCycleChartReadsTheIterationWithItsTasks()

	/**
	 * A cycle that is blank, missing (planninq absent), unreadable or not an object is refused, and no chart is drawn.
	 *
	 * @return void
	 */
	public function testAnUnreadableCycleIsRefused(): void {
		$this->estimation->expects($this->never())->method('chartFor');
		$this->objects->method('find')->willReturnCallback(
			function (string $id): ?ObjectEntityInterface {
				return match ($id) {
					'missing' => null,
					'broken' => throw new RuntimeException('no access'),
					default => $this->entity('a string'),
				};
			}
		);

		foreach (['  ', 'missing', 'broken', 'scalar'] as $id) {
			$response = $this->controller()->cycleChart($id);
			$this->assertSame(403, $response->getStatus(), $id);
			$this->assertSame(['error' => 'You may not read this cycle.'], $response->getData(), $id);
		}
	}//end testAnUnreadableCycleIsRefused()

	/**
	 * Linking work passes every field on and answers with the service's status.
	 *
	 * @return void
	 */
	public function testLinkWorkPassesEveryField(): void {
		$this->portfolio->expects($this->once())->method('linkWork')
			->with(programmeId: 'p-1', domainObjectType: 'decidiq.motion', domainObjectRef: 'm-9', title: 'Motion 9')
			->willReturn(['status' => 201, 'workItem' => ['id' => 'w-1']]);

		$response = $this->controller(['domainObjectType' => 'decidiq.motion', 'domainObjectRef' => 'm-9', 'title' => 'Motion 9'])->linkWork('p-1');

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['workItem' => ['id' => 'w-1']], $response->getData());
	}//end testLinkWorkPassesEveryField()

	/**
	 * When the enabled apps cannot be read, work items are presented with none.
	 *
	 * @return void
	 */
	public function testWorkItemsWithoutTheAppListPresentNoInstalledApps(): void {
		$this->apps->method('getEnabledApps')->willThrowException(new RuntimeException('app store down'));
		$this->portfolio->method('workItemsOf')->with(programmeId: 'p-1')->willReturn([['id' => 'w-1']]);
		$this->portfolio->expects($this->once())->method('presentWorkItem')
			->with(workItem: ['id' => 'w-1'], resolvedTitles: [], installedApps: [])
			->willReturn(['id' => 'w-1', 'title' => 'Motion 9']);

		$this->assertSame(['workItems' => [['id' => 'w-1', 'title' => 'Motion 9']]], $this->controller()->workItems('p-1')->getData());
	}//end testWorkItemsWithoutTheAppListPresentNoInstalledApps()
}//end class
