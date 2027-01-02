<?php

/**
 * Coverage tests for ObjectEventDispatcher assignee changes.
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
use OCA\Pipelinq\Service\ObjectNotice;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventTarget;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An assignee change publishes the activity and notifies the new assignee.
 */
#[CoversClass(\OCA\Pipelinq\Service\ObjectEventDispatcher::class)]
#[UsesClass(\OCA\Pipelinq\Service\ObjectEventTarget::class)]
class ObjectEventDispatcherCoverageTest extends TestCase {

	/**
	 * Run an assignee change with the given session user.
	 *
	 * @param IUser|null $user   The session user.
	 * @param string     $author The expected notification author.
	 *
	 * @return void
	 */
	private function runAssigneeChange(?IUser $user, string $author): void {
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$activity = $this->createMock(type: ActivityService::class);
		$activity->expects($this->once())->method('publishAssigned')->with(new ObjectEventTarget(title: 'Big deal', objectId: 'obj-1', assignee: 'fatma', entityType: 'lead'));
		$notify = $this->createMock(type: NotificationService::class);
		$notify->expects($this->once())->method('notifyAssignment')->with(new ObjectNotice(title: 'Big deal', recipientId: 'fatma', objectId: 'obj-1', author: $author), 'lead');

		(new ObjectEventDispatcher($notify, $activity, $session))->dispatchAssigneeChange('lead', 'Big deal', 'obj-1', 'fatma');
	}//end runAssigneeChange()

	/**
	 * The signed-in user is the notification's author.
	 *
	 * @return void
	 */
	public function testAssigneeChangeNamesTheSignedInAuthor(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');

		$this->runAssigneeChange($user, 'admin');
	}//end testAssigneeChangeNamesTheSignedInAuthor()

	/**
	 * Without a session user the author is empty.
	 *
	 * @return void
	 */
	public function testAssigneeChangeWithoutSessionHasNoAuthor(): void {
		$this->runAssigneeChange(null, '');
	}//end testAssigneeChangeWithoutSessionHasNoAuthor()
}//end class
