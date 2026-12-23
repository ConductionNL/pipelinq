<?php

/**
 * Pipelinq SilentSystemBackfill.
 *
 * The frame the silent backfill services share: refuse when OpenRegister
 * cannot write without telling listeners, run the work in the system scope,
 * and report when that scope did not start.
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

/**
 * Runs a backfill silently in the system scope. The host class provides
 * ObjectEventSilence `$silence` and ObjectServiceInterface `$objectService`
 * properties.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait SilentSystemBackfill {

	/**
	 * Run the work as the system, silently; the counts with a status when it cannot.
	 *
	 * An OpenRegister without the event gate would notify every assignee of
	 * each write, so nothing is written then (`no-silent-path`) and the next
	 * upgrade tries again. A system scope that does not start gives
	 * `scope-inactive`.
	 *
	 * @param array<string, int|string> $counts The counts so far, with `status`.
	 * @param callable(): array         $work   The backfill, returning its counts.
	 *
	 * @return array<string, int|string> The work's counts, or $counts with the reason it did not run.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function runSilentlyAsSystem(array $counts, callable $work): array {
		if ($this->silence->isSupported() === false) {
			$counts['status'] = 'no-silent-path';
			return $counts;
		}

		$result = $this->objectService->runAsSystem($work);
		if (is_array($result) === false) {
			$counts['status'] = 'scope-inactive';
			return $counts;
		}

		return $result;
	}//end runSilentlyAsSystem()
}//end trait
