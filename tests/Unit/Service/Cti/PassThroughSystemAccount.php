<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Service\SystemServiceAccount;

/**
 * A system account for CtiService tests (read from its container) that runs the operation as it is and
 * counts the calls, so a test can see the webhook went through it.
 *
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-3.2
 */
class PassThroughSystemAccount extends SystemServiceAccount {
	/** @var int How often an operation ran through the account. */
	public int $runs = 0;

	/**
	 * No Nextcloud services are needed to run an operation as it is.
	 */
	public function __construct() {
	}//end __construct()

	/**
	 * Run the operation as it is and count it.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What the operation returns.
	 */
	public function runAsCurrentOrSystem(callable $operation): mixed {
		$this->runs++;
		return $operation();
	}//end runAsCurrentOrSystem()
}//end class
