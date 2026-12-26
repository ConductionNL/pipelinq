<?php

/**
 * Pipelinq CallbackOverdueJob.
 *
 * Background job for detecting overdue callback requests and sending reminder notifications.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Background job that detects overdue callback requests and sends reminder notifications.
 *
 * Runs every 15 minutes (900 seconds). Skips tasks already notified within 24 hours.
 *
 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-3.1
 */
class CallbackOverdueJob extends TimedJob {
	/**
	 * Interval in seconds (15 minutes).
	 *
	 * @var int
	 */
	private const INTERVAL = 900;

	/**
	 * Notification cooldown in seconds (24 hours).
	 *
	 * @var int
	 */
	public const NOTIFICATION_COOLDOWN = 86400;

	/**
	 * App config key prefix for tracking notification timestamps.
	 *
	 * @var string
	 */
	public const NOTIFIED_KEY_PREFIX = 'callback_notified_';

	/**
	 * The notification subject of an overdue callback reminder.
	 *
	 * @var string
	 */
	public const SUBJECT = 'callback_overdue';

	/**
	 * The most overdue callbacks one run reads, oldest deadline first.
	 *
	 * @var int
	 */
	private const BATCH_LIMIT = 100;

	/**
	 * The task statuses that still wait for the callback.
	 *
	 * @var string[]
	 */
	private const OPEN_STATUSES = ['open', 'in_progress'];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The time factory.
	 * @param IAppConfig $appConfig The app config.
	 * @param NotificationServiceInterface $notificationService The notification service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, to read the tasks.
	 * @param IGroupManager $groupManager The groups, for a callback assigned to a department.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		ITimeFactory $time,
		private IAppConfig $appConfig,
		private NotificationServiceInterface $notificationService,
		private LoggerInterface $logger,
		private ObjectServiceInterface $objectService,
		private IGroupManager $groupManager,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
	}//end __construct()

	/**
	 * Run the overdue callback check.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 * @spec   openspec/changes/archive/2026-05-31-reverse-2026-05-26-be-background-jobs/tasks.md#task-1
	 * @spec   openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	protected function run(mixed $argument): void {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');

		if ($register === '' || $schema === '') {
			$this->logger->debug('CallbackOverdueJob: no register or task schema configured, skipping');
			return;
		}

		$this->logger->info('CallbackOverdueJob: starting overdue callback check');

		$reminded = 0;
		foreach ($this->overdueCallbacks(register: $register, schema: $schema) as $task) {
			$reminded += $this->remind(task: $task);
		}

		$this->logger->info('CallbackOverdueJob: completed overdue check cycle', ['reminded' => $reminded]);
	}//end run()

	/**
	 * The open callback requests whose deadline has passed, oldest deadline first.
	 *
	 * The query asks OpenRegister for exactly these; each row is checked again
	 * here, so a store that ignores a filter cannot widen who gets a reminder.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The task schema id.
	 *
	 * @return array<int, array<string, mixed>> The overdue callbacks.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function overdueCallbacks(string $register, string $schema): array {
		$now = new DateTimeImmutable('now');
		try {
			$items = $this->objectService->findAll(
				config: [
					'filters' => [
						'register' => $register,
						'schema' => $schema,
						'type' => 'callbackRequest',
						'status' => self::OPEN_STATUSES,
						'deadline' => ['<' => $now->format(DateTimeInterface::ATOM)],
					],
					'limit' => self::BATCH_LIMIT,
					'order' => ['deadline' => 'ASC'],
				]
			);
		} catch (\Throwable $e) {
			$this->logger->warning('CallbackOverdueJob: reading overdue callbacks failed', ['exception' => $e->getMessage()]);
			return [];
		}

		$overdue = [];
		foreach ($items as $item) {
			$task = $this->toArray(object: $item);
			if ($this->isOverdueCallback(task: $task, now: $now) === true) {
				$overdue[] = $task;
			}
		}

		return $overdue;
	}//end overdueCallbacks()

	/**
	 * Whether a task is an open callback request past its deadline.
	 *
	 * @param array<string, mixed> $task The task.
	 * @param DateTimeImmutable    $now  The moment of this run.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function isOverdueCallback(array $task, DateTimeImmutable $now): bool {
		return $this->isOpenCallback(task: $task) === true && $this->deadlinePassed(task: $task, now: $now) === true;
	}//end isOverdueCallback()

	/**
	 * Whether a task is a callback request with an id and an open status.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function isOpenCallback(array $task): bool {
		if (($task['type'] ?? '') !== 'callbackRequest' || $this->taskId(task: $task) === '') {
			return false;
		}

		return in_array($task['status'] ?? '', self::OPEN_STATUSES, true);
	}//end isOpenCallback()

	/**
	 * Whether a task's deadline is set and lies before this run.
	 *
	 * @param array<string, mixed> $task The task.
	 * @param DateTimeImmutable    $now  The moment of this run.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function deadlinePassed(array $task, DateTimeImmutable $now): bool {
		$raw = (string)($task['deadline'] ?? '');
		if ($raw === '') {
			return false;
		}

		try {
			return new DateTimeImmutable($raw) < $now;
		} catch (\Exception $e) {
			return false;
		}
	}//end isOverdueCallback()

	/**
	 * Remind the assignee (or the assigned department's members) of one overdue
	 * callback, once per cooldown window.
	 *
	 * @param array<string, mixed> $task The overdue callback.
	 *
	 * @return int 1 when a reminder went out, else 0.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function remind(array $task): int {
		$taskId = $this->taskId(task: $task);
		if ($this->wasRecentlyNotified(taskId: $taskId) === true) {
			return 0;
		}

		$recipients = $this->recipients(task: $task);
		if ($recipients === []) {
			$this->logger->debug('CallbackOverdueJob: overdue callback has no assignee', ['task' => $taskId]);
			return 0;
		}

		$this->notify(recipients: $recipients, task: $task, taskId: $taskId);
		$this->markNotified(taskId: $taskId);
		return 1;
	}//end remind()

	/**
	 * Send the overdue reminder for one callback to each recipient.
	 *
	 * @param string[]             $recipients The user ids.
	 * @param array<string, mixed> $task       The overdue callback.
	 * @param string               $taskId     The callback's id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function notify(array $recipients, array $task, string $taskId): void {
		$parameters = [
			'title' => (string)($task['subject'] ?? $task['title'] ?? ''),
			'deadline' => (string)($task['deadline'] ?? ''),
		];
		foreach ($recipients as $userId) {
			$this->notificationService->sendNotification(
				userId: $userId,
				subject: self::SUBJECT,
				parameters: $parameters,
				objectType: 'task',
				objectId: $taskId
			);
		}
	}//end notify()

	/**
	 * Who is reminded: the assigned user, else every member of the assigned group.
	 *
	 * @param array<string, mixed> $task The callback.
	 *
	 * @return string[] The user ids.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function recipients(array $task): array {
		$userId = trim((string)($task['assigneeUserId'] ?? ''));
		if ($userId !== '') {
			return [$userId];
		}

		return $this->groupMembers(groupId: trim((string)($task['assigneeGroupId'] ?? '')));
	}//end recipients()

	/**
	 * The user ids of a group's members, or none for an empty or unknown group.
	 *
	 * @param string $groupId The group id.
	 *
	 * @return string[] The user ids.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 */
	private function groupMembers(string $groupId): array {
		$group = null;
		if ($groupId !== '') {
			$group = $this->groupManager->get($groupId);
		}

		if ($group === null) {
			return [];
		}

		$members = [];
		foreach ($group->getUsers() as $user) {
			$members[] = $user->getUID();
		}

		return $members;
	}//end groupMembers()

	/**
	 * A task's id: its top-level id, else its @self id.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return string The id, or empty.
	 */
	private function taskId(array $task): string {
		return (string)($task['id'] ?? $task['@self']['id'] ?? '');
	}//end taskId()

	/**
	 * An OpenRegister result as an array.
	 *
	 * @param mixed $object The result row.
	 *
	 * @return array<string, mixed> The row, or empty when it cannot be read.
	 */
	private function toArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$serialised = $object->jsonSerialize();
			if (is_array($serialised) === true) {
				return $serialised;
			}
		}

		return [];
	}//end toArray()

	/**
	 * Check whether a task was already notified within the cooldown period.
	 *
	 * @param string $taskId The task object ID.
	 *
	 * @return bool True if the task was recently notified.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-3.1
	 */
	public function wasRecentlyNotified(string $taskId): bool {
		$key = self::NOTIFIED_KEY_PREFIX . $taskId;
		$lastNotified = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');

		if ($lastNotified === '') {
			return false;
		}

		$lastTime = (int)$lastNotified;
		$now = time();

		return ($now - $lastTime) < self::NOTIFICATION_COOLDOWN;
	}//end wasRecentlyNotified()

	/**
	 * Mark a task as notified at the current time.
	 *
	 * Also prunes stale notification entries older than twice the cooldown
	 * window so the oc_appconfig table does not grow without bound.
	 *
	 * @param string $taskId The task object ID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-3.1
	 */
	public function markNotified(string $taskId): void {
		$key = self::NOTIFIED_KEY_PREFIX . $taskId;
		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)time());
		$this->pruneStaleNotifications();
	}//end markNotified()

	/**
	 * Remove notification entries that are older than twice the cooldown window.
	 *
	 * This prevents unlimited growth of oc_appconfig rows created by markNotified().
	 *
	 * @return void
	 */
	private function pruneStaleNotifications(): void {
		try {
			$keys = $this->appConfig->getKeys(AppIdentity::APP_ID);
			$cutoff = time() - (self::NOTIFICATION_COOLDOWN * 2);
			$prefix = self::NOTIFIED_KEY_PREFIX;
			$prefixLen = strlen($prefix);

			foreach ($keys as $key) {
				if (substr($key, 0, $prefixLen) !== $prefix) {
					continue;
				}

				$timestamp = (int)$this->appConfig->getValueString(AppIdentity::APP_ID, $key, '0');
				if ($timestamp > 0 && $timestamp < $cutoff) {
					$this->appConfig->deleteKey(AppIdentity::APP_ID, $key);
				}
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				'CallbackOverdueJob: failed to prune stale notifications',
				['exception' => $e]
			);
		}//end try
	}//end pruneStaleNotifications()
}//end class
