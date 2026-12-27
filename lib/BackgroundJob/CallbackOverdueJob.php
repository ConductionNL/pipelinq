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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Util\RowIdOf;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Background job that detects overdue callback requests and sends reminder notifications.
 *
 * Runs every 15 minutes (900 seconds). Skips tasks already notified within 24 hours.
 *
 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-3.1
 */
class CallbackOverdueJob extends TimedJob {
	use NullablePayloadToArray;
	use RowIdOf;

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
	 * Task type of a callback request.
	 *
	 * @var string
	 */
	private const CALLBACK_TYPE = 'callbackRequest';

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
	 * @param ITimeFactory $time The time factory.
	 * @param IAppConfig $appConfig The app config.
	 * @param NotificationServiceInterface $notificationService The notification service.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param ContainerInterface $container DI container (OpenRegister's ObjectService).
	 * @param IGroupManager $groupManager Lists the members of an assignee group.
	 */
	public function __construct(
		ITimeFactory $time,
		private IAppConfig $appConfig,
		private NotificationServiceInterface $notificationService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly ContainerInterface $container,
		private readonly IGroupManager $groupManager,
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
	 */
	protected function run(mixed $argument): void {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');

		if ($register === '' || $schema === '') {
			$this->logger->debug('CallbackOverdueJob: no register or task schema configured, skipping');
			return;
		}

		$this->logger->info('CallbackOverdueJob: starting overdue callback check');

		$notified = 0;
		foreach ($this->loadTasks(register: $register, schema: $schema) as $row) {
			$notified += $this->remindAbout(row: $row);
		}

		$this->logger->info('CallbackOverdueJob: completed overdue check cycle', ['notified' => $notified]);
	}//end run()

	/**
	 * Read the callback tasks from OpenRegister; empty when it is unavailable or the query fails.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The task schema id.
	 *
	 * @return array<int, mixed>
	 */
	private function loadTasks(string $register, string $schema): array {
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$rows = $objectService->findAll(
				config: [
					'register' => $register,
					'schema' => $schema,
					'filters' => ['type' => self::CALLBACK_TYPE],
					'limit' => self::MAX_TASKS_PER_PASS,
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning('CallbackOverdueJob: task query failed', ['exception' => $e]);
			return [];
		}

		if (is_array($rows) === false) {
			return [];
		}

		return $rows;
	}//end loadTasks()

	/**
	 * Remind the assignee of one task when it is overdue and not reminded within the cooldown.
	 *
	 * @param mixed $row A task row from OpenRegister.
	 *
	 * @return int 1 when a reminder went out, 0 otherwise.
	 */
	private function remindAbout(mixed $row): int {
		$task = $this->toArray(object: $row);
		if ($task === null || $this->isOverdue(task: $task) === false) {
			return 0;
		}

		$taskId = $this->idOf(object: $task);
		if ($taskId === '' || $this->wasRecentlyNotified(taskId: $taskId) === true) {
			return 0;
		}

		$recipients = $this->recipientsOf(task: $task);
		if ($recipients === []) {
			return 0;
		}

		foreach ($recipients as $userId) {
			$this->notificationService->sendNotification(
				userId: $userId,
				subject: 'task_expired',
				parameters: [
					'title' => (string)($task['subject'] ?? ''),
					'deadline' => (string)($task['deadline'] ?? ''),
				],
				objectType: 'task',
				objectId: $taskId
			);
		}

		$this->markNotified(taskId: $taskId);
		return 1;
	}//end remindAbout()

	/**
	 * Whether a task is still waiting and its deadline has passed.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return bool
	 */
	private function isOverdue(array $task): bool {
		if (in_array(($task['status'] ?? 'open'), self::OPEN_STATUSES, true) === false) {
			return false;
		}

		$deadline = $task['deadline'] ?? null;
		if (is_string($deadline) === false || $deadline === '') {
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

		$groupId = (string)($task['assigneeGroupId'] ?? '');
		if ($groupId === '') {
			return [];
		}

		$group = $this->groupManager->get($groupId);
		if ($group === null) {
			return [];
		}

		return array_values(array_map(static fn ($user): string => $user->getUID(), $group->getUsers()));
	}//end recipientsOf()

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
