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
use OCA\Pipelinq\Listener\TaskReopenListener;
use OCA\Pipelinq\Service\CallbackService;
use OCA\Pipelinq\Service\TaskService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A reopened task gets a new deadline and a "heropend" attempt
 * (callback-management, Reopen a completed task).
 */
#[CoversClass(\OCA\Pipelinq\Listener\TaskReopenListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\CallbackService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
class TaskReopenListenerTest extends TestCase {

	/**
	 * The listener, signed in as petra, with a fixed next-business-day deadline.
	 *
	 * @return TaskReopenListener The listener.
	 */
	private function listener(): TaskReopenListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['task_schema' => 's-task'][$key] ?? $default
		);

		$tasks = $this->createMock(TaskService::class);
		$tasks->method('getDefaultDeadline')->willReturn('2026-12-14T17:00:00+00:00');

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('petra');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$callbacks = new CallbackService(
			$this->createMock(IGroupManager::class),
			$session,
			$this->createMock(LoggerInterface::class)
		);

		return new TaskReopenListener($config, $tasks, $callbacks);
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
	 * @param string               $schema The schema id.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function write(array $new, array $old, string $schema = 's-task'): array {
		$event = new ObjectUpdatingEvent($this->entity($schema, $new), $this->entity($schema, $old));
		$this->listener()->handle($event);
		return (array)$event->getModifiedData();
	}//end write()

	/**
	 * A completed task that is reopened gets a new deadline and a "heropend" attempt after the earlier ones.
	 *
	 * @return void
	 */
	public function testAReopenedCompletedTaskGetsADeadlineAndAnAttempt(): void {
		$earlier = ['timestamp' => '2026-12-10T10:00:00+00:00', 'result' => 'niet_bereikbaar', 'notes' => ''];
		$data    = $this->write(
			['status' => 'open', 'deadline' => '2026-12-01T17:00:00+00:00', 'attempts' => [$earlier]],
			['status' => 'completed', 'deadline' => '2026-12-01T17:00:00+00:00', 'attempts' => [$earlier]]
		);

		$this->assertSame('2026-12-14T17:00:00+00:00', $data['deadline']);
		$this->assertCount(2, $data['attempts']);
		$this->assertSame($earlier, $data['attempts'][0]);
		$this->assertSame('heropend', $data['attempts'][1]['result']);
		$this->assertSame('petra', $data['attempts'][1]['agentUserId']);
		$this->assertNotEmpty($data['attempts'][1]['timestamp']);
	}//end testAReopenedCompletedTaskGetsADeadlineAndAnAttempt()

	/**
	 * An expired task that is reopened is treated the same, also without earlier attempts.
	 *
	 * @return void
	 */
	public function testAReopenedExpiredTaskGetsADeadlineAndAnAttempt(): void {
		$data = $this->write(['status' => 'open'], ['status' => 'expired']);

		$this->assertSame('2026-12-14T17:00:00+00:00', $data['deadline']);
		$this->assertCount(1, $data['attempts']);
		$this->assertSame('heropend', $data['attempts'][0]['result']);
	}//end testAReopenedExpiredTaskGetsADeadlineAndAnAttempt()

	/**
	 * Only the move from completed or expired to open is a reopen.
	 *
	 * @return void
	 */
	public function testOtherWritesChangeNothing(): void {
		$this->assertSame([], $this->write(['status' => 'completed'], ['status' => 'in_progress']));
		$this->assertSame([], $this->write(['status' => 'in_progress'], ['status' => 'open']));
		$this->assertSame([], $this->write(['status' => 'open', 'subject' => 'x'], ['status' => 'open']));
		$this->assertSame([], $this->write(['status' => 'expired'], ['status' => 'completed']));
	}//end testOtherWritesChangeNothing()

	/**
	 * Another schema or another event: nothing.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreLeftAlone(): void {
		$this->assertSame([], $this->write(['status' => 'open'], ['status' => 'completed'], 's-lead'));

		$event = new ObjectCreatingEvent($this->entity('s-task', ['status' => 'open']));
		$this->listener()->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());
	}//end testOtherSchemasAndEventsAreLeftAlone()
}//end class
