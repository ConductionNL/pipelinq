<?php

/**
 * Pipelinq ScheduledTaskService.
 *
 * Service for schedule-aware task CRUD and processing logic.
 * Uses the existing OpenRegister `task` schema and exposes
 * REST-friendly operations consumed by SchedulesController and
 * ScheduledTaskJob.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\ScheduledTaskServiceInterface;
use OCA\Pipelinq\Service\ScheduledTask\ScheduledTaskDeadlines;
use OCA\Pipelinq\Service\ScheduledTask\ScheduledTaskRights;
use OCA\Pipelinq\Service\ScheduledTask\ScheduledTaskStore;
use OCP\AppFramework\OCS\OCSForbiddenException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Service for the Schedules API.
 *
 * Provides CRUD and lifecycle processing for scheduled tasks backed by the
 * `task` schema in OpenRegister. Responsible for time-window queries,
 * deadline-driven status transitions, and per-object mutation authorisation.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Residual after the hot
 *  methods (getScheduledTasks / createScheduledTask / processScheduledTasks)
 *  were decomposed into small single-responsibility helpers; the class WMC is
 *  now the sum of many readable methods rather than a few complex ones.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the collaborators a
 *  task-lifecycle service legitimately needs (config, session, groups,
 *  notifications, OR container, logger, plus DateTime/exception value types).
 *
 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
 */
class ScheduledTaskService implements ScheduledTaskServiceInterface {

	/**
	 * Task fields that any authenticated user may modify.
	 *
	 * All other incoming keys are silently stripped before the merge to
	 * prevent mass-assignment of admin-only or system fields.
	 * Admin-only fields (status, assigneeUserId, assigneeGroupId, attempts,
	 * createdAt, completedAt) are handled separately in the controller.
	 *
	 * @var array<string>
	 */
	public const MUTABLE_FIELDS = [
		'type',
		'subject',
		'description',
		'priority',
		'deadline',
		'clientId',
		'requestId',
		'contactMomentSummary',
		'callbackPhoneNumber',
		'preferredTimeSlot',
		'resultText',
	];

	/**
	 * Maximum window in minutes for pending-task queries (24 hours).
	 *
	 * @var int
	 */
	private const MAX_WINDOW_MINUTES = 1440;

	/**
	 * Threshold in minutes for marking overdue open tasks as `verlopen`.
	 *
	 * @var int
	 */
	private const EXPIRY_THRESHOLD_MINUTES = 240;

	/**
	 * Constructor.
	 *
	 * @param ScheduledTaskStore $store Where tasks are stored, and the read language.
	 * @param ScheduledTaskDeadlines $deadlines The expiry cut and the deadline notifications.
	 * @param ScheduledTaskRights $rights Who creates a task, and who may change one.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ScheduledTaskStore $store,
		private readonly ScheduledTaskDeadlines $deadlines,
		private readonly ScheduledTaskRights $rights,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * List scheduled tasks with optional filters and pagination.
	 *
	 * Supported filters: `status`, `assigneeUserId`, `assigneeGroupId`,
	 * `from` (deadline ≥), `to` (deadline ≤). Pagination via `_page` and `_limit`.
	 *
	 * @param array<string, mixed> $params Filter and pagination parameters.
	 *
	 * @return array{items: array<int, mixed>, total: int, page: int, pages: int} List envelope.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function getScheduledTasks(array $params): array {
		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			return $this->listEnvelope(found: ['items' => [], 'total' => 0], window: ['page' => 1, 'limit' => 20]);
		}

		$window  = [
			'page' => max(1, (int)($params['_page'] ?? 1)),
			'limit' => min(100, max(1, (int)($params['_limit'] ?? 20))),
		];
		$filters = $this->buildTaskFilters(scope: ['register' => $registerId, 'schema' => $schemaId], params: $params);

		return $this->listEnvelope(found: $this->readPage(filters: $filters, window: $window), window: $window);
	}//end getScheduledTasks()

	/**
	 * Read one page of scheduled tasks and the size of the whole result set.
	 *
	 * @param array<string, mixed> $filters The OpenRegister filters.
	 * @param array<string, int>   $window  The `page` and `limit`.
	 *
	 * @return array{items: array<int, mixed>, total: int} The page and the total.
	 */
	private function readPage(array $filters, array $window): array {
		$found = ['items' => [], 'total' => 0];

		try {
			// Fetch the total count without pagination so the envelope
			// reflects the true result-set size, not just the page size.
			$found['total'] = count($this->store->objects()->findAll(['filters' => $filters]));

			// Fetch the paginated page.
			$found['items'] = $this->store->objects()->findAll($this->pageQuery(filters: $filters, window: $window));
		} catch (Throwable $e) {
			$this->logger->error(
				'ScheduledTaskService: findAll failed',
				['exception' => $e]
			);
		}//end try

		return $found;
	}//end readPage()

