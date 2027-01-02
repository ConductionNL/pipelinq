<?php

/**
 * Pipelinq TaskClaimAssigneeListener.
 *
 * A task that is picked up becomes the task of whoever picked it up.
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
 * @spec openspec/specs/callback-management/spec.md#requirement-task-claim-mechanism
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Override;

/**
 * Task Claim Mechanism (callback-management, "Claim group task"). The task
 * page's Claim and the Finish card claim an open task through the crmTask
 * lifecycle's `claim` transition (open -> in_progress), whose description says
 * the caller becomes the assignee; the transition itself only moves the
 * status. When a write moves a task from open to in progress and nobody is
 * assigned yet, the signed-in user becomes the assignee and the group is
 * cleared, in the same write, so the task leaves the team inbox for the
 * claimer's own. A task that already has an assignee keeps it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-claim-mechanism
 */
class TaskClaimAssigneeListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig   The crmTask schema id.
	 * @param IUserSession $userSession Who claims.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-claim-mechanism
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Make the claimer the assignee of a task that is picked up.
	 *
	 * @param Event $event The update about to be written.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectSave::from is the pure reader of the object a save carries.
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-claim-mechanism
	 */
	#[Override]
	public function handle(Event $event): void {
		$save = ObjectSave::from(
			event: $event,
			schemaId: $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '')
		);
		if ($save === null) {
			return;
		}

		if ((string)($save->old()['status'] ?? '') !== 'open' || (string)($save->object['status'] ?? '') !== 'in_progress') {
			return;
		}

		$user = $this->userSession->getUser();
		if (empty($save->object['assigneeUserId']) === false || $user === null) {
			return;
		}

		$save->merge(fields: ['assigneeUserId' => $user->getUID(), 'assigneeGroupId' => null]);
	}//end handle()
}//end class
