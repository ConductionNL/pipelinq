<?php

/**
 * Unit tests for ObjectUpdateDiffService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ObjectEventTarget;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for ObjectUpdateDiffService.
 */
#[CoversClass(\OCA\Pipelinq\Service\ObjectUpdateDiffService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ObjectEventTarget::class)]
class ObjectUpdateDiffServiceTest extends TestCase {
	/**
	 * The service under test.
	 *
	 * @var ObjectUpdateDiffService
	 */
	private ObjectUpdateDiffService $service;

	/**
	 * Mock dispatcher.
	 *
	 * @var ObjectEventDispatcher
	 */
	private ObjectEventDispatcher $dispatcher;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new ObjectUpdateDiffService();
		$this->dispatcher = $this->createMock(ObjectEventDispatcher::class);
	}//end setUp()

	/**
	 * Test assignee change dispatches event.
	 *
	 * @return void
	 */
	public function testAssigneeChangeDispatches(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatchAssigneeChange')
			->with('lead', 'Deal', '123', 'user2');

		$this->service->dispatchAssigneeChangeIfNeeded(
			change: [
				'new' => [],
				'old' => ['assignee' => 'user1'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user2',
			],
			dispatcher: $this->dispatcher
		);
	}//end testAssigneeChangeDispatches()

	/**
	 * A reassignment tells the previous handler; a first assignment does not.
	 *
	 * @return void
	 */
	public function testReassignmentTellsThePreviousHandlerOnly(): void {
		$told = [];
		$this->dispatcher->method('dispatchReassignedAway')->willReturnCallback(
			function (ObjectEventTarget $target, string $previousAssignee) use (&$told): void {
				$told[] = [$target->assignee, $target->entityType, $previousAssignee];
			}
		);
		$change = ['new' => [], 'entityType' => 'ticket', 'title' => 'Deal', 'objectId' => '123', 'assignee' => 'user2'];

		$this->service->dispatchAssigneeChangeIfNeeded(change: $change + ['old' => ['assignee' => 'user1']], dispatcher: $this->dispatcher);
		$this->service->dispatchAssigneeChangeIfNeeded(change: $change + ['old' => ['assignee' => '']], dispatcher: $this->dispatcher);

		$this->assertSame(expected: [['user2', 'ticket', 'user1']], actual: $told);
	}//end testReassignmentTellsThePreviousHandlerOnly()

	/**
	 * Test same assignee does not dispatch.
	 *
	 * @return void
	 */
	public function testSameAssigneeNoDispatch(): void {
		$this->dispatcher->expects($this->never())
			->method('dispatchAssigneeChange');

		$this->service->dispatchAssigneeChangeIfNeeded(
			change: [
				'new' => [],
				'old' => ['assignee' => 'user1'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testSameAssigneeNoDispatch()

	/**
	 * Test empty assignee does not dispatch.
	 *
	 * @return void
	 */
	public function testEmptyAssigneeNoDispatch(): void {
		$this->dispatcher->expects($this->never())
			->method('dispatchAssigneeChange');

		$this->service->dispatchAssigneeChangeIfNeeded(
			change: [
				'new' => [],
				'old' => ['assignee' => 'user1'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => '',
			],
			dispatcher: $this->dispatcher
		);
	}//end testEmptyAssigneeNoDispatch()

	/**
	 * Test stage change dispatches regular stage change.
	 *
	 * @return void
	 */
	public function testStageChangeDispatchesRegular(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatchStageChange')
			->with('Deal', '123', 'Negotiation', 'user1');

		$this->service->dispatchStageChangeIfNeeded(
			change: [
				'new' => ['stage' => 'Negotiation'],
				'old' => ['stage' => 'New'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testStageChangeDispatchesRegular()

	/**
	 * Test stage Won dispatches deal won.
	 *
	 * @return void
	 */
	public function testStageWonDispatchesDealWon(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatchDealWon')
			->with('Deal', '50000', '123', 'user1');

		$this->service->dispatchStageChangeIfNeeded(
			change: [
				'new' => ['stage' => 'Won', 'value' => '50000'],
				'old' => ['stage' => 'Negotiation'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testStageWonDispatchesDealWon()

	/**
	 * Test stage Lost dispatches deal lost.
	 *
	 * @return void
	 */
	public function testStageLostDispatchesDealLost(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatchDealLost')
			->with('Deal', '123', 'user1');

		$this->service->dispatchStageChangeIfNeeded(
			change: [
				'new' => ['stage' => 'Lost'],
				'old' => ['stage' => 'Negotiation'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testStageLostDispatchesDealLost()

	/**
	 * Test same stage does not dispatch.
	 *
	 * @return void
	 */
	public function testSameStageNoDispatch(): void {
		$this->dispatcher->expects($this->never())
			->method('dispatchStageChange');

		$this->service->dispatchStageChangeIfNeeded(
			change: [
				'new' => ['stage' => 'New'],
				'old' => ['stage' => 'New'],
				'entityType' => 'lead',
				'title' => 'Deal',
				'objectId' => '123',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testSameStageNoDispatch()

	/**
	 * Test status change dispatches.
	 *
	 * @return void
	 */
	public function testStatusChangeDispatches(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatchStatusChange')
			->with('Request', '456', 'completed', 'user1');

		$this->service->dispatchStatusChangeIfNeeded(
			change: [
				'new' => ['status' => 'completed'],
				'old' => ['status' => 'new'],
				'entityType' => 'lead',
				'title' => 'Request',
				'objectId' => '456',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testStatusChangeDispatches()

	/**
	 * Test same status does not dispatch.
	 *
	 * @return void
	 */
	public function testSameStatusNoDispatch(): void {
		$this->dispatcher->expects($this->never())
			->method('dispatchStatusChange');

		$this->service->dispatchStatusChangeIfNeeded(
			change: [
				'new' => ['status' => 'new'],
				'old' => ['status' => 'new'],
				'entityType' => 'lead',
				'title' => 'Request',
				'objectId' => '456',
				'assignee' => 'user1',
			],
			dispatcher: $this->dispatcher
		);
	}//end testSameStatusNoDispatch()

	/**
	 * A value delta at or above the epsilon counts as a change, a rounding-noise delta does not.
	 *
	 * @return void
	 */
	public function testHasValueChangedComparesWithEpsilon(): void {
		$this->assertTrue($this->service->hasValueChanged(newData: ['value' => '100.50'], oldData: ['value' => 100]));
		$this->assertTrue($this->service->hasValueChanged(newData: ['value' => 5], oldData: []));
		$this->assertTrue($this->service->hasValueChanged(newData: ['value' => 1.0002], oldData: ['value' => 1.0]));
		$this->assertFalse($this->service->hasValueChanged(newData: ['value' => 1.00001], oldData: ['value' => 1.0]));
		$this->assertFalse($this->service->hasValueChanged(newData: [], oldData: ['value' => 0]));
	}//end testHasValueChangedComparesWithEpsilon()
}//end class
