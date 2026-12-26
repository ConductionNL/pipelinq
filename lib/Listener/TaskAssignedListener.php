<?php

/**
 * Pipelinq TaskAssignedListener.
 *
 * A task planned for a colleague tells that colleague, with its deadline and client.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Notifies the colleague a new task is assigned to (callback-management,
 * Notification on task assignment): the task's subject, its deadline and,
 * when it is about a client, the client's name. The generic object-event
 * notifications read `assignee`/`title`, which a task does not have
 * (it keeps `assigneeUserId`/`subject`), so a task never told anyone.
 * A reassignment is told by the reassign endpoint itself (task_reassigned).
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The register resolver is one more collaborator
 *  on a class that already sits at the limit; it replaces a direct app-config read.
 */
class TaskAssignedListener implements IEventListener {
	use SerialisedToArray;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     The app config (task and client schema).
	 * @param IUserSession           $userSession   Who planned the task.
	 * @param NotificationService    $notifications Sends the notification.
	 * @param ObjectServiceInterface $objectService Reads the task's client.
	 * @param LoggerInterface        $logger        The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
		private readonly NotificationService $notifications,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Notify the assignee of a newly created task.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
	 */
	#[Override]
	public function handle(Event $event): void {
		$task = $this->assignedTask(event: $event);
		if ($task === null) {
			return;
		}

		$this->notifications->notifyTaskAssigned(
			task: $this->summaryOf(data: $task['data']),
			assigneeUserId: $task['assignee'],
			objectId: $task['id'],
			author: (string)($this->userSession->getUser()?->getUID() ?? '')
		);
	}//end handle()

	/**
	 * The task a created event carries, when it is assigned to someone; else
	 * null (another event or schema, the task schema not set up, no assignee).
	 *
	 * @param Event $event The event.
	 *
	 * @return array{data: array<string, mixed>, assignee: string, id: string}|null
	 */
	private function assignedTask(Event $event): ?array {
		$entity = $this->taskOf(event: $event);
		if ($entity === null) {
			return null;
		}

		$data     = (array)$entity->getObject();
		$assignee = ($data['assigneeUserId'] ?? '');
		if (is_string($assignee) === false || $assignee === '') {
			return null;
		}

		return ['data' => $data, 'assignee' => $assignee, 'id' => (string)($entity->getUuid() ?? $entity->getId())];
	}//end assignedTask()

	/**
	 * The created task's entity, or null for another event or schema.
	 *
	 * @param Event $event The event.
	 *
	 * @return object|null
	 */
	private function taskOf(Event $event): object|null {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return null;
		}

		$entity     = $event->getObject();
		$taskSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');
		if ($taskSchema === '' || (string)$entity->getSchema() !== $taskSchema) {
			return null;
		}

		return $entity;
	}//end taskOf()

	/**
	 * What the notification says about the task: its title, deadline and client.
	 *
	 * @param array<string, mixed> $data The task's data.
	 *
	 * @return array{title: string, deadline: string, client: string}
	 */
	private function summaryOf(array $data): array {
		$deadline = '';
		if (is_string($data['deadline'] ?? null) === true) {
			$deadline = $data['deadline'];
		}

		return [
			'title'    => $this->text(value: $data['subject'] ?? ''),
			'deadline' => $deadline,
			'client'   => $this->clientName(clientId: $data['clientId'] ?? ''),
		];
	}//end summaryOf()

	/**
	 * A text field as one string: a translatable field arrives as a map per
	 * language, of which the English (else Dutch, else the first) is used.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_array($value) === true) {
			foreach (['en', 'nl'] as $language) {
				if (is_scalar($value[$language] ?? null) === true) {
					return (string)$value[$language];
				}
			}

			$value = array_values(array_filter($value, 'is_scalar'))[0] ?? '';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end text()

	/**
	 * The client's name, '' when the task has none or it cannot be read.
	 *
	 * @param mixed $clientId The task's clientId.
	 *
	 * @return string
	 */
	private function clientName(mixed $clientId): string {
		if (is_string($clientId) === false || $clientId === '') {
			return '';
		}

		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		try {
			$client = $this->objectService->find(id: $clientId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->debug('Pipelinq: client not read for a task assignment', ['exception' => $e->getMessage()]);
			return '';
		}

		if ($client === null) {
			return '';
		}

		return (string)($this->toArray(value: $client)['name'] ?? '');
	}//end clientName()
}//end class
