<?php

/**
 * Pipelinq CallTranscriptionJob.
 *
 * Hands a recorded contact moment to speech to text, off the request that
 * attached the recording, so a call's completion never waits on it.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Service\CallTranscriptionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queued by CallTranscriptionService::queue() after a recording is attached.
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */
class CallTranscriptionJob extends QueuedJob {
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time    The time factory (parent contract).
	 * @param CallTranscriptionService $service Fetches the recording and schedules the task.
	 * @param LoggerInterface          $logger  The logger.
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function __construct(
		ITimeFactory $time,
		private CallTranscriptionService $service,
		private LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Start the transcription of one contact moment.
	 *
	 * @param mixed $argument {ticketId}.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	protected function run(mixed $argument): void {
		$ticketId = (string)(((array)$argument)['ticketId'] ?? '');
		if ($ticketId === '') {
			return;
		}

		try {
			$status = $this->service->start(ticketId: $ticketId);
			$this->logger->info('CallTranscriptionJob: started', ['ticket' => $ticketId, 'status' => $status]);
		} catch (Throwable $e) {
			$this->logger->error('CallTranscriptionJob: failed', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
		}
	}//end run()
}//end class
