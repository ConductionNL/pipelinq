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

/**
 * A carried-out erasure of a BSN runs the BSN erasure.
 *
 * OpenRegister dispatches the event after every real erasure, whatever its
 * summary says; DataDeletionService keeps the BSN rows when that summary reports
 * data held back, withheld or failed.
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
	 */
	public function __construct(
		private readonly DataDeletionService $deletion,
		private readonly BsnValidationService $validation,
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

		$this->deletion->eraseBsnDataUnlessKeptBack(rawBsn: $subject, summary: $event->getSummary());
	}//end handle()
}//end class
