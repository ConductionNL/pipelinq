<?php

/**
 * Pipelinq DispatchQueuedMessagesJob.
 *
 * Five-minute timed job that drains the queued BerichtenboxMessages
 * (REQ-OUTBOUND-001 + REQ-RETRY-012). Per-row failures are caught
 * inside BerichtenboxService::dispatchQueuedMessages() so a single
 * bad row never blocks the run.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
 * @spec openspec/specs/berichtenbox/spec.md#REQ-RETRY-012
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use Override;

/**
 * 5-minute dispatcher for queued Berichtenbox messages.
 *
 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
 */
class DispatchQueuedMessagesJob extends BerichtenboxTimedJob {
	/**
	 * Job interval in seconds (5 minutes).
	 *
	 * @var int
	 */
	public const INTERVAL_SECONDS = 300;

	/**
	 * Maximum rows per run.
	 *
	 * @var int
	 */
	public const BATCH_LIMIT = 100;

	/**
	 * How often the job runs.
	 *
	 * @return int The interval in seconds.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	#[Override]
	protected function intervalSeconds(): int {
		return self::INTERVAL_SECONDS;
	}//end intervalSeconds()

	/**
	 * Dispatch one batch of queued messages.
	 *
	 * @param BerichtenboxServiceInterface $service The Berichtenbox service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	#[Override]
	protected function work(BerichtenboxServiceInterface $service): void {
		$count = $service->dispatchQueuedMessages(self::BATCH_LIMIT);
		$this->logger->info(
			'DispatchQueuedMessagesJob processed messages.',
			['count' => $count]
		);
	}//end work()
}//end class