	/**
	 * The findAll query for one page, ordered by deadline.
	 *
	 * @param array<string, mixed> $filters The OpenRegister filters.
	 * @param array<string, int>   $window  The `page` and `limit`.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function pageQuery(array $filters, array $window): array {
		return [
			'filters' => $filters,
			'limit' => $window['limit'],
			'offset' => (($window['page'] - 1) * $window['limit']),
			'order' => ['deadline' => 'ASC'],
		];
	}//end pageQuery()

	/**
	 * The list envelope: the page, the total and how many pages there are.
	 *
	 * @param array{items: array<int, mixed>, total: int} $found  The page and the total.
	 * @param array<string, int>                          $window The `page` and `limit`.
	 *
	 * @return array{items: array<int, mixed>, total: int, page: int, pages: int} The envelope.
	 */
	private function listEnvelope(array $found, array $window): array {
		$pages = 0;
		if ($found['total'] > 0) {
			$pages = (int)ceil($found['total'] / $window['limit']);
		}

		return [
			'items' => $found['items'],
			'total' => $found['total'],
			'page' => $window['page'],
			'pages' => $pages,
		];
	}//end listEnvelope()

	/**
	 * Build the OpenRegister filter array for a scheduled-task list query.
	 *
	 * Applies the register/schema scope plus the optional status, assignee and
	 * deadline-window filters from the request params.
	 *
	 * @param array<string,string> $scope  The configured register and task schema IDs.
	 * @param array<string,mixed>  $params The request filter params.
	 *
	 * @return array<string,mixed> The assembled filter array.
	 */
	private function buildTaskFilters(array $scope, array $params): array {
		$filters = $scope;

		foreach (['status', 'assigneeUserId', 'assigneeGroupId'] as $key) {
			if (isset($params[$key]) === true && $params[$key] !== '') {
				$filters[$key] = $params[$key];
			}
		}

		return $this->applyDeadlineWindow(filters: $filters, params: $params);
	}//end buildTaskFilters()

	/**
	 * Apply the optional deadline from/to window onto an existing filter array.
	 *
	 * @param array<string,mixed> $filters The filters built so far.
	 * @param array<string,mixed> $params The request params (from, to).
	 *
	 * @return array<string,mixed> The filters with any deadline window applied.
	 */
	private function applyDeadlineWindow(array $filters, array $params): array {
		if (isset($params['from']) === true && $params['from'] !== '') {
			$filters['deadline'] = ['>=' => $params['from']];
		}

		if (isset($params['to']) === true && $params['to'] !== '') {
			if (isset($filters['deadline']) === false || is_array($filters['deadline']) === false) {
				$filters['deadline'] = [];
			}

			$filters['deadline']['<='] = $params['to'];
		}

		return $filters;
	}//end applyDeadlineWindow()

