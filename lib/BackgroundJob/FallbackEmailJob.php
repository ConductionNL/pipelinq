<?php

/**
 * Pipelinq FallbackEmailJob.
 *
 * Daily job (REQ-FALLBACK-004) that scans for BerichtenboxMessage rows
 * sent ≥5 Dutch working days ago whose readAt is unset, and ships them
 * as fallback email via EmailFallbackSender. We use TimedJob with a
 * 24-hour interval rather than a cron schedule so the job survives
 * environments without an external cron source — the scheduler we
 * ride on is NC's built-in. Tenants who want a strict 06:00 UTC run
 * can wire an external cron to the occ trigger.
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
 * @spec openspec/specs/berichtenbox/spec.md#REQ-FALLBACK-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use Override;

/**
 * Daily 5-working-day fallback email job.
 *
 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
 */
class FallbackEmailJob extends BerichtenboxTimedJob {
	/**
	 * Job interval in seconds (24 hours).
	 *
	 * @var int
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * How often the job runs.
	 *
	 * @return int The interval in seconds.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-FALLBACK-004
	 */
	#[Override]
	protected function intervalSeconds(): int {
		return self::INTERVAL_SECONDS;
	}//end intervalSeconds()

	/**
	 * Run the daily fallback pass.
	 *
	 * @param BerichtenboxServiceInterface $service The Berichtenbox service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-FALLBACK-004
	 */
	#[Override]
	protected function work(BerichtenboxServiceInterface $service): void {
		$sent = $service->processFallbackQueue();
		$this->logger->info(
			'FallbackEmailJob: processed fallbacks.',
			['sent' => $sent]
		);
	}//end work()
}//end class
