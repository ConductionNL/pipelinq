<?php

/**
 * Contract of the system account's run-as-current-or-system seam
 *
 * What a cron job or a background writer needs from the system account: run a piece of
 * work as the signed-in user, or as the system account when nobody is signed in.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use OCP\IUser;
use RuntimeException;

/**
 * Contract of the system account: running work as it, and reading it.
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SystemAccountRunnerInterface {

	/**
	 * Run an operation as the signed-in user, or as the system account when nobody is signed in.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	public function runAsCurrentOrSystem(callable $operation): mixed;

	/**
	 * Run an operation as the system account, whoever is signed in, restoring the previous user afterwards.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-1.3
	 */
	public function runAsSystem(callable $operation): mixed;

	/**
	 * The system account, created disabled on first use.
	 *
	 * @return IUser The account.
	 *
	 * @throws RuntimeException When the account cannot be created.
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	public function account(): IUser;
}//end interface
