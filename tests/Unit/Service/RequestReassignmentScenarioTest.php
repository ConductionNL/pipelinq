<?php

/**
 * Scenario test: a request reassigned to another handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventTarget;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A request (stored as a ticket) moved from Jan to Maria by admin.
 *
 * The update diff, the dispatcher and the notification service run for
 * real; only the Nextcloud notification manager, the activity service and
 * the session are doubles.
 *
 * @spec openspec/specs/request-management/spec.md#scenario-notification-on-reassignment
 */
class RequestReassignmentScenarioTest extends TestCase {

	/**
	 * Notifications handed to the Nextcloud manager, as [user, subject, parameters].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $sent = [];

	/**
	 * Run the reassignment of "Storing waterleiding" from jan to maria by admin.
	 *
	 * @param ActivityService $activity The activity double.
	 * @param string          $previous The previous handler.
	 *
	 * @return void
	 */
	private function reassign(ActivityService $activity, string $previous = 'jan'): void {
		$manager = $this->createMock(type: IManager::class);
		$manager->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());
		$manager->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$this->sent[] = [$notification->getUser(), $notification->getSubject(), $notification->getSubjectParameters()];
			}
		);

		$config = $this->createMock(type: IConfig::class);
		$config->method('getUserValue')->willReturn('true');

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$logger     = $this->createMock(type: LoggerInterface::class);
		$notifier   = new NotificationService(notificationManager: $manager, config: $config, logger: $logger);
		$dispatcher = new ObjectEventDispatcher(notifyService: $notifier, activityService: $activity, userSession: $session);

		(new ObjectUpdateDiffService())->dispatchAssigneeChangeIfNeeded(
			change: [
				'new' => ['assignee' => 'maria'],
				'old' => ['assignee' => $previous],
				'entityType' => 'ticket',
				'title' => 'Storing waterleiding',
				'objectId' => 'req-1',
				'assignee' => 'maria',
			],
			dispatcher: $dispatcher
		);
	}//end reassign()

	/**
	 * A notification that keeps what is set on it.
	 *
	 * @return INotification
	 */
	private function notification(): INotification {
		$state        = ['user' => '', 'subject' => '', 'parameters' => []];
		$notification = $this->createMock(type: INotification::class);
		foreach (['setApp', 'setDateTime', 'setObject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$notification->method('setUser')->willReturnCallback(
			function (string $user) use (&$state, $notification): INotification {
				$state['user'] = $user;
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters = []) use (&$state, $notification): INotification {
				$state['subject']    = $subject;
				$state['parameters'] = $parameters;
				return $notification;
			}
		);
		$notification->method('getUser')->willReturnCallback(
			function () use (&$state) {
				return $state['user'];
			}
		);
		$notification->method('getSubject')->willReturnCallback(
			function () use (&$state) {
				return $state['subject'];
			}
		);
		$notification->method('getSubjectParameters')->willReturnCallback(
			function () use (&$state) {
				return $state['parameters'];
			}
		);

		return $notification;
	}//end notification()

	/**
	 * Maria is told she was assigned the request, by admin; Jan is told it moved to Maria.
	 *
	 * @return void
	 */
	public function testBothHandlersAreNotifiedOfTheReassignment(): void {
		$this->reassign(activity: $this->createMock(type: ActivityService::class));

		$this->assertSame(
			expected: [
				['maria', 'ticket_assigned', ['title' => 'Storing waterleiding', 'entityType' => 'ticket', 'author' => 'admin']],
				['jan', 'ticket_reassigned_away', ['title' => 'Storing waterleiding', 'entityType' => 'ticket', 'author' => 'admin', 'newAssignee' => 'maria']],
			],
			actual: $this->sent,
			message: 'the new handler is told of the assignment and the previous handler of the move, each once'
		);
	}//end testBothHandlersAreNotifiedOfTheReassignment()

	/**
	 * A request that gets its first assignee tells nobody else; a handler who reassigns away from themself is not told.
	 *
	 * @return void
	 */
	public function testNoOneIsToldOfAFirstAssignmentOrOfTheirOwnChange(): void {
		$this->reassign(activity: $this->createMock(type: ActivityService::class), previous: '');
		$this->assertSame(
			expected: ['maria'],
			actual: array_column(array: $this->sent, column_key: 0),
			message: 'a first assignment notifies only the new handler'
		);

		$this->sent = [];
		$this->reassign(activity: $this->createMock(type: ActivityService::class), previous: 'admin');
		$this->assertSame(
			expected: ['maria'],
			actual: array_column(array: $this->sent, column_key: 0),
			message: 'the author reassigning away from themself is not told'
		);
	}//end testNoOneIsToldOfAFirstAssignmentOrOfTheirOwnChange()

	/**
	 * The reassignment is published to the activity stream with the new handler.
	 *
	 * @return void
	 */
	public function testTheReassignmentIsPublishedAsAnActivity(): void {
		$activity = $this->createMock(type: ActivityService::class);
		$activity->expects($this->once())->method('publishAssigned')->with(new ObjectEventTarget(title: 'Storing waterleiding', objectId: 'req-1', assignee: 'maria', entityType: 'ticket'));

		$this->reassign(activity: $activity);
	}//end testTheReassignmentIsPublishedAsAnActivity()
}//end class
