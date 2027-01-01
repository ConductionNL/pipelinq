<?php

/**
 * Pipelinq WorkRequestCheck.
 *
 * Checks the parts of a worklist request the controller reads from the query:
 * the bucket and the priority and pipeline filters.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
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

namespace OCA\Pipelinq\Service\Worklist;

use InvalidArgumentException;

/**
 * Says whether a requested bucket and a requested set of filters are ones the worklist knows.
 */
final class WorkRequestCheck {
	/**
	 * Whether the bucket is one list, all of them (empty) or the grouped view.
	 *
	 * @param string $bucket The requested bucket.
	 *
	 * @return bool True when the worklist knows it.
	 */
	public function knowsBucket(string $bucket): bool {
		return in_array($bucket, ['', ...WorkBuckets::LISTS, WorkBuckets::GROUPED], true);
	}//end knowsBucket()

	/**
	 * Whether the priorities and the pipeline form a valid filter.
	 *
	 * @param string $priorities The requested priorities, comma separated.
	 * @param string $pipeline   The requested pipeline.
	 *
	 * @return bool False for an unknown priority.
	 */
	public function acceptsFilters(string $priorities, string $pipeline): bool {
		try {
			new WorkFilters(priorities: $priorities, pipeline: $pipeline);
		} catch (InvalidArgumentException) {
			return false;
		}

		return true;
	}//end acceptsFilters()
}//end class
