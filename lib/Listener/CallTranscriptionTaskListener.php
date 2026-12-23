<?php

/**
 * Pipelinq CallTranscriptionTaskListener.
 *
 * Takes a finished speech-to-text task that pipelinq scheduled for a recorded
 * contact moment and hands it to CallTranscriptionService, which deletes the
 * recording and writes the transcript, the summary or the failure.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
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
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Service\CallTranscriptionService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\TaskProcessing\Events\AbstractTaskProcessingEvent;

/**
 * Finished speech-to-text tasks reach the contact moment.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */
class CallTranscriptionTaskListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param CallTranscriptionService $service Writes the outcome onto the contact moment.
	 */
	public function __construct(
		private readonly CallTranscriptionService $service,
	) {
	}//end __construct()

	/**
	 * Handle a successful or failed task.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function handle(Event $event): void {
		if (($event instanceof AbstractTaskProcessingEvent) === false) {
			return;
		}

		$this->service->complete(task: $event->getTask());
	}//end handle()
}//end class
