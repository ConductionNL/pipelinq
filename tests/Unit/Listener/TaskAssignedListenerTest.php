<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Pipelinq\Listener\TaskAssignedListener;
use OCA\Pipelinq\Service\NotificationService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A task planned for a colleague notifies them with subject, deadline and client.
 */
#[CoversClass(\OCA\Pipelinq\Listener\TaskAssignedListener::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class TaskAssignedListenerTest extends TestCase {

	/**
	 * The notifications sent: [task, assignee, objectId, author].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $sent = [];

	/**
	 * Create an object and return what was sent.
	 *
	 * @param array<string, mixed> $data   The object's data.
	 * @param string               $schema The object's schema.
	 * @param mixed                $client What the object service finds for the client (a \Throwable is thrown).
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function create(array $data, string $schema = 's-task', mixed $client = null): array {
		$this->sent = [];
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['task_schema' => 's-task', 'register' => 'r', 'client_schema' => 's-client'][$key] ?? $default
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$notifications = $this->createMock(NotificationService::class);
		$notifications->method('notifyTaskAssigned')->willReturnCallback(
			function (array $task, string $assigneeUserId, string $objectId, string $author): void {
				$this->sent[] = [$task, $assigneeUserId, $objectId, $author];
			}
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($client instanceof \Throwable) {
			$objects->method('find')->willThrowException($client);
		} else {
			$objects->method('find')->willReturn($client);
		}

		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		(new TaskAssignedListener($config, $session, $notifications, $objects, $this->createMock(LoggerInterface::class)))
			->handle(new ObjectCreatedEvent($entity));
		return $this->sent;
	}//end create()

	/**
	 * A client as OpenRegister finds it.
	 *
	 * @param string $name The client's name.
	 *
	 * @return ObjectEntity
	 */
	private function client(string $name): ObjectEntity {
		$client = new ObjectEntity();
		$client->setUuid('c-1');
		$client->setObject(['name' => $name]);
		return $client;
	}//end client()

	/**
	 * A task with an assignee and a client tells the assignee the subject, deadline and client name.
	 *
	 * @return void
	 */
	public function testATaskForAColleagueNotifiesThemWithDeadlineAndClient(): void {
		$this->assertSame(
			[[['title' => 'Bellen', 'deadline' => '2027-01-15T17:00:00+00:00', 'client' => 'Bakkerij'], 'petra', 't-1', 'admin']],
			$this->create(['subject' => 'Bellen', 'assigneeUserId' => 'petra', 'deadline' => '2027-01-15T17:00:00+00:00', 'clientId' => 'c-1'], client: $this->client('Bakkerij'))
		);
	}//end testATaskForAColleagueNotifiesThemWithDeadlineAndClient()

	/**
	 * A translatable subject reads in English; an unreadable client is left out.
	 *
	 * @return void
	 */
	public function testATranslatableSubjectAndAnUnreadableClient(): void {
		$this->assertSame(
			[[['title' => 'Call back', 'deadline' => '', 'client' => ''], 'petra', 't-1', 'admin']],
			$this->create(['subject' => ['nl' => 'Terugbellen', 'en' => 'Call back'], 'assigneeUserId' => 'petra', 'clientId' => 'c-1'], client: new \RuntimeException('gone'))
		);
	}//end testATranslatableSubjectAndAnUnreadableClient()

	/**
	 * No assignee, or another schema: nobody is told.
	 *
	 * @return void
	 */
	public function testNoAssigneeOrAnotherSchemaNotifiesNobody(): void {
		$this->assertSame([], $this->create(['subject' => 'Bellen', 'assigneeGroupId' => 'vergunningen']));
		$this->assertSame([], $this->create(['subject' => 'Bellen', 'assigneeUserId' => 'petra'], schema: 's-lead'));
	}//end testNoAssigneeOrAnotherSchemaNotifiesNobody()
}//end class
