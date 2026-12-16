<?php

/**
 * Pipelinq TaskReopenListener.
 *
 * A reopened task gets a new deadline and says on its attempt log that it was reopened.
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
 * @spec openspec/specs/callback-management/spec.md#requirement-task-status-lifecycle
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\CallbackService;
use OCA\Pipelinq\Service\TaskService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Task Status Lifecycle (callback-management, "Reopen a completed task"). The
 * task page's Reopen runs the crmTask lifecycle's `reopen` transition
 * (completed or expired -> open), which only moves the status. When a write
 * moves a task from completed or expired back to open, the task gets a new
 * deadline (the next business day at the end of business hours) and an entry
 * "heropend" on its attempt log, in the same write.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-status-lifecycle
 */
class TaskReopenListener implements IEventListener {

	/**
	 * The attempt result that records a reopen.
	 */
	public const REOPENED = 'heropend';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig       The crmTask schema id.
	 * @param TaskService     $taskService     The default deadline.
	 * @param CallbackService $callbackService The attempt entry.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-status-lifecycle
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly TaskService $taskService,
		private readonly CallbackService $callbackService,
	) {
	}//end __construct()

	/**
	 * Give a reopened task a new deadline and a "heropend" attempt.
	 *
	 * @param Event $event The update about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-status-lifecycle
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity     = $event->getNewObject();
		$taskSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');
		if ($taskSchema === '' || (string)$entity->getSchema() !== $taskSchema) {
			return;
		}

		$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$old  = (array)($event->getOldObject()?->getObject() ?? []);
		if (in_array((string)($old['status'] ?? ''), ['completed', 'expired'], true) === false
			|| (string)($data['status'] ?? '') !== 'open'
		) {
			return;
		}

		$attempts = $this->callbackService->addAttempt(
			taskData: ['attempts' => (array)($data['attempts'] ?? [])],
			result: self::REOPENED
		)['attempts'];

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(
			array_merge(
				(array)$event->getModifiedData(),
				[
					'deadline' => $this->taskService->getDefaultDeadline(),
					'attempts' => $attempts,
				]
			)
		);
	}//end handle()
}//end class
