<?php

/**
 * Pipelinq TaskDeadline.
 *
 * A scheduled task's deadline: read from the task, and as a from/to window in list filters.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ScheduledTask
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
 *
 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ScheduledTask;

use DateTimeImmutable;
use Throwable;

/**
 * Reads a task's deadline and applies the `from` and `to` request params to the `deadline` filter.
 *
 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
 */
final class TaskDeadline {

	/**
	 * A task's deadline, or null when it has none or it does not parse.
	 *
	 * @param array<string,mixed> $task The task.
	 *
	 * @return DateTimeImmutable|null The deadline.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function read(array $task): ?DateTimeImmutable {
		$deadlineRaw = ($task['deadline'] ?? '');
		if ($deadlineRaw === '') {
			return null;
		}

		try {
			return new DateTimeImmutable((string)$deadlineRaw);
		} catch (Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * Apply the optional deadline from/to window onto an existing filter array.
	 *
	 * `from` replaces any deadline filter with a lower bound; `to` adds an
	 * upper bound, starting a fresh deadline filter when there is none that
	 * is an array. An absent or empty bound is left out.
	 *
	 * @param array<string,mixed> $filters The filters built so far.
	 * @param array<string,mixed> $params  The request params (from, to).
	 *
	 * @return array<string,mixed> The filters with any deadline window applied.
	 *
	 * @spec openspec/changes/archive/2026-05-11-task-background-jobs/tasks.md#task-1
	 */
	public function applyWindow(array $filters, array $params): array {
		$from = self::bound(params: $params, key: 'from');
		if ($from !== null) {
			$filters['deadline'] = ['>=' => $from];
		}

		$to = self::bound(params: $params, key: 'to');
		if ($to === null) {
			return $filters;
		}

		if (is_array($filters['deadline'] ?? null) === false) {
			$filters['deadline'] = [];
		}

		$filters['deadline']['<='] = $to;
		return $filters;
	}//end applyWindow()

	/**
	 * One bound of the window, as the request gave it.
	 *
	 * @param array<string,mixed> $params The request params.
	 * @param string              $key    `from` or `to`.
	 *
	 * @return mixed The bound, or null when it is absent or empty.
	 */
	private static function bound(array $params, string $key): mixed {
		if (isset($params[$key]) === false || $params[$key] === '') {
			return null;
		}

		return $params[$key];
	}//end bound()
}//end class
