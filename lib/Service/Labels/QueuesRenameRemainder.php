<?php

/**
 * Pipelinq QueuesRenameRemainder.
 *
 * Hands the part of a label rename that did not fit in the request to the
 * background job. The host class provides the `IJobList $jobList` property and
 * the `anyCarries()` check.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Labels
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/shared-labels/spec.md#scenario-a-renamed-label-follows-its-items
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Labels;

use OCA\Pipelinq\BackgroundJob\LabelRenameJob;

/**
 * Queues the rest of a large label rename.
 *
 * @spec openspec/specs/shared-labels/spec.md#scenario-a-renamed-label-follows-its-items
 */
trait QueuesRenameRemainder {

	/**
	 * Queue the rest of the rewrite when items still carry the old name.
	 *
	 * @param object $objects The ObjectService.
	 * @param string $from The old name.
	 * @param string $to The new name.
	 * @param string $userId The administrator who renamed.
	 *
	 * @return bool Whether a job was queued.
	 *
	 * @spec openspec/specs/shared-labels/spec.md#scenario-a-renamed-label-follows-its-items
	 */
	private function queueRemainder(object $objects, string $from, string $to, string $userId): bool {
		if ($this->anyCarries(objects: $objects, name: $from) === true) {
			$this->jobList->add(LabelRenameJob::class, ['from' => $from, 'to' => $to, 'userId' => $userId]);
			return true;
		}

		return false;
	}//end queueRemainder()
}//end trait
