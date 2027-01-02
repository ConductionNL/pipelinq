<?php

/**
 * Pipelinq CallTranscriptionService.
 *
 * Transcribes a recorded call's audio into its contact moment, without ever
 * keeping the audio.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\CallReview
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\CallReview;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\CallTranscriptionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\PayloadToArray;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Design D1. The recording stays on the telephony platform: its audio is
 * fetched into a temporary file only for the length of the transcription, and
 * that file is deleted in a `finally` whatever happens. The outcome is always
 * written as `transcriptStatus`, so a call that could not be transcribed says
 * why: its recording expired, no speech-to-text provider is installed, or the
 * transcription failed.
 *
 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.3
 */
class CallTranscriptionService implements CallTranscriptionServiceInterface {
	use PayloadToArray;

	/**
	 * The app-config switch; off unless an administrator turns it on.
	 */
	public const ENABLED_KEY = 'call_transcription_enabled';

	public const STATUS_PENDING     = 'pending';
	public const STATUS_DONE        = 'done';
	public const STATUS_FAILED      = 'failed';
	public const STATUS_UNAVAILABLE = 'unavailable';
	public const STATUS_EXPIRED     = 'expired';

	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface      $ticketService  The ticket schema and OpenRegister.
	 * @param CallAudioTranscriber $audio        Fetches the recording and runs the speech-to-text task.
	 * @param CallSummaryWriter  $summaryWriter  Summarises the transcript through hermiq.
	 * @param LoggerInterface    $logger         PSR logger.
	 */
	public function __construct(
		private readonly TicketServiceInterface $ticketService,
		private readonly CallAudioTranscriber $audio,
		private readonly CallSummaryWriter $summaryWriter,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Transcribe one contact moment's recording and store the outcome on it.
	 *
	 * @param string                 $ticketId The contact moment ticket's id.
	 * @param DateTimeImmutable|null $now      The moment to judge the retention at.
	 *
	 * @return string The status written, or '' when the ticket could not be read.
	 *
	 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.3
	 */
	#[Override]
	public function transcribe(string $ticketId, ?DateTimeImmutable $now = null): string {
		$ticket = $this->ticket(ticketId: $ticketId);
		if ($ticket === null) {
			return '';
		}

		$fields = $this->outcome(ticket: $ticket, now: ($now ?? new DateTimeImmutable('now')));
		$this->write(ticket: $ticket, fields: $fields);

		return $fields['transcriptStatus'];
	}//end transcribe()

	/**
	 * The fields the transcription leaves on the ticket.
	 *
	 * @param array<string,mixed> $ticket The contact moment.
	 * @param DateTimeImmutable   $now    The moment to judge the retention at.
	 *
	 * @return array<string,string>
	 */
	private function outcome(array $ticket, DateTimeImmutable $now): array {
		$url = trim((string) ($ticket['recording_url'] ?? ''));
		$blocked = $this->blockedStatus(ticket: $ticket, now: $now);
		if ($blocked !== null) {
			return ['transcriptStatus' => $blocked];
		}

		$transcript = $this->audio->transcribeRecording(url: $url, ticket: $ticket);
		if ($transcript === null) {
			return ['transcriptStatus' => self::STATUS_FAILED];
		}

		return $this->withSummary(fields: ['transcript' => $transcript, 'transcriptStatus' => self::STATUS_DONE], ticket: $ticket);
	}//end outcome()

	/**
	 * The status for a call that cannot be transcribed (expired or no speech-to-text), else null.
	 *
	 * @param array<string,mixed> $ticket The contact moment, with its recording URL.
	 * @param DateTimeImmutable   $now    The moment to judge the retention at.
	 *
	 * @return string|null
	 */
	private function blockedStatus(array $ticket, DateTimeImmutable $now): string|null {
		$url = trim((string) ($ticket['recording_url'] ?? ''));
		if ($url === '' || $this->expired(ticket: $ticket, now: $now) === true) {
			return self::STATUS_EXPIRED;
		}

		if ($this->audio->isAvailable() === false) {
			return self::STATUS_UNAVAILABLE;
		}

		return null;
	}//end blockedStatus()


	/**
	 * Add the call summary when one was written and the ticket has none yet.
	 *
	 * @param array<string,string> $fields The transcript fields, the transcript included.
	 * @param array<string,mixed>  $ticket The contact moment.
	 *
	 * @return array<string,string>
	 */
	private function withSummary(array $fields, array $ticket): array {
		$summary = $this->summaryWriter->summarise(transcript: $fields['transcript'], userId: ($ticket['assignee'] ?? null));
		if ($summary !== '' && trim((string) ($ticket['callSummary'] ?? '')) === '') {
			$fields['callSummary'] = $summary;
		}

		return $fields;
	}//end withSummary()

	/**
	 * Whether the platform has already deleted the recording.
	 *
	 * @param array<string,mixed> $ticket The contact moment.
	 * @param DateTimeImmutable   $now    The moment to judge at.
	 *
	 * @return bool
	 */
	private function expired(array $ticket, DateTimeImmutable $now): bool {
		$until = trim((string) ($ticket['recording_retention_expires_at'] ?? ''));
		if ($until === '') {
			return false;
		}

		try {
			return new DateTimeImmutable($until) <= $now;
		} catch (Throwable) {
			return false;
		}
	}//end expired()





	/**
	 * The contact moment, read as the system; null when it cannot be read.
	 *
	 * @param string $ticketId The ticket's id.
	 *
	 * @return array<string,mixed>|null
	 */
	private function ticket(string $ticketId): ?array {
		if ($ticketId === '' || $this->ticketService->isConfigured() === false) {
			return null;
		}

		$ticket = $this->toArray(value: $this->findTicket(ticketId: $ticketId));
		if ($ticket === []) {
			return null;
		}

		$ticket['id'] = (string) ($ticket['id'] ?? $ticketId);
		return $ticket;
	}//end ticket()

	/**
	 * Read the contact moment as the system; an empty result when it cannot be read.
	 *
	 * @param string $ticketId The ticket's id.
	 *
	 * @return mixed What the object service answers, or null after a logged failure.
	 */
	private function findTicket(string $ticketId): mixed {
		try {
			return $this->ticketService->getObjectService()->find(
				id: $ticketId,
				options: new ObjectFindOptions(
					register: $this->ticketService->getRegisterId(),
					schema: $this->ticketService->getSchemaId()
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('CallTranscriptionService: the contact moment could not be read', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end findTicket()

	/**
	 * Store the outcome on the contact moment, as the system.
	 *
	 * @param array<string,mixed>  $ticket The contact moment.
	 * @param array<string,string> $fields The fields to write.
	 *
	 * @return void
	 */
	private function write(array $ticket, array $fields): void {
		$object = $this->ticketService->sanitizeForSave(payload: array_merge($ticket, $fields));
		unset($object['@self']);

		try {
			$this->ticketService->getObjectService()->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
							register: $this->ticketService->getRegisterId(),
							schema: $this->ticketService->getSchemaId()
						),
					uuid: (string) $ticket['id']
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->error('CallTranscriptionService: the transcript could not be stored', ['ticket' => $ticket['id'], 'exception' => $e->getMessage()]);
		}
	}//end write()
}//end class
