<?php

/**
 * Pipelinq OverdueCallbackFinder.
 *
 * Finds the callback tasks that are past their deadline and the users to remind.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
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

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Util\RowIdOf;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;

/**
 * Reads the callback tasks from OpenRegister and keeps the overdue ones.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
 */
class OverdueCallbackFinder {
	use NullablePayloadToArray;
	use RowIdOf;

	/**
	 * Statuses in which a callback is still waiting to be handled.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_STATUSES = ['open', 'in_progress'];

	/**
	 * Per-pass cap on tasks read, so a backlog cannot monopolise the cron worker.
	 *
	 * @var int
	 */
	private const MAX_TASKS_PER_PASS = 200;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (OpenRegister's ObjectService).
	 * @param IGroupManager $groupManager Lists the members of an assignee group.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The overdue callbacks, each with its `id` and the `recipients` to remind.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The task schema id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	public function overdue(string $register, string $schema): array {
		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$rows = $objectService->findAll(
			config: [
				'register' => $register,
				'schema' => $schema,
				'filters' => ['type' => 'callbackRequest'],
				'limit' => self::MAX_TASKS_PER_PASS,
			]
		);

		if (is_array($rows) === false) {
			return [];
		}

		$found = [];
		foreach ($rows as $row) {
			$task = $this->withRecipients(row: $row);
			if ($task !== null) {
				$found[] = $task;
			}
		}

		return $found;
	}//end overdue()

	/**
	 * The task as an array with its id and recipients, or null when it is not an overdue callback to remind.
	 *
	 * @param mixed $row A task row from OpenRegister.
	 *
	 * @return array<string, mixed>|null
	 */
	private function withRecipients(mixed $row): ?array {
		$task = $this->toArray(object: $row);
		if ($task === null || $this->isOverdue(task: $task) === false) {
			return null;
		}

		$task['id'] = $this->idOf(object: $task);
		$task['recipients'] = $this->recipientsOf(task: $task);
		if ($task['id'] === '' || $task['recipients'] === []) {
			return null;
		}

		return $task;
	}//end withRecipients()

	/**
	 * Whether a task is still waiting and its deadline has passed.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return bool
	 */
	private function isOverdue(array $task): bool {
		$deadline = ($task['deadline'] ?? null);
		if (in_array(($task['status'] ?? 'open'), self::OPEN_STATUSES, true) === false || is_string($deadline) === false) {
			return false;
		}

		$moment = strtotime($deadline);
		return $moment !== false && $moment < time();
	}//end isOverdue()

	/**
	 * The users to remind: the assignee, else the members of the assignee group.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array<int, string>
	 */
	private function recipientsOf(array $task): array {
		$userId = (string)($task['assigneeUserId'] ?? '');
		if ($userId !== '') {
			return [$userId];
		}

		$group = $this->groupManager->get((string)($task['assigneeGroupId'] ?? ''));
		if ($group === null) {
			return [];
		}

		return array_values(array_map(static fn ($user): string => $user->getUID(), $group->getUsers()));
	}//end recipientsOf()
}//end class
