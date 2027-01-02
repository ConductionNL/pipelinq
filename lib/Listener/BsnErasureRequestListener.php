<?php

/**
 * Pipelinq BsnErasureRequestListener.
 *
 * When OpenRegister has carried out an AVG art. 17 erasure for a subject, and the
 * subject is a BSN, the BRP person rows, opt-out flags and BSN audit hashes of
 * that citizen are erased too (REQ-BSN-008-02). Before this listener,
 * DataDeletionService::eraseBsnData had no caller.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\DataSubjectErasedEvent;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\DataDeletionService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * A carried-out erasure of a BSN runs the BSN erasure.
 *
 * OpenRegister dispatches the event after every real erasure, whatever its
 * summary says. When the summary reports held, withheld or failed objects, or
 * says the erasure is not complete, the citizen's data is still kept there, so
 * the BSN rows are kept too; a later erasure, once the hold lifts, runs them.
 *
 * A failed delete is not caught here: DataDeletionService logs it, rethrows, and
 * leaves the audit hashes as they were, and the event dispatcher records the failure.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */
class BsnErasureRequestListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param DataDeletionService  $deletion   Runs the BSN erasure.
	 * @param BsnValidationService $validation Tells a BSN from any other subject value.
	 * @param LoggerInterface      $logger     Records a skipped erasure, never the BSN.
	 */
	public function __construct(
		private readonly DataDeletionService $deletion,
		private readonly BsnValidationService $validation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the BSN erasure when the erased subject is a formally valid BSN.
	 *
	 * @param Event $event The event; anything but a carried-out erasure is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof DataSubjectErasedEvent) === false) {
			return;
		}

		$subject = $event->getSubjectId();
		if ($this->validation->validate(bsnInput: $subject)['isFormalValid'] !== true) {
			return;
		}

		$kept = $this->keptBack(summary: $event->getSummary());
		if ($kept !== []) {
			$this->logger->warning(
				'Pipelinq: the BSN erasure is skipped because OpenRegister kept data back',
				['kept' => $kept]
			);

			return;
		}

		$this->deletion->eraseBsnData(rawBsn: $subject);
	}//end handle()

	/**
	 * What OpenRegister kept back or failed to erase, as a count per bucket.
	 *
	 * An erasure the summary calls incomplete without naming a bucket still counts as kept back.
	 *
	 * @param array<string, mixed> $summary The erasure summary of the event.
	 *
	 * @return array<string, int> Objects per bucket that is not empty; empty when everything was erased.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	private function keptBack(array $summary): array {
		$kept = [];
		foreach (['held', 'withheld', 'failed'] as $bucket) {
			$count = count((array)($summary[$bucket] ?? []));
			if ($count > 0) {
				$kept[$bucket] = $count;
			}
		}

		if ($kept === [] && ($summary['complete'] ?? true) === false) {
			$kept['incomplete'] = 1;
		}

		return $kept;
	}//end keptBack()
}//end class
