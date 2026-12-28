<?php

/**
 * Pipelinq TaskNameBackfillService.
 *
 * Names every existing task after its subject, once, without telling anyone.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TaskNameBackfillServiceInterface;
use OCA\Pipelinq\Service\Support\SilentSystemBackfill;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\IsoDateTimes;
use OCA\Pipelinq\Util\JsonSerializableToArray;
use OCA\Pipelinq\Util\RegisterOptions;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves each task whose name is empty or its uuid, so OpenRegister names it.
 *
 * Since pipelinq#2376, `crmTask.configuration.objectNameField` is `subject`.
 * OpenRegister computes the name on save, so a task written before that keeps
 * its uuid as its name. Re-saving the task's own data is enough: the save
 * hydrates the name from the subject and changes nothing else.
 *
 * Ruben decided (10 October 2026) that this must not tell the assignee
 * anything. Every save therefore runs inside OpenRegister's system scope,
 * where it withholds the object update event, and the scope is checked before
 * each write: no proven silence, no write. See ObjectEventSilence.
 *
 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
 */
class TaskNameBackfillService implements TaskNameBackfillServiceInterface {

	use FirstAdminUser;
	use IsoDateTimes;
	use JsonSerializableToArray;
	use SilentSystemBackfill;

	/**
	 * Upper bound on the tasks read in one run.
	 *
	 * @var int
	 */
	private const SCAN_LIMIT = 10000;