	/**
	 * Fetch a single scheduled task by ID.
	 *
	 * @param string $id The task UUID.
	 *
	 * @return array<string, mixed> The task object.
	 *
	 * @throws RuntimeException If the task is not found.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function getScheduledTask(string $id): array {
		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			throw new RuntimeException('Task not found');
		}

		try {
			$object = $this->store->objects()->find(
				$id,
				new ObjectFindOptions(register: $registerId, schema: $schemaId)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'ScheduledTaskService: find failed',
				['exception' => $e, 'id' => $id]
			);
			throw new RuntimeException('Task not found');
		}

		if ($object === null) {
			throw new RuntimeException('Task not found');
		}

		return $this->normalizeToArray(object: $object);
	}//end getScheduledTask()

	/**
	 * Create a new scheduled task.
	 *
	 * Required fields: `type`, `subject`, `deadline`. The `createdBy` field is
	 * always derived from the authenticated session and may not be overridden
	 * by the request body.
	 *
	 * @param array<string, mixed> $data The task data.
	 *
	 * @return array<string, mixed> The saved task object.
	 *
	 * @throws InvalidArgumentException On validation failure.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function createScheduledTask(array $data): array {
		$this->validateTaskInput(data: $data);

		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			throw new RuntimeException('Register or task schema not configured');
		}

		$data['createdBy'] = $this->rights->createdBy();

		if (isset($data['status']) === false || $data['status'] === '') {
			$data['status'] = 'open';
		}

		$saved = $this->store->objects()->saveObject(
			$data,
			new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schemaId))
		);

		return $this->normalizeToArray(object: $saved);
	}//end createScheduledTask()

	/**
	 * Validate the required fields and deadline format for a new task.
	 *
	 * @param array<string,mixed> $data The incoming task data.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When type/subject/deadline are missing or invalid.
	 */
	private function validateTaskInput(array $data): void {
		if ($this->hasRequiredFields(data: $data) === false) {
			throw new InvalidArgumentException('Invalid input');
		}

		// Require ISO-8601 format (YYYY-MM-DD or YYYY-MM-DDThh:mm[:ss][Z])
		// to prevent relative expressions like "yesterday" or "+2 weeks" from
		// passing silently and producing server-timezone-dependent deadlines.
		if ($this->isValidIso8601Deadline(deadline: (string)$data['deadline']) === false) {
			throw new InvalidArgumentException('Deadline must be a valid ISO-8601 date (e.g. 2025-12-31 or 2025-12-31T14:00:00Z)');
		}
	}//end validateTaskInput()

	/**
	 * Whether the task data has a valid type and a non-blank subject and deadline.
	 *
	 * @param array<string,mixed> $data The incoming task data.
	 *
	 * @return bool
	 */
	private function hasRequiredFields(array $data): bool {
		return isset($data['type']) === true
			&& in_array($data['type'], self::VALID_TYPES, true) === true
			&& $this->hasText(data: $data, key: 'subject') === true
			&& $this->hasText(data: $data, key: 'deadline') === true;
	}//end hasRequiredFields()

	/**
	 * Whether a key is set and holds more than whitespace.
	 *
	 * @param array<string,mixed> $data The incoming task data.
	 * @param string              $key  The key to read.
	 *
	 * @return bool
	 */
	private function hasText(array $data, string $key): bool {
		return isset($data[$key]) === true && trim((string)$data[$key]) !== '';
	}//end hasText()

