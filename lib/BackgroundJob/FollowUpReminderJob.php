<?php

/**
 * Pipelinq FollowUpReminderJob.
 *
 * Reminds assignees of upcoming follow-ups: meetings linked to their open leads
 * through the calendar leaf, and follow-up tasks whose deadline falls due.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Background job that reminds assignees ahead of a follow-up.
 *
 * Two sources, both read-only:
 * - the calendar leaf's linked events of every open lead with an assignee,
 *   read through OpenRegister's CalendarLinkService (never CalDAV);
 * - open `followUpTask` tasks whose deadline falls inside the window.
 *
 * Each occurrence is reminded once: the marker key carries the event UID or
 * task id together with its start or deadline, so a moved meeting is a new
 * occurrence. Without OpenRegister, the calendar leaf or a configured register
 * the job logs once and does nothing. It writes to no calendar.
 *
 * Time-based dispatch needs a job: the notification dialect of OpenRegister
 * triggers on object lifecycle events, not on proximity to a date.
 *
 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
 */
class FollowUpReminderJob extends TimedJob {
	use \OCA\Pipelinq\Service\Support\FollowUpReminders;
	use CastingPayloadToArray;

	/**
	 * Interval in seconds (15 minutes), as CallbackOverdueJob.
	 *
	 * @var int
	 */
	private const INTERVAL = 900;

	/**
	 * App config key for the look-ahead window in hours.
	 *
	 * @var string
	 */
	public const WINDOW_KEY = 'followup_reminder_window_hours';

	/**
	 * Default look-ahead window in hours.
	 *
	 * @var int
	 */
	public const DEFAULT_WINDOW_HOURS = 24;

	/**
	 * App config key prefix of the reminded-occurrence markers.
	 *
	 * @var string
	 */
	public const NOTIFIED_KEY_PREFIX = 'followup_notified_';

	/**
	 * Notification subject of an upcoming linked meeting.
	 *
	 * @var string
	 */
	public const SUBJECT_EVENT = 'followup_event_upcoming';

	/**
	 * Notification subject of a follow-up task falling due.
	 *
	 * @var string
	 */
	public const SUBJECT_TASK = 'followup_task_due';

	/**
	 * The calendar leaf's read service in OpenRegister.
	 *
	 * @var string
	 */
	private const CALENDAR_LEAF = 'OCA\\OpenRegister\\Service\\CalendarLinkService';

	/**
	 * OpenRegister's object service.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * Task statuses that are still open.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_TASK_STATUSES = ['open', 'in_progress'];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory        $time                The time factory.
	 * @param IAppConfig          $appConfig           The app config.
	 * @param NotificationServiceInterface $notificationService The notification service.
	 * @param ContainerInterface  $container           The container, to reach OpenRegister optionally.
	 * @param IGroupManager       $groupManager        The group manager, for group assignees.
	 * @param LoggerInterface     $logger              The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IAppConfig $appConfig,
		private readonly NotificationServiceInterface $notificationService,
		private readonly ContainerInterface $container,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
	}//end __construct()

	/**
	 * Run one reminder pass.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	#[Override]
	protected function run(mixed $argument): void {
		$register = $this->registerResolver->resolve();
		if ($register === '') {
			$this->logger->info('FollowUpReminderJob: no register configured, skipping');
			return;
		}

		$objectService = $this->optionalService(serviceId: self::OBJECT_SERVICE);
		if ($objectService === null || method_exists($objectService, 'findAll') === false) {
			$this->logger->info('FollowUpReminderJob: OpenRegister is unavailable, skipping');
			return;
		}

		$now = $this->time->getTime();
		$windowEnd = ($now + ($this->windowHours() * 3600));

		$sweep = new FollowUpSweep(objectService: $objectService, register: $register, now: $now, windowEnd: $windowEnd);
		$this->remindLeads(sweep: $sweep);
		$this->remindTasks(sweep: $sweep);
		$this->pruneStaleMarkers(now: $now);
	}//end run()

	/**
	 * The look-ahead window in hours; the default when unset or not positive.
	 *
	 * @return int The window in hours.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	public function windowHours(): int {
		$hours = (int)$this->appConfig->getValueString(AppIdentity::APP_ID, self::WINDOW_KEY, (string)self::DEFAULT_WINDOW_HOURS);
		if ($hours <= 0) {
			return self::DEFAULT_WINDOW_HOURS;
		}

		return $hours;
	}//end windowHours()

	/**
	 * Whether a moment lies inside the window: from now up to and including its end.
	 *
	 * @param mixed $moment    The date-time string.
	 * @param int   $now       The current timestamp.
	 * @param int   $windowEnd The timestamp the window ends at.
	 *
	 * @return bool True when the moment is inside the window.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	public function inWindow(mixed $moment, int $now, int $windowEnd): bool {
		$timestamp = self::timestampOf(moment: $moment);
		return ($timestamp !== null && $timestamp >= $now && $timestamp <= $windowEnd);
	}//end inWindow()

	/**
	 * The Unix timestamp of a moment, or null when it is not a parsable string.
	 *
	 * @param mixed $moment The stored moment.
	 *
	 * @return int|null
	 */
	private static function timestampOf(mixed $moment): ?int {
		if (is_string($moment) === false || $moment === '') {
			return null;
		}

		$timestamp = strtotime($moment);
		if ($timestamp === false) {
			return null;
		}

		return $timestamp;
	}//end timestampOf()