	/**
	 * The crmTask date-time properties. OpenRegister's read side can hand these
	 * back as `Y-m-d H:i:s`, which fails its own `format: date-time` on the way
	 * back in, so the save would be refused.
	 *
	 * @var array<int, string>
	 */
	private const DATE_TIME_FIELDS = ['deadline', 'completedAt'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     Register and task schema ids.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param ObjectEventSilence     $silence       Whether a write now reaches no listener.
	 * @param IGroupManager          $groupManager  Resolves an admin for the folder check.
	 * @param LoggerInterface        $logger        The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectEventSilence $silence,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Name every task that has no name yet, silently.
	 *
	 * `status` is `done` when the run completed, or the reason it wrote nothing
	 * (or stopped): `not-configured`, `no-silent-path`, `scope-inactive`,
	 * `read-failed`.
	 *
	 * @return array{status: string, named: int, skipped: int, failed: int} The outcome.
	 *
	 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
	 */
	#[\Override]
	public function backfill(): array {
		$counts = ['status' => 'done', 'named' => 0, 'skipped' => 0, 'failed' => 0];

		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');
		if ($register === '' || $schema === '') {
			$counts['status'] = 'not-configured';
			return $counts;
		}

		// Without the event gate every assignee would get "Task changed".
		return $this->runSilentlyAsSystem(
			counts: $counts,
			work: fn (): array => $this->backfillInScope(where: ['register' => $register, 'schema' => $schema], counts: $counts)
		);
	}//end backfill()

	/**
	 * Name the tasks, inside the system scope.
	 *
	 * Flags passed to OpenRegister, and why each one is safe here: this runs
	 * only from a repair step during `occ upgrade`; no route reaches it.
	 * - `_rbac: false` (read and write): read every task, not only the few an
	 *   anonymous CLI caller may see, and write it back without a per-user check.
	 * - `_multitenancy: false` (read and write): across every organisation.
	 * - `silent: true`: no audit trail row and no inverse-relation pass. It does
	 *   NOT withhold the event; the system scope does.
	 * - `currentUser`: the folder check needs a user to authorise.
	 *
	 * Every task that needs it is named and each outcome counted.
	 *
	 * @param array{register: string, schema: string}                      $where  The register id and crmTask schema id.
	 * @param array{status: string, named: int, skipped: int, failed: int} $counts The counts so far.
	 *
	 * @return array{status: string, named: int, skipped: int, failed: int} The outcome.
	 */
	private function backfillInScope(array $where, array $counts): array {
		$rows = $this->scopedTaskRows(where: $where);
		if (is_string($rows) === true) {
			$counts['status'] = $rows;
			return $counts;
		}

		$target = $where + ['actingAdmin' => $this->actingAdmin()];
		foreach ($rows as $row) {
			$outcome = $this->nameTask(row: $row, target: $target);
			if ($outcome === 'scope-inactive') {
				$counts['status'] = 'scope-inactive';
				break;
			}

			if (in_array($outcome, ['named', 'skipped', 'failed'], true) === true) {
				$counts[$outcome] = ($counts[$outcome] + 1);
			}
		}

		return $counts;
	}//end backfillInScope()

	/**
	 * Read every task inside the system scope, or the status that stopped the read.
	 *
	 * @param array{register: string, schema: string} $where The register id and crmTask schema id.
	 *
	 * @return iterable<mixed>|string The task rows, or 'scope-inactive' / 'read-failed'.
	 */
	private function scopedTaskRows(array $where): iterable|string {
		if ($this->silence->isActive() === false) {
			return 'scope-inactive';
		}

		try {
			return $this->objectService->findAll(
				config: [
					'filters' => ['register' => $where['register'], 'schema' => $where['schema']],
					'limit' => self::SCAN_LIMIT,
				],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: could not read tasks for the task name backfill', ['exception' => $e->getMessage()]);
			return 'read-failed';
		}
	}//end scopedTaskRows()

	/**
	 * Name one task when it needs it.
	 *
	 * @param mixed                                                         $row    The task row.
	 * @param array{register: string, schema: string, actingAdmin: IUser|null} $target The register, crmTask schema and the admin to authorise.
	 *
	 * @return string 'named', 'skipped', 'failed' or 'scope-inactive'.
	 */
	private function nameTask(mixed $row, array $target): string {
		$task = ($this->toArray(row: $row) ?? []);
		$uuid = (string)($task['@self']['id'] ?? $task['id'] ?? '');
		if ($uuid === '' || $this->needsName(task: $task, uuid: $uuid) === false) {
			return 'skipped';
		}

		// Checked at every write, not once: a scope that ended part-way
		// would let the rest of the saves reach the assignees.
		if ($this->silence->isActive() === false) {
			return 'scope-inactive';
		}

		return $this->saveNamedTask(task: $task, target: $target);
	}//end nameTask()

	/**
	 * Save one task so OpenRegister names it after its subject.
	 *
	 * @param array<string, mixed>                                          $task   The task, `@self` included.
	 * @param array{register: string, schema: string, actingAdmin: IUser|null} $target The register, crmTask schema and the admin to authorise.
	 *
	 * @return string 'named' or 'failed'.
	 */
	private function saveNamedTask(array $task, array $target): string {
		$uuid = (string)($task['@self']['id'] ?? $task['id'] ?? '');
		$payload = $task;
		unset($payload['@self']);
		$payload = self::isoDateTimes(payload: $payload, fields: self::DATE_TIME_FIELDS);

		try {
			$this->objectService->saveObject(
				object: $payload,
				options: (new RegisterOptions(register: $target['register']))->silentUpdate(
					schema: $target['schema'],
					uuid: $uuid,
					actor: $target['actingAdmin']
				),
				_rbac: false,
				_multitenancy: false
			);
			return 'named';
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: could not name a task after its subject', ['uuid' => $uuid, 'exception' => $e->getMessage()]);
			return 'failed';
		}
	}//end saveNamedTask()

	/**
	 * Whether a task still needs its name, and has a subject to take it from.
	 *
	 * A task saved before objectNameField existed carries its uuid as its name.
	 * Anything else that is not empty is a name somebody chose, and stays.
	 *
	 * @param array<string, mixed> $task The task.
	 * @param string               $uuid Its uuid.
	 *
	 * @return bool True when the task should be saved.
	 */
	private function needsName(array $task, string $uuid): bool {
		$subject = ($task['subject'] ?? null);
		if (is_string($subject) === false || trim($subject) === '') {
			return false;
		}

		$name = ($task['@self']['name'] ?? null);
		if ($name === null) {
			return true;
		}

		if (is_string($name) === false) {
			return false;
		}

		return trim($name) === '' || $name === $uuid;
	}//end needsName()

}//end class
