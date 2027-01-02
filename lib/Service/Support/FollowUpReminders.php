<?php

/**
 * Pipelinq FollowUpReminders.
 *
 * The reminder passes of the follow-up job: leads, events and tasks.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\BackgroundJob\FollowUpSweep;
use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * The reminder passes of the follow-up job: leads, events and tasks.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait FollowUpReminders {

	/**
	 * Remind lead assignees of linked meetings starting inside the window.
	 *
	 * @param FollowUpSweep $sweep The object service, register and window.
	 *
	 * @return void
	 */
	private function remindLeads(FollowUpSweep $sweep): void {
		$leaf = $this->optionalService(serviceId: self::CALENDAR_LEAF);
		if ($leaf === null || method_exists($leaf, 'getLinkedEvents') === false) {
			$this->logger->info('FollowUpReminderJob: calendar leaf unavailable, skipping meeting reminders');
			return;
		}

		foreach ($this->rows(sweep: $sweep, schemaKey: 'lead_schema') as $lead) {
			$remindable = $this->remindableLead(lead: $lead);
			if ($remindable !== null) {
				$this->remindLeadEvents(leaf: $leaf, lead: $remindable, sweep: $sweep);
			}
		}
	}//end remindLeads()

	/**
	 * An open lead with an id and an assignee, as the reminder reads it.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 *
	 * @return array<string, string>|null The lead's id, title and assignee, or null when it gets no reminder.
	 */
	private function remindableLead(array $lead): ?array {
		$assignee = (string)($lead['assignee'] ?? '');
		$leadId = $this->objectId(row: $lead);
		if ($assignee === '' || $leadId === '' || (string)($lead['status'] ?? 'open') !== 'open') {
			return null;
		}

		return ['id' => $leadId, 'title' => (string)($lead['title'] ?? ''), 'assignee' => $assignee];
	}//end remindableLead()

	/**
	 * Remind one open lead's assignee of each linked event starting inside the window.
	 *
	 * @param object                $leaf  The calendar leaf service.
	 * @param array<string, string> $lead  The lead: id, title and assignee.
	 * @param FollowUpSweep         $sweep The object service, register and window.
	 *
	 * @return void
	 */
	private function remindLeadEvents(object $leaf, array $lead, FollowUpSweep $sweep): void {
		foreach ($this->linkedEvents(leaf: $leaf, leadId: $lead['id']) as $event) {
			if ($this->inWindow(moment: ($event['dtstart'] ?? null), now: $sweep->now, windowEnd: $sweep->windowEnd) === true) {
				$this->remindEvent(event: $event, lead: $lead);
			}
		}
	}//end remindLeadEvents()

	/**
	 * Remind one lead's assignee of one linked event inside the window, once per occurrence.
	 *
	 * @param array<string, mixed>  $event The leaf's event row, starting inside the window.
	 * @param array<string, string> $lead  The lead: id, title and assignee.
	 *
	 * @return void
	 */
	private function remindEvent(array $event, array $lead): void {
		$uid = (string)($event['uid'] ?? '');
		$start = ($event['dtstart'] ?? null);
		if ($uid === '') {
			return;
		}

		$occurrence = 'event|' . $lead['id'] . '|' . $uid . '|' . (string)$start;
		if ($this->wasRecentlyNotified(occurrence: $occurrence) === true) {
			return;
		}

		$this->notificationService->sendNotification(
			userId: $lead['assignee'],
			subject: self::SUBJECT_EVENT,
			parameters: [
				'title' => (string)($event['summary'] ?? ''),
				'lead' => $lead['title'],
				'start' => (string)$start,
			],
			objectType: 'lead',
			objectId: $lead['id']
		);
		$this->markNotified(occurrence: $occurrence);
	}//end remindEvent()

	/**
	 * Remind assignees of open follow-up tasks whose deadline falls inside the window.
	 *
	 * @param FollowUpSweep $sweep The object service, register and window.
	 *
	 * @return void
	 */
	private function remindTasks(FollowUpSweep $sweep): void {
		foreach ($this->rows(sweep: $sweep, schemaKey: 'task_schema') as $task) {
			$this->remindTask(task: $task, sweep: $sweep);
		}
	}//end remindTasks()

	/**
	 * Remind a task's assignees when it is an open follow-up due inside the window and not yet reminded.
	 *
	 * @param array<string, mixed> $task  The task.
	 * @param FollowUpSweep        $sweep The pass, for its window.
	 *
	 * @return void
	 */
	private function remindTask(array $task, FollowUpSweep $sweep): void {
		$taskId = $this->objectId(row: $task);
		$occurrence = $this->dueTaskOccurrence(task: $task, sweep: $sweep);
		if ($occurrence === null) {
			return;
		}

		$deadline = ($task['deadline'] ?? null);
		[$objectType, $objectId] = $this->taskLink(task: $task, taskId: $taskId);
		foreach ($this->assignees(task: $task) as $userId) {
			$this->notificationService->sendNotification(
				userId: $userId,
				subject: self::SUBJECT_TASK,
				parameters: ['title' => (string)($task['subject'] ?? ''), 'deadline' => (string)$deadline],
				objectType: $objectType,
				objectId: $objectId
			);
		}

		$this->markNotified(occurrence: $occurrence);
	}//end remindTask()

	/**
	 * The reminder occurrence key of a task due for a reminder, or null.
	 *
	 * @param array<string, mixed> $task  The task.
	 * @param FollowUpSweep        $sweep The pass, for its window.
	 *
	 * @return string|null
	 */
	private function dueTaskOccurrence(array $task, FollowUpSweep $sweep): string|null {
		$taskId = $this->objectId(row: $task);
		$deadline = ($task['deadline'] ?? null);
		if ($taskId === '' || $this->isOpenFollowUp(task: $task) === false
			|| $this->inWindow(moment: $deadline, now: $sweep->now, windowEnd: $sweep->windowEnd) === false
		) {
			return null;
		}

		$occurrence = 'task|' . $taskId . '|' . (string)$deadline;
		if ($this->wasRecentlyNotified(occurrence: $occurrence) === true) {
			return null;
		}

		return $occurrence;
	}//end dueTaskOccurrence()

	/**
	 * Whether a task is an open follow-up task.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return bool True for an open or in-progress followUpTask.
	 */
	private function isOpenFollowUp(array $task): bool {
		return ($task['type'] ?? '') === 'followUpTask'
			&& in_array((string)($task['status'] ?? 'open'), self::OPEN_TASK_STATUSES, true) === true;
	}//end isOpenFollowUp()

	/**
	 * Where a task reminder links to: the lead it follows up, else the task itself.
	 *
	 * @param array<string, mixed> $task   The task.
	 * @param string               $taskId The task id.
	 *
	 * @return array{0: string, 1: string} The object type and id.
	 */
	private function taskLink(array $task, string $taskId): array {
		$leadId = (string)($task['leadId'] ?? '');
		if ($leadId !== '') {
			return ['lead', $leadId];
		}

		return ['task', $taskId];
	}//end taskLink()

	/**
	 * The rows of a configured schema as arrays; none when unconfigured or unreadable.
	 *
	 * @param FollowUpSweep $sweep     The object service and register.
	 * @param string        $schemaKey The app config key of the schema.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(FollowUpSweep $sweep, string $schemaKey): array {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($schema === '') {
			return [];
		}

		try {
			$found = $sweep->objectService->findAll(config: ['filters' => ['register' => $sweep->register, 'schema' => $schema]]);
		} catch (Throwable $e) {
			$this->logger->warning('FollowUpReminderJob: failed to read ' . $schemaKey, ['exception' => $e->getMessage()]);
			return [];
		}

		$rows = [];
		foreach (($found ?? []) as $row) {
			$rows[] = $this->toArray(object: $row);
		}

		return $rows;
	}//end rows()

	/**
	 * The linked events of a lead through the calendar leaf; none when the read fails.
	 *
	 * @param object $leaf   The calendar leaf's read service.
	 * @param string $leadId The lead uuid.
	 *
	 * @return array<int, array<string, mixed>> The event rows.
	 */
	private function linkedEvents(object $leaf, string $leadId): array {
		try {
			$events = $leaf->getLinkedEvents(objectUuid: $leadId);
		} catch (Throwable $e) {
			$this->logger->warning('FollowUpReminderJob: failed to read linked events', ['exception' => $e->getMessage()]);
			return [];
		}

		if (is_array($events) === false) {
			return [];
		}

		return array_values(array_filter($events, 'is_array'));
	}//end linkedEvents()

	/**
	 * The uuid of an OpenRegister row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or '' when it has none.
	 */
	private function objectId(array $row): string {
		return (string)($row['id'] ?? $row['uuid'] ?? $row['@self']['id'] ?? '');
	}//end objectId()
}//end trait