	/**
	 * Whether an occurrence was already reminded.
	 *
	 * @param string $occurrence The occurrence key (kind, id and moment).
	 *
	 * @return bool True when a marker exists.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	public function wasRecentlyNotified(string $occurrence): bool {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $this->markerKey(occurrence: $occurrence), '') !== '';
	}//end wasRecentlyNotified()

	/**
	 * Mark an occurrence as reminded now.
	 *
	 * @param string $occurrence The occurrence key (kind, id and moment).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	public function markNotified(string $occurrence): void {
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			$this->markerKey(occurrence: $occurrence),
			(string)$this->time->getTime()
		);
	}//end markNotified()

	/**
	 * The app config key of an occurrence marker; hashed to stay within the key length.
	 *
	 * @param string $occurrence The occurrence key.
	 *
	 * @return string The app config key.
	 */
	private function markerKey(string $occurrence): string {
		return self::NOTIFIED_KEY_PREFIX . sha1($occurrence);
	}//end markerKey()

	/**
	 * The users to remind of a task: its assignee, else the members of its group.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array<int, string> The user ids.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	public function assignees(array $task): array {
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

		$userIds = [];
		foreach ($group->getUsers() as $user) {
			$userIds[] = $user->getUID();
		}

		return $userIds;
	}//end assignees()

	/**
	 * A service from the container, or null when the providing app is absent.
	 *
	 * @param string $serviceId The service id.
	 *
	 * @return object|null The service.
	 */
	private function optionalService(string $serviceId): ?object {
		try {
			if ($this->container->has($serviceId) === false) {
				return null;
			}

			$service = $this->container->get($serviceId);
		} catch (Throwable) {
			return null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end optionalService()

	/**
	 * Remove markers older than twice the window: their occurrence has passed.
	 *
	 * @param int $now The current timestamp.
	 *
	 * @return void
	 */
	private function pruneStaleMarkers(int $now): void {
		try {
			$cutoff = ($now - (2 * $this->windowHours() * 3600));
			foreach ($this->appConfig->getKeys(AppIdentity::APP_ID) as $key) {
				if (str_starts_with($key, self::NOTIFIED_KEY_PREFIX) === false) {
					continue;
				}

				$marked = (int)$this->appConfig->getValueString(AppIdentity::APP_ID, $key, '0');
				if ($marked > 0 && $marked < $cutoff) {
					$this->appConfig->deleteKey(AppIdentity::APP_ID, $key);
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning('FollowUpReminderJob: failed to prune reminder markers', ['exception' => $e->getMessage()]);
		}
	}//end pruneStaleMarkers()
}//end class
