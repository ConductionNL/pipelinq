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

/**
 * Contract of the run-as-current-or-system seam of SystemServiceAccount.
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
}//end interface
