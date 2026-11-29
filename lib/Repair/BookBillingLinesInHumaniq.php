<?php

/**
 * Pipelinq BookBillingLinesInHumaniq repair step.
 *
 * Gives every billing line without a humaniq booking one, through humaniq's
 * TimeEntryRequestedEvent, and links it. Without humaniq it does nothing and
 * the lines keep their own hours; a later upgrade retries.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Service\BillingHoursMigrationService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the billing hours booking once per upgrade; it is idempotent.
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */
class BookBillingLinesInHumaniq implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param BillingHoursMigrationService $migration The booking run.
	 * @param LoggerInterface              $logger    The logger.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function __construct(
		private readonly BillingHoursMigrationService $migration,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function getName(): string {
		return 'Book pipelinq billing lines as humaniq time entries';
	}//end getName()

	/**
	 * Run the booking and report the counts.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function run(IOutput $output): void {
		try {
			$counts = $this->migration->run();
		} catch (Throwable $e) {
			// Never fatal for the upgrade: the lines keep their own hours and the next run retries.
			$this->logger->error('BookBillingLinesInHumaniq failed: '.$e->getMessage(), ['exception' => $e]);
			$output->warning('Booking billing lines in humaniq failed; they keep their own hours: '.$e->getMessage());
			return;
		}

		$output->info(
			sprintf(
				'Billing lines in humaniq %s: %d booked, %d already linked, %d without user/date/hours, %d refused',
				$counts['status'],
				$counts['booked'],
				$counts['alreadyLinked'],
				$counts['incomplete'],
				$counts['refused']
			)
		);
	}//end run()
}//end class
