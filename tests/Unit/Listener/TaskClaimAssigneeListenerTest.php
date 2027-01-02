<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TaskClaimAssigneeListener;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A claimed task becomes the claimer's (callback-management, Claim group task).
 */
#[CoversClass(\OCA\Pipelinq\Listener\TaskClaimAssigneeListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
class TaskClaimAssigneeListenerTest extends TestCase {

	/**
	 * The listener, with a signed-in user or none.
	 *
	 * @param string|null $uid The signed-in user.
	 *
	 * @return TaskClaimAssigneeListener The listener.
	 */
	private function listener(?string $uid = 'petra'): TaskClaimAssigneeListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['task_schema' => 's-task'][$key] ?? $default
		);

		$session = $this->createStub(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new TaskClaimAssigneeListener($config, $session);
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Write a task and return the data the listener added.
	 *
	 * @param array<string, mixed> $new    The task as saved.
	 * @param array<string, mixed> $old    The task as it was.
	 * @param string|null          $uid    The signed-in user.
	 * @param string               $schema The schema id.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function write(array $new, array $old, ?string $uid = 'petra', string $schema = 's-task'): array {
		$event = new ObjectUpdatingEvent($this->entity($schema, $new), $this->entity($schema, $old));
		$this->listener($uid)->handle($event);
		return (array)$event->getModifiedData();
	}//end write()

	/**
	 * A group task that is claimed becomes the claimer's and leaves the group.
	 *
	 * @return void
	 */
	public function testAClaimedGroupTaskBecomesTheClaimers(): void {
		$this->assertSame(
			['assigneeUserId' => 'petra', 'assigneeGroupId' => null],
			$this->write(
				['status' => 'in_progress', 'assigneeGroupId' => 'vergunningen'],
				['status' => 'open', 'assigneeGroupId' => 'vergunningen']
			)
		);
	}//end testAClaimedGroupTaskBecomesTheClaimers()

	/**
	 * A task nobody holds that is claimed becomes the claimer's too.
	 *
	 * @return void
	 */
	public function testAnUnassignedTaskThatIsClaimedBecomesTheClaimers(): void {
		$this->assertSame(
			['assigneeUserId' => 'petra', 'assigneeGroupId' => null],
			$this->write(['status' => 'in_progress'], ['status' => 'open'])
		);
	}//end testAnUnassignedTaskThatIsClaimedBecomesTheClaimers()

	/**
	 * A task that already has an assignee keeps it.
	 *
	 * @return void
	 */
	public function testATaskWithAnAssigneeKeepsIt(): void {
		$this->assertSame(
			[],
			$this->write(
				['status' => 'in_progress', 'assigneeUserId' => 'mark'],
				['status' => 'open', 'assigneeUserId' => 'mark']
			)
		);
	}//end testATaskWithAnAssigneeKeepsIt()

	/**
	 * Only the move from open to in progress is a claim.
	 *
	 * @return void
	 */
	public function testOtherWritesChangeNothing(): void {
		$this->assertSame([], $this->write(['status' => 'completed'], ['status' => 'in_progress']));
		$this->assertSame([], $this->write(['status' => 'open', 'subject' => 'x'], ['status' => 'open']));
		$this->assertSame([], $this->write(['status' => 'in_progress'], ['status' => 'in_progress']));
	}//end testOtherWritesChangeNothing()

	/**
	 * Another schema, no signed-in user, or another event: nothing.
	 *
	 * @return void
	 */
	public function testNothingOutsideASignedInTaskClaim(): void {
		$this->assertSame([], $this->write(['status' => 'in_progress'], ['status' => 'open'], 'petra', 's-lead'));
		$this->assertSame([], $this->write(['status' => 'in_progress'], ['status' => 'open'], null));

		$event = new ObjectCreatingEvent($this->entity('s-task', ['status' => 'open']));
		$this->listener()->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());
	}//end testNothingOutsideASignedInTaskClaim()
}//end class
