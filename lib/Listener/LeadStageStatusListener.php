<?php

/**
 * Pipelinq LeadStageStatusListener.
 *
 * A lead moved to another stage takes the status that stage stands for.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Lead lifecycle via pipeline stages (lead-management scenarios 33-36). The
 * stage strip, the kanban and the edit form write `stage`; the lead's `status`
 * follows the stage it lands on: a closed stage marked won makes it won, any
 * other closed stage lost, and an open stage reopens a won or lost lead. The
 * lead schema's lifecycle declares win, lose and reopen, so OpenRegister
 * accepts each of these moves and records it in the audit trail. A write that
 * stays in its stage, or a stage the pipeline does not know, changes nothing.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */
class LeadStageStatusListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LeadStageEntry $entry The stage a lead update enters.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	public function __construct(
		private readonly LeadStageEntry $entry,
	) {
	}//end __construct()

	/**
	 * Give a lead that enters another stage the status of that stage.
	 *
	 * @param Event $event The update about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	#[Override]
	public function handle(Event $event): void {
		$moved = $this->entry->entered(event: $event);
		if ($moved === null) {
			return;
		}

		$status = $this->statusFor(stage: $moved['stage']);
		if ($status === (string)($moved['save']->object['status'] ?? '')) {
			return;
		}

		$moved['save']->merge(fields: ['status' => $status]);
	}//end handle()

	/**
	 * The status a lead on this stage has.
	 *
	 * @param array<string, mixed> $stage The pipeline's stage row.
	 *
	 * @return string open, won or lost.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	private function statusFor(array $stage): string {
		if (($stage['isClosed'] ?? false) !== true) {
			return 'open';
		}

		if (($stage['isWon'] ?? false) === true) {
			return 'won';
		}

		// Every other closed stage ends the deal unsuccessfully.
		return 'lost';
	}//end statusFor()
}//end class
