<?php

/**
 * Pipelinq BookBillingLinesInHumaniq repair step.
 *
 * Asks humaniq to book the hours of every billing line that names no humaniq
 * TimeEntry yet, and points the line at it. Without humaniq it does nothing
 * and the lines keep their own hours.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Service\Time\BillingLineBookingBackfill;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Moves billing lines onto humaniq bookings.
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */
class BookBillingLinesInHumaniq implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param BillingLineBookingBackfill $backfill Does the work.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function __construct(
		private readonly BillingLineBookingBackfill $backfill,
	) {
	}//end __construct()

	/**
	 * The repair step name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function getName(): string {
		return 'Book the hours of billing lines in humaniq';
	}//end getName()

	/**
	 * Run the repair step.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function run(IOutput $output): void {
		$result = $this->backfill->run();
		if ($result['status'] !== 'done') {
			$output->info('BookBillingLinesInHumaniq: nothing to do (' . $result['status'] . '); billing lines keep their own hours.');
			return;
		}

		$output->info(
			sprintf(
				'BookBillingLinesInHumaniq: %d line(s) booked in humaniq, %d already named a booking, %d refused by humaniq, %d could not be saved.',
				$result['booked'],
				$result['skipped'],
				$result['refused'],
				$result['failed']
			)
		);
		if (($result['refused'] + $result['failed']) > 0) {
			$output->warning('BookBillingLinesInHumaniq: those lines keep their own hours. See the log, then run occ maintenance:repair again.');
		}
	}//end run()
}//end class
