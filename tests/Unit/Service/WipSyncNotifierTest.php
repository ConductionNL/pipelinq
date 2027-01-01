<?php

/**
 * Unit tests for WipSyncNotifier and ApSyncNotifier.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ApSyncNotifier;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\WipSyncNotifier;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Every admin is told when a Shillinq dispatch permanently failed.
 */
#[CoversClass(\OCA\Pipelinq\Service\WipSyncNotifier::class)]
#[CoversClass(\OCA\Pipelinq\Service\ApSyncNotifier::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\AdminNotice::class)]
#[UsesClass(\OCA\Pipelinq\Service\NoticedObject::class)]
class WipSyncNotifierTest extends TestCase {

	/**
	 * A group manager whose admin group holds the given users.
	 *
	 * @param array<int, string> $uids The admin uids.
	 *
	 * @return IGroupManager
	 */
	private function adminGroups(array $uids): IGroupManager {
		$users = [];
		foreach ($uids as $uid) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createStub(IGroup::class);
		$group->method('getUsers')->willReturn($users);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('get')->with('admin')->willReturn($group);

		return $groups;
	}//end adminGroups()

	/**
	 * A notification service recording what it sent.
	 *
	 * @param array<int, array<int, mixed>> $sent Receives each send.
	 *
	 * @return NotificationService
	 */
	private function notifications(array &$sent): NotificationService {
		$notifications = $this->createMock(NotificationService::class);
		$notifications->method('sendNotification')->willReturnCallback(
			static function (string $userId, string $subject, array $parameters, string $objectType, string $objectId) use (&$sent): void {
				$sent[] = [$userId, $subject, $parameters, $objectType, $objectId];
			}
		);

		return $notifications;
	}//end notifications()

	/**
	 * A failed WIP dispatch notifies each admin about the time entry.
	 *
	 * @return void
	 */
	public function testWipFailureNotifiesEachAdmin(): void {
		$sent = [];
		$notifier = new WipSyncNotifier(notificationService: $this->notifications($sent), groupManager: $this->adminGroups(['alice', 'bob']));

		$notifier->notifyFailure(title: 'Consult', uuid: 'te-1');

		$this->assertSame(
			[
				['alice', 'wip_sync_failed', ['title' => 'Consult'], 'billingTimeEntry', 'te-1'],
				['bob', 'wip_sync_failed', ['title' => 'Consult'], 'billingTimeEntry', 'te-1'],
			],
			$sent
		);
	}//end testWipFailureNotifiesEachAdmin()

	/**
	 * A failed AP voucher dispatch notifies each admin about the expense.
	 *
	 * @return void
	 */
	public function testApFailureNotifiesEachAdmin(): void {
		$sent = [];
		$notifier = new ApSyncNotifier(notificationService: $this->notifications($sent), groupManager: $this->adminGroups(['alice']));

		$notifier->notifyFailure(expenseTitle: 'Taxi', uuid: 'ex-1');

		$this->assertSame([['alice', 'ap_sync_failed', ['expenseTitle' => 'Taxi', 'id' => 'ex-1'], 'expense', 'ex-1']], $sent);
	}//end testApFailureNotifiesEachAdmin()
}//end class
