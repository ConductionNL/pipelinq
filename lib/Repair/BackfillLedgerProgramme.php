<?php

/**
 * Pipelinq BackfillLedgerProgramme repair step.
 *
 * Gives existing ledger entries their account's programme; a ledger entry that has one
 * keeps it. Safe to run on every upgrade.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Service\LedgerProgrammeBackfillService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Fills in the programme of existing ledger entries from their account.
 *
 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
 */
class BackfillLedgerProgramme implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param LedgerProgrammeBackfillService $service The backfill.
	 */
	public function __construct(
		private readonly LedgerProgrammeBackfillService $service,
	) {
	}//end __construct()

	/**
	 * The step name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Give existing ledger entries their account\'s programme, without notifying anyone';
	}//end getName()

	/**
	 * Run the backfill and report what it did.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$result = $this->service->backfill();
		$reason = match ($result['status']) {
			'not-configured' => 'the account or ledger entry schema is not configured yet',
			'no-silent-path' => 'this OpenRegister cannot save without notifying anyone',
			'scope-inactive' => 'OpenRegister\'s system scope was not active at the write',
			'read-failed' => 'the accounts or ledger entries could not be read',
			default => '',
		};

		if ($reason !== '' && $result['filled'] === 0) {
			$output->warning(sprintf('BackfillLedgerProgramme: no ledger entry filled in, because %s.', $reason));
			return;
		}

		$output->info(
			sprintf(
				'BackfillLedgerProgramme: %d ledger entry(s) given their account\'s programme, %d left as they were, %d could not be saved.',
				$result['filled'],
				$result['skipped'],
				$result['failed']
			)
		);
		if ($reason !== '') {
			$output->warning(sprintf('BackfillLedgerProgramme: stopped early, because %s.', $reason));
		}
	}//end run()
}//end class
