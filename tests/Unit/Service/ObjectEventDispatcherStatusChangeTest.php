<?php

/**
 * Tests for the activity and notification a request status change produces.
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A status change reaches the activity stream and the assignee with the values it carries.
 */
class ObjectEventDispatcherStatusChangeTest extends TestCase {
	/**
	 * Mock notification service.
	 *
	 * @var NotificationService
	 */
	private NotificationService $notifyService;

	/**
	 * Mock activity service.
	 *
	 * @var ActivityService
	 */
	private ActivityService $activityService;

	/**
	 * The service under test.
	 *
	 * @var ObjectEventDispatcher
	 */
	private ObjectEventDispatcher $dispatcher;

	/**
	 * Build the dispatcher with "admin" as the signed-in user.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->notifyService = $this->createMock(originalClassName: NotificationService::class);
		$this->activityService = $this->createMock(originalClassName: ActivityService::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'admin');
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$userSession->method('getUser')->willReturn(value: $user);

		$this->dispatcher = new ObjectEventDispatcher(
			notifyService: $this->notifyService,
			activityService: $this->activityService,
			userSession: $userSession
		);
	}//end setUp()

	/**
	 * A request moved to completed is published with its title and status, and its assignee is told by name, with the author.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/request-management/spec.md#scenario-notification-on-status-change-to-terminal
	 */
	public function testACompletedRequestIsPublishedAndItsAssigneeIsNotified(): void {
		$this->activityService->expects($this->once())->method('publishStatusChanged')->with(
			title: 'Storing waterleiding',
			newStatus: 'completed',
			objectId: '456',
			affectedUser: $this->anything()
		);
		$this->notifyService->expects($this->once())->method('notifyStatusChange')->with(
			title: 'Storing waterleiding',
			newStatus: 'completed',
			assigneeUserId: 'jan',
			objectId: '456',
			author: 'admin'
		);

		$this->dispatcher->dispatchStatusChange('Storing waterleiding', '456', 'completed', 'jan');
	}//end testACompletedRequestIsPublishedAndItsAssigneeIsNotified()

	/**
	 * A request without an assignee still gets its activity entry, and nobody is notified.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/request-management/spec.md#scenario-activity-timeline-shows-status-changes
	 */
	public function testAStatusChangeWithoutAnAssigneeStillReachesTheTimeline(): void {
		$this->activityService->expects($this->once())->method('publishStatusChanged')->with(
			title: 'Storing waterleiding',
			newStatus: 'in_progress',
			objectId: '456',
			affectedUser: $this->anything()
		);
		$this->notifyService->expects($this->never())->method('notifyStatusChange');

		$this->dispatcher->dispatchStatusChange('Storing waterleiding', '456', 'in_progress', '');
	}//end testAStatusChangeWithoutAnAssigneeStillReachesTheTimeline()
}//end class