	/**
	 * Update an existing scheduled task.
	 *
	 * Merges `$data` into the existing task. The `createdBy` field is always
	 * stripped from incoming data and preserved from the existing record.
	 *
	 * @param string $id The task UUID.
	 * @param array<string, mixed> $data Partial update data.
	 *
	 * @return array<string, mixed> The updated task object.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function updateScheduledTask(string $id, array $data): array {
		$existing = $this->getScheduledTask(id: $id);

		// Strip any fields not explicitly on the allowlist (MUTABLE_FIELDS +
		// admin-only fields already filtered by the controller).  This prevents
		// mass-assignment of system/immutable fields like createdBy, uuid, etc.
		$allowedKeys = array_merge(self::MUTABLE_FIELDS, ['status', 'assigneeUserId', 'assigneeGroupId', 'createdAt', 'completedAt', 'attempts']);
		$data = array_intersect_key($data, array_flip($allowedKeys));

		$merged = array_merge($existing, $data);
		$merged['id'] = $id;

		[$registerId, $schemaId] = $this->store->location();

		// Fail closed on an unconfigured register/schema. Today this is
		// defence in depth rather than a live hole: getScheduledTask() above
		// already throws on '' before we get here. It is stated locally because
		// the write MUST NOT run on an empty id — an empty id is not the same
		// as "no id" to ObjectService, which skips setRegister()/setSchema()
		// for an empty value and so writes the task into whatever
		// register/schema context an earlier call in the same request left
		// behind. The guard must not depend on a read further up staying put.
		if ($registerId === '' || $schemaId === '') {
			throw new RuntimeException('Task register or schema is not configured.');
		}

		$saved = $this->store->objects()->saveObject(
			$merged,
			new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $registerId, schema: $schemaId),
				uuid: $id
			)
		);

		return $this->normalizeToArray(object: $saved);
	}//end updateScheduledTask()

	/**
	 * Delete a scheduled task: only a task the configured register and schema
	 * hold, by the uuid that read found.
	 *
	 * @param string $id The task UUID.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the task is not found or cannot be deleted.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function deleteScheduledTask(string $id): void {
		$task = $this->getScheduledTask(id: $id);
		$uuid = (string)($task['id'] ?? '');
		if ($uuid === '') {
			throw new RuntimeException('Task not found');
		}

		[$registerId, $schemaId] = $this->store->location();
		if ($this->store->objects()->deleteObject(
			new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $registerId, schema: $schemaId))
		) === false) {
			throw new RuntimeException('Task could not be deleted');
		}
	}//end deleteScheduledTask()

	/**
	 * Find open tasks whose deadline is in the past (overdue).
	 *
	 * Returns tasks with `status = open` and `deadline < now`, ordered by
	 * deadline ascending. These are candidates for the `verlopen` transition.
	 *
	 * @return array<int, array<string, mixed>> The overdue tasks.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function getOverdueTasks(): array {
		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			return [];
		}

		try {
			$items = $this->store->objects()->findAll(
				$this->overdueQuery(registerId: $registerId, schemaId: $schemaId)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'ScheduledTaskService: getOverdueTasks failed',
				['exception' => $e]
			);
			return [];
		}//end try

		$normalised = [];
		foreach ($items as $item) {
			$normalised[] = $this->normalizeToArray(object: $item);
		}

		return $normalised;
	}//end getOverdueTasks()

	/**
	 * The store query for open tasks whose deadline has passed, oldest first.
	 *
	 * @param string $registerId The tasks register.
	 * @param string $schemaId   The tasks schema.
	 *
	 * @return array<string, mixed> The findAll query.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	private function overdueQuery(string $registerId, string $schemaId): array {
		$now = new DateTimeImmutable('now');

		return [
			'filters' => [
				'register' => $registerId,
				'schema' => $schemaId,
				'status' => ['open', 'in_progress'],
				'deadline' => [
					'<' => $now->format(DateTimeInterface::ATOM),
				],
			],
			'limit' => 100,
			'order' => ['deadline' => 'ASC'],
		];
	}//end overdueQuery()

	/**
	 * Find open tasks with a deadline inside the next `$windowMinutes`.
	 *
	 * The window is capped at 1440 minutes (24 hours).
	 *
	 * @param int $windowMinutes The look-ahead window in minutes.
	 *
	 * @return array<int, array<string, mixed>> The matching tasks.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function getPendingTasks(int $windowMinutes = 60): array {
		$windowMinutes = $this->clampWindow(windowMinutes: $windowMinutes);

		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			return [];
		}

		$now = new DateTimeImmutable('now');
		$cutoff = $now->modify(sprintf('+%d minutes', $windowMinutes));

		$items = $this->pendingItems(query: $this->pendingQuery(scope: ['register' => $registerId, 'schema' => $schemaId], window: [$now, $cutoff]));

		return $this->normaliseAll(items: $items);
	}//end getPendingTasks()

	/**
	 * Clamp a look-ahead window to 1 .. MAX_WINDOW_MINUTES.
	 *
	 * @param int $windowMinutes The requested window in minutes.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	private function clampWindow(int $windowMinutes): int {
		if ($windowMinutes > self::MAX_WINDOW_MINUTES) {
			$windowMinutes = self::MAX_WINDOW_MINUTES;
		}

		if ($windowMinutes < 1) {
			$windowMinutes = 1;
		}

		return $windowMinutes;
	}//end clampWindow()

	/**
	 * The query for open tasks whose deadline falls between now and the cutoff.
	 *
	 * @param array<string, string>                              $scope  The register and task schema ids.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window The window start and end.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	private function pendingQuery(array $scope, array $window): array {
		return [
			'filters' => $scope + [
				'status' => 'open',
				'deadline' => [
					'>=' => $window[0]->format(DateTimeInterface::ATOM),
					'<=' => $window[1]->format(DateTimeInterface::ATOM),
				],
			],
			'limit' => 100,
			'order' => ['deadline' => 'ASC'],
		];
	}//end pendingQuery()

	/**
	 * Run the pending-task query, logging a failure.
	 *
	 * @param array<string, mixed> $query The findAll query.
	 *
	 * @return array<mixed> The tasks found; an empty list when the query fails.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	private function pendingItems(array $query): array {
		try {
			return $this->store->objects()->findAll($query);
		} catch (Throwable $e) {
			$this->logger->error(
				'ScheduledTaskService: getPendingTasks failed',
				['exception' => $e]
			);
			return [];
		}//end try
	}//end pendingItems()

	/**
	 * Normalise every found task to an array.
	 *
	 * @param iterable<mixed> $items The tasks found.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	private function normaliseAll(iterable $items): array {
		$normalised = [];
		foreach ($items as $item) {
			$normalised[] = $this->normalizeToArray(object: $item);
		}

		return $normalised;
	}//end normaliseAll()

	/**
	 * Process all due scheduled tasks.
	 *
	 * Tasks with `deadline` ≤ now and `status = open` are transitioned:
	 * - `deadline` > 4 hours ago: notify assignee, set status `in_behandeling`, log attempt.
	 * - `deadline` ≤ 4 hours ago: set status `verlopen`, log expiry attempt.
	 *
	 * Tasks already `in_behandeling`, `afgerond`, or `verlopen` are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function processScheduledTasks(): void {
		// Due-soon tasks (deadline within the next 4 hours) → notify + in_behandeling.
		$dueSoon = $this->getPendingTasks(windowMinutes: self::EXPIRY_THRESHOLD_MINUTES);
		// Overdue tasks (deadline already passed) → mark verlopen.
		$overdue = $this->getOverdueTasks();
		$candidates = array_merge($overdue, $dueSoon);

		$now = new DateTimeImmutable('now');
		$expiryCut = $now->modify(modifier: sprintf('-%d minutes', $this->deadlines->expiryCutMinutes()));

		[$registerId, $schemaId] = $this->store->location();
		if ($registerId === '' || $schemaId === '') {
			return;
		}

		$tick = ['now' => $now, 'expiryCut' => $expiryCut, 'registerId' => $registerId, 'schemaId' => $schemaId];
		foreach ($candidates as $task) {
			$this->processSingleTask(task: $task, tick: $tick);
		}
	}//end processScheduledTasks()

	/**
	 * Apply the deadline-driven transition to a single candidate task.
	 *
	 * Open tasks past their deadline are marked `verlopen` (when overdue beyond
	 * the expiry cut) or `in_behandeling` with an assignee notification (when
	 * within the cut). Non-open or not-yet-due tasks are skipped.
	 *
	 * @param array<string,mixed> $task The candidate task.
	 * @param array<string,mixed> $tick The run: now, expiryCut, registerId and schemaId.
	 *
	 * @return void
	 */
	private function processSingleTask(array $task, array $tick): void {
		$status = ($task['status'] ?? '');
		if ($status !== 'open' && $status !== 'in_progress') {
			return;
		}

		$deadline = $this->deadlineOf(task: $task);
		if ($deadline === null || $deadline > $tick['now']) {
			// No deadline, or not due yet.
			return;
		}

		if ($status === 'in_progress' && $deadline >= $tick['expiryCut']) {
			// Already notified; it expires once it passes the cut.
			return;
		}

		$task = $this->applyDeadlineTransition(task: $task, due: ['deadline' => $deadline] + $tick);

		$this->persistProcessedTask(task: $task, tick: $tick);
	}//end processSingleTask()

