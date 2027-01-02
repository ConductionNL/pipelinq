<?php

/**
 * A lead reassigned by another app notifies and logs the same way as one reassigned in pipelinq.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\ObjectEventListener;
use OCA\Pipelinq\Service\ObjectNotice;
use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventTarget;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The whole path from OpenRegister's update event to the assignment activity and notification,
 * with no pipelinq request or signed-in pipelinq user behind the change.
 */
#[CoversClass(ObjectEventListener::class)]
#[CoversClass(ObjectEventHandlerService::class)]
#[CoversClass(ObjectUpdateDiffService::class)]
#[CoversClass(ObjectEventDispatcher::class)]
#[UsesClass(\OCA\Pipelinq\Listener\Support\QuietWrite::class)]
#[UsesClass(\OCA\Pipelinq\Service\ObjectEventTarget::class)]
class ObjectEventListenerReassignedElsewhereTest extends TestCase {
	/**
	 * The notification service, mocked.
	 *
	 * @var NotificationService&MockObject
	 */
	private NotificationService&MockObject $notifications;

	/**
	 * The activity service, mocked.
	 *
	 * @var ActivityService&MockObject
	 */
	private ActivityService&MockObject $activity;

	/**
	 * The listener under test, wired to the real handler, diff and dispatcher.
	 *
	 * @var ObjectEventListener
	 */
	private ObjectEventListener $listener;

	/**
	 * Wire the real event path with the outbound services mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->notifications = $this->createMock(type: NotificationService::class);
		$this->activity = $this->createMock(type: ActivityService::class);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$dispatcher = new ObjectEventDispatcher(
			notifyService: $this->notifications,
			activityService: $this->activity,
			userSession: $session,
		);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(ObjectEventDispatcher::class)->willReturn($dispatcher);

		$schemaMap = $this->createMock(type: SchemaMapService::class);
		$schemaMap->method('resolveEntityType')->willReturnMap([['7', 'lead']]);

		$handler = new ObjectEventHandlerService(
			schemaMapService: $schemaMap,
			container: $container,
			diffService: new ObjectUpdateDiffService(),
		);
		$this->listener = new ObjectEventListener(handlerService: $handler);
	}//end setUp()

	/**
	 * Build a lead as OpenRegister stores it.
	 *
	 * @param string $assignee The lead's assignee.
	 *
	 * @return ObjectEntity
	 */
	private function lead(string $assignee): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setId(42);
		$entity->setSchema('7');
		$entity->setObject(['title' => 'Bakker BV renovation', 'assignee' => $assignee, 'stage' => 'Proposal']);
		return $entity;
	}//end lead()

	/**
	 * GIVEN a lead stored in OpenRegister
	 * WHEN another app changes the lead's assignee through OpenRegister
	 * THEN the new assignee receives the lead assigned notification
	 * AND the change appears in the pipelinq activity stream
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 *
	 * @return void
	 */
	public function testALeadReassignedFromAnotherAppNotifiesAndLogsTheNewAssignee(): void {
		$this->notifications->expects($this->once())->method('notifyAssignment')->with(
			new ObjectNotice(title: 'Bakker BV renovation', recipientId: 'jeroen', objectId: '42', author: ''),
			'lead',
		);
		$this->activity->expects($this->once())->method('publishAssigned')->with(
			new ObjectEventTarget(title: 'Bakker BV renovation', objectId: '42', assignee: 'jeroen', entityType: 'lead'),
		);

		$this->listener->handle(event: new ObjectUpdatedEvent(newObject: $this->lead(assignee: 'jeroen'), oldObject: $this->lead(assignee: 'sanne')));
	}//end testALeadReassignedFromAnotherAppNotifiesAndLogsTheNewAssignee()

	/**
	 * An update from another app that keeps the assignee sends no assignment notice.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheAssigneeSendsNoAssignmentNotice(): void {
		$this->notifications->expects($this->never())->method('notifyAssignment');
		$this->activity->expects($this->never())->method('publishAssigned');

		$this->listener->handle(event: new ObjectUpdatedEvent(newObject: $this->lead(assignee: 'sanne'), oldObject: $this->lead(assignee: 'sanne')));
	}//end testAnUpdateThatKeepsTheAssigneeSendsNoAssignmentNotice()
}//end class
