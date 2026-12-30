<?php

/**
 * Unit tests for BillingHandoffNotifier.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BillingHandoffNotifier;
use OCA\Pipelinq\Service\NotificationService;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A permanently failed billing hand-off notifies every admin about the client.
 */
#[CoversClass(\OCA\Pipelinq\Service\BillingHandoffNotifier::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\AdminNotice::class)]
#[UsesClass(\OCA\Pipelinq\Service\NoticedObject::class)]
class BillingHandoffNotifierTest extends TestCase {

	/**
	 * Each admin gets the failure notice with the client name, the batch and the client reference.
	 *
	 * @return void
	 */
	public function testNotifyFailureNotifiesEveryAdmin(): void {
		$users = [];
		foreach (['admin', 'beheer'] as $uid) {
			$user = $this->createStub(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createStub(originalClassName: IGroup::class);
		$group->method('getUsers')->willReturn($users);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->once())->method('get')->with('admin')->willReturn($group);

		$sent          = [];
		$notifications = $this->createMock(originalClassName: NotificationService::class);
		$notifications->expects($this->exactly(count: 2))->method('sendNotification')->willReturnCallback(
			static function (...$args) use (&$sent): void {
				$sent[] = $args;
			}
		);

		(new BillingHandoffNotifier(notificationService: $notifications, groupManager: $groups))
			->notifyFailure(clientName: 'Bakkerij A', clientId: 'client-1', batchId: 'batch-9');

		$params = ['title' => 'Bakkerij A', 'batchId' => 'batch-9'];
		$this->assertSame(
			expected: [
				['admin', 'billing_handoff_failed', $params, 'client', 'client-1'],
				['beheer', 'billing_handoff_failed', $params, 'client', 'client-1'],
			],
			actual: array_map(static fn (array $args): array => array_values($args), $sent)
		);
	}//end testNotifyFailureNotifiesEveryAdmin()
}//end class