	/**
	 * A task's deadline, or null when it has none or it does not parse.
	 *
	 * @param array<string,mixed> $task The candidate task.
	 *
	 * @return DateTimeImmutable|null The deadline.
	 */
	private function deadlineOf(array $task): ?DateTimeImmutable {
		$deadlineRaw = ($task['deadline'] ?? '');
		if ($deadlineRaw === '') {
			return null;
		}

		try {
			return new DateTimeImmutable((string)$deadlineRaw);
		} catch (Throwable $e) {
			return null;
		}
	}//end deadlineOf()

	/**
	 * Compute the new status + appended attempt for a due task.
	 *
	 * Overdue-beyond-cut tasks become `verlopen` (expired attempt); tasks still
	 * within the cut become `in_behandeling` (notified attempt) and trigger an
	 * assignee notification.
	 *
	 * @param array<string,mixed> $task The due task.
	 * @param array<string,mixed> $due The deadline, the attempt time (now) and the expiryCut.
	 *
	 * @return array<string,mixed> The task with updated status + attempts.
	 */
	private function applyDeadlineTransition(array $task, array $due): array {
		$expired = ($due['deadline'] < $due['expiryCut']);
		$attempts = $this->attemptsOf(task: $task);

		$task['status'] = 'in_progress';
		$result = 'notified';
		if ($expired === true) {
			$task['status'] = 'expired';
			$result = 'expired';
		}

		$this->notifyDeadline(task: $task, expired: $expired);
		$attempts[] = ['timestamp' => $due['now']->format(DateTimeInterface::ATOM), 'result' => $result];
		$task['attempts'] = $attempts;

		return $task;
	}//end applyDeadlineTransition()

