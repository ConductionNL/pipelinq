<?php

/**
 * Unit tests for NotificationService.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\NotificationService;
use OCP\IConfig;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for NotificationService.
 */
class NotificationServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var NotificationService
	 */
	private NotificationService $service;

	/**
	 * Mock notification manager.
	 *
	 * @var IManager
	 */
	private IManager $notificationManager;

	/**
	 * Mock config.
	 *
	 * @var IConfig
	 */
	private IConfig $config;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->notificationManager = $this->createMock(originalClassName: IManager::class);
		$this->config = $this->createMock(originalClassName: IConfig::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new NotificationService(
			notificationManager: $this->notificationManager,
			config: $this->config,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Test notifyAssignment skips when author equals assignee.
	 *
	 * @return void
	 */
	public function testNotifyAssignmentSkipsSelfAssignment(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->notifyAssignment(
			entityType: 'lead',
			title: 'Test Lead',
			assigneeUserId: 'admin',
			objectId: '123',
			author: 'admin'
		);
	}//end testNotifyAssignmentSkipsSelfAssignment()

	/**
	 * Test notifyAssignment sends notification for lead.
	 *
	 * @return void
	 */
	public function testNotifyAssignmentSendsForLead(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setSubject')
			->with('lead_assigned', $this->anything());

		$this->service->notifyAssignment(
			entityType: 'lead',
			title: 'Test Lead',
			assigneeUserId: 'user2',
			objectId: '123',
			author: 'admin'
		);
	}//end testNotifyAssignmentSendsForLead()

	/**
	 * A user who never changed a setting still receives the notification: the stored value is
	 * absent, so the config returns the default the service passes, and that default is 'true'.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#scenario-default-notification-settings
	 *
	 * @return void
	 */
	public function testAUserWhoNeverChangedSettingsIsNotifiedByDefault(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$defaults = [];
		$this->config->method('getUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, string $default = '') use (&$defaults): string {
				$defaults[$key] = $default;
				return $default;
			}
		);
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$this->service->notifyAssignment(
			entityType: 'lead',
			title: 'Test Lead',
			assigneeUserId: 'user2',
			objectId: '123',
			author: 'admin'
		);

		$this->assertSame(expected: ['notify_assignments' => 'true'], actual: $defaults);
	}//end testAUserWhoNeverChangedSettingsIsNotifiedByDefault()

	/**
	 * A ticket assignment sends ticket_assigned about the ticket, so its link opens the ticket page.
	 *
	 * @return void
	 */
	public function testNotifyAssignmentSendsForTicket(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('ticket', '456')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setSubject')
			->with('ticket_assigned', $this->anything());

		$this->service->notifyAssignment(
			entityType: 'ticket',
			title: 'Test Ticket',
			assigneeUserId: 'user2',
			objectId: '456',
			author: 'admin'
		);
	}//end testNotifyAssignmentSendsForTicket()

	/**
	 * Test notification is suppressed when user setting is false.
	 *
	 * @return void
	 */
	public function testNotificationSuppressedByUserSetting(): void {
		$this->config->method('getUserValue')->willReturn('false');
		$this->notificationManager->expects($this->never())->method('notify');

		$this->service->notifyAssignment(
			entityType: 'lead',
			title: 'Test',
			assigneeUserId: 'user2',
			objectId: '123',
			author: 'admin'
		);
	}//end testNotificationSuppressedByUserSetting()

	/**
	 * Switching off "Lead & request assignments" reads the notify_assignments key for the assignee
	 * and sends nothing, for a lead and for a ticket alike.
	 *
	 * @return void
	 */
	public function testSwitchedOffAssignmentsAreReadFromNotifyAssignments(): void {
		$keys = [];
		$this->config->method('getUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, string $default = '') use (&$keys): string {
				$keys[] = [$userId, $appName, $key];
				return 'false';
			}
		);
		$this->notificationManager->expects($this->never())->method('notify');

		foreach (['lead', 'ticket'] as $type) {
			$this->service->notifyAssignment(entityType: $type, title: 'Test', assigneeUserId: 'user2', objectId: '123', author: 'admin');
		}

		$this->assertSame(
			expected: [['user2', 'pipelinq', 'notify_assignments'], ['user2', 'pipelinq', 'notify_assignments']],
			actual: $keys
		);
	}//end testSwitchedOffAssignmentsAreReadFromNotifyAssignments()

	/**
	 * Test notifyStageChange skips self-notification.
	 *
	 * @return void
	 */
	public function testNotifyStageChangeSkipsSelf(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->notifyStageChange(
			title: 'Test Lead',
			newStage: 'Won',
			assigneeUserId: 'admin',
			objectId: '123',
			author: 'admin'
		);
	}//end testNotifyStageChangeSkipsSelf()

	/**
	 * Test notifyStatusChange skips self-notification.
	 *
	 * @return void
	 */
	public function testNotifyStatusChangeSkipsSelf(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->notifyStatusChange(
			title: 'Test Request',
			newStatus: 'completed',
			assigneeUserId: 'admin',
			objectId: '456',
			author: 'admin'
		);
	}//end testNotifyStatusChangeSkipsSelf()

	/**
	 * A status change the assignee made themselves notifies nobody, even with the category switched on.
	 *
	 * @return void
	 */
	public function testASelfStatusChangeNotifiesNobodyWithTheCategoryOn(): void {
		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->expects($this->never())->method('createNotification');
		$this->notificationManager->expects($this->never())->method('notify');

		$this->service->notifyStatusChange(
			title: 'Storing waterleiding',
			newStatus: 'completed',
			assigneeUserId: 'jan',
			objectId: '456',
			author: 'jan'
		);
	}//end testASelfStatusChangeNotifiesNobodyWithTheCategoryOn()

	/**
	 * Control for the self-action rule: someone else's status change does notify the assignee.
	 *
	 * @return void
	 */
	public function testAnotherUsersStatusChangeNotifiesTheAssignee(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$this->service->notifyStatusChange(
			title: 'Storing waterleiding',
			newStatus: 'completed',
			assigneeUserId: 'jan',
			objectId: '456',
			author: 'piet'
		);
	}//end testAnotherUsersStatusChangeNotifiesTheAssignee()

	/**
	 * Test notifyNoteAdded skips self-notification.
	 *
	 * @return void
	 */
	public function testNotifyNoteAddedSkipsSelf(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->notifyNoteAdded(
			entityType: 'lead',
			entityTitle: 'Test Lead',
			assigneeUserId: 'admin',
			objectId: '123',
			author: 'admin'
		);
	}//end testNotifyNoteAddedSkipsSelf()

	/**
	 * Test sendNotification sends a lead_lost notification to assignee.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reverse-2026-05-26-be-activity-notify/tasks.md#task-2
	 */
	public function testNotifyDealLostSendsNotification(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setUser')->with('user2')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')
			->with(
				'lead_lost',
				$this->callback(
					callback: function ($params) {
						return $params['title'] === 'Lost Deal' && $params['author'] === 'admin';
					}
				)
			);

		$this->service->sendNotification(
			userId: 'user2',
			subject: 'lead_lost',
			parameters: ['title' => 'Lost Deal', 'author' => 'admin'],
			objectType: 'lead',
			objectId: '42'
		);
	}//end testNotifyDealLostSendsNotification()

	/**
	 * Test sendNotification dispatches an arbitrary notification subject.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reverse-2026-05-26-be-activity-notify/tasks.md#task-3
	 */
	public function testSendNotificationDispatchesArbitrarySubject(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setSubject')
			->with(
				'custom_event',
				$this->callback(
					callback: function ($params) {
						return $params['key'] === 'value';
					}
				)
			);

		$this->service->sendNotification(
			userId: 'user1',
			subject: 'custom_event',
			parameters: ['key' => 'value'],
			objectType: 'lead',
			objectId: '99'
		);
	}//end testSendNotificationDispatchesArbitrarySubject()

	/**
	 * A note on a lead notifies its assignee, naming the entity type and title,
	 * and points at the lead the note sits on.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#scenario-note-added-notification
	 *
	 * @return void
	 */
	public function testNotifyNoteAddedNotifiesTheAssigneeAboutTheEntity(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setUser')->with('user2')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('lead', '42')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')
			->with(
				'note_added',
				['title' => 'Acme renewal', 'entityType' => 'lead', 'author' => 'admin']
			)
			->willReturnSelf();

		$this->service->notifyNoteAdded(
			entityType: 'lead',
			entityTitle: 'Acme renewal',
			assigneeUserId: 'user2',
			objectId: '42',
			author: 'admin'
		);
	}//end testNotifyNoteAddedNotifiesTheAssigneeAboutTheEntity()

	/**
	 * A stage change notifies the assignee with the new stage name in the parameters.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#scenario-stage-change-notification
	 *
	 * @return void
	 */
	public function testNotifyStageChangeNotifiesTheAssigneeWithTheNewStage(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setUser')->with('user2')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('lead', '42')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')
			->with(
				'lead_stage_changed',
				['title' => 'Acme renewal', 'stage' => 'Negotiation', 'author' => 'admin']
			)
			->willReturnSelf();

		$this->service->notifyStageChange(
			title: 'Acme renewal',
			newStage: 'Negotiation',
			assigneeUserId: 'user2',
			objectId: '42',
			author: 'admin'
		);
	}//end testNotifyStageChangeNotifiesTheAssigneeWithTheNewStage()

	/**
	 * A won deal notifies the assignee with the lead's title and value, linked to the lead.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#scenario-deal-won-notification-to-team
	 *
	 * @return void
	 */
	public function testNotifyDealWonNotifiesTheAssigneeWithTitleAndValue(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify');

		$notification->expects($this->once())->method('setUser')->with('user2')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('lead', '42')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')
			->with(
				'lead_won',
				['title' => 'Acme renewal', 'value' => 'EUR 50.000', 'author' => 'admin']
			)
			->willReturnSelf();

		$this->service->sendNotification(
			userId: 'user2',
			subject: 'lead_won',
			parameters: ['title' => 'Acme renewal', 'value' => 'EUR 50.000', 'author' => 'admin'],
			objectType: 'lead',
			objectId: '42'
		);
	}//end testNotifyDealWonNotifiesTheAssigneeWithTitleAndValue()

	/**
	 * A task planned for someone else notifies them with the task, its deadline and its client.
	 *
	 * @return void
	 */
	public function testNotifyTaskAssignedSendsTheTaskToTheAssignee(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('anna')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('task', 't-9')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')->with(
			'task_assigned',
			['title' => 'Bel terug', 'entityType' => 'task', 'author' => 'admin', 'deadline' => '2026-12-31', 'client' => 'Acme']
		)->willReturnSelf();
		$this->config->method('getUserValue')->willReturn('true');
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify')->with($notification);

		$this->service->notifyTaskAssigned(
			task: ['title' => 'Bel terug', 'deadline' => '2026-12-31', 'client' => 'Acme'],
			assigneeUserId: 'anna',
			objectId: 't-9',
			author: 'admin'
		);
	}//end testNotifyTaskAssignedSendsTheTaskToTheAssignee()

	/**
	 * Planning a task for yourself notifies nobody.
	 *
	 * @return void
	 */
	public function testNotifyTaskAssignedSkipsTheAuthorThemselves(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->notifyTaskAssigned(
			task: ['title' => 'Bel terug', 'deadline' => '', 'client' => ''],
			assigneeUserId: 'admin',
			objectId: 't-9',
			author: 'admin'
		);
	}//end testNotifyTaskAssignedSkipsTheAuthorThemselves()
}//end class
