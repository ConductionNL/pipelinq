<?php

/**
 * Contract of the competitor watch runner
 *
 * What the scheduled run needs: run every due watch. Split from
 * CompetitorWatchServiceInterface so the command and the flow node do not
 * depend on the page reads.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Runs the due competitor watches.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CompetitorWatchRunnerInterface {

	/**
	 * Watches run in one pass, at most.
	 *
	 * @var int
	 */
	public const DEFAULT_LIMIT = 25;

	/**
	 * Run every due watch, one failure at a time.
	 *
	 * @param int $limit How many watches at most.
	 * @param string|null $actingUserId The identity the run acts as.
	 *
	 * @return array{watches: int, events: int, failures: array<string, string>}
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-watch-runs-on-an-openregister-flow-schedule-and-never-on-a-job-of-ours
	 */
	public function runDue(int $limit = self::DEFAULT_LIMIT, ?string $actingUserId = null): array;
}//end interface