	/**
	 * Tell about a passed deadline: the expiry when the task expired, else a reminder to the assignee.
	 *
	 * @param array<string, mixed> $task    The task with its new status.
	 * @param bool                 $expired Whether the task expired.
	 *
	 * @return void
	 */
	private function notifyDeadline(array $task, bool $expired): void {
		if ($expired === true) {
			$this->deadlines->notifyExpired(task: $task);
			return;
		}

		$this->deadlines->notifyAssignee(task: $task);
	}//end notifyDeadline()

	/**
	 * The task's logged attempts; none when the field is not a list.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array<mixed>
	 */
	private function attemptsOf(array $task): array {
		$attempts = ($task['attempts'] ?? []);
		if (is_array($attempts) === false) {
			return [];
		}

		return $attempts;
	}//end attemptsOf()

	/**
	 * Persist a processed task, logging and swallowing save failures.
	 *
	 * @param array<string,mixed> $task The task to save.
	 * @param array{registerId: string, schemaId: string} $tick The run's register and task schema.
	 *
	 * @return void
	 */
	private function persistProcessedTask(array $task, array $tick): void {
		try {
			$this->store->objects()->saveObject(
				$task,
				new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $tick['registerId'], schema: $tick['schemaId']),
					uuid: (string)($task['id'] ?? '')
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'ScheduledTaskService: task update failed',
				['exception' => $e, 'id' => $task['id'] ?? null]
			);
		}
	}//end persistProcessedTask()

	/**
	 * Authorise a mutation on a task.
	 *
	 * Allowed if the user is the assignee, a member of the assigned group, or
	 * an administrator. Otherwise throws an OCSForbiddenException.
	 *
	 * @param array<string, mixed> $task The task object.
	 * @param string $userId The acting user ID.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the user is not authorised.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function authorizeTaskMutation(array $task, string $userId): void {
		$this->rights->authorizeTaskMutation(task: $task, userId: $userId);
	}//end authorizeTaskMutation()

	/**
	 * Validate that a deadline string is an ISO-8601 date or datetime.
	 *
	 * Accepts YYYY-MM-DD and YYYY-MM-DDThh:mm (with optional seconds and Z/offset).
	 * Rejects relative expressions ("yesterday", "+2 weeks") that strtotime accepts,
	 * preventing server-timezone-dependent deadline values.
	 *
	 * @param string $deadline The raw deadline string.
	 *
	 * @return bool True when the format is a strict ISO-8601 date(-time).
	 */
	private function isValidIso8601Deadline(string $deadline): bool {
		// YYYY-MM-DD (date only).
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1) {
			return true;
		}

		// YYYY-MM-DDThh:mm, YYYY-MM-DDThh:mm:ss, with optional Z or offset.
		if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})?$/', $deadline) === 1) {
			return true;
		}

		return false;
	}//end isValidIso8601Deadline()

	/**
	 * Forward the Accept-Language header to OpenRegister's LanguageService.
	 *
	 * Parses the highest-priority BCP-47 tag from the raw header value and
	 * sets it on OR's request-scoped LanguageService so that ObjectService
	 * calls return translated field values when the preferred language is
	 * available (ADR-025, task 9.3).
	 *
	 * No-ops silently when OR's LanguageService is unavailable (pre-ship).
	 *
	 * @param string $acceptLanguage The raw Accept-Language header value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-manifest-i18n-tenant/tasks.md#task-9.3
	 */
	public function applyAcceptLanguage(string $acceptLanguage): void {
		$this->store->applyAcceptLanguage(acceptLanguage: $acceptLanguage);
	}//end applyAcceptLanguage()

	/**
	 * Normalise an ObjectEntity-or-array to a plain array.
	 *
	 * @param mixed $object The raw result from ObjectService.
	 *
	 * @return array<string, mixed> The serialised array form.
	 */
	private function normalizeToArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true) {
			if (method_exists($object, 'jsonSerialize') === true) {
				$serialised = $object->jsonSerialize();
				if (is_array($serialised) === true) {
					return $serialised;
				}
			}

			if (method_exists($object, 'toArray') === true) {
				$array = $object->toArray();
				if (is_array($array) === true) {
					return $array;
				}
			}
		}

		return [];
	}//end normalizeToArray()
}//end class
