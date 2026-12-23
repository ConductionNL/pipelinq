<?php

/**
 * Pipelinq CallTranscriptionService.
 *
 * Writes a recorded call out as text on its contact moment and asks hermiq
 * for a short summary of it.
 *
 * THE AUDIO IS NEVER KEPT. Nextcloud's speech-to-text task reads a file by its
 * file id, and only a file on a mount of the task's user passes its access
 * check. So the recording is fetched into the agent's home storage, outside
 * `files/` (not in Files, not synced, no trash copy), and deleted again as soon
 * as the task finishes or fails. If scheduling fails, it is deleted right away.
 *
 * WHEN IT CANNOT RUN, THE CONTACT MOMENT SAYS WHY: `transcriptStatus`
 * unavailable or failed with a `transcriptStatusReason`, instead of a
 * transcript that never arrives.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\BackgroundJob\CallTranscriptionJob;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\AudioToText;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Transcript and summary for a recorded contact moment.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Joins the ticket store, the task manager, the HTTP client and the file tree; each is one call.
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */
class CallTranscriptionService {

	/**
	 * App-config key switching transcription on. Off unless it says `true`.
	 *
	 * @var string
	 */
	public const ENABLED_KEY = 'call_transcription_enabled';

	/**
	 * Prefix of the task's customId; the rest is `<ticket uuid>:<file id>`.
	 *
	 * @var string
	 */
	public const CUSTOM_ID_PREFIX = 'pipelinq-call-transcript:';

	/**
	 * Folder in the agent's home storage, outside `files/`, that holds a
	 * recording while it is transcribed.
	 *
	 * @var string
	 */
	public const TEMP_FOLDER = 'pipelinq_call_transcription';

	/**
	 * Hermiq's provider factory, resolved by name at run time.
	 *
	 * @var string
	 */
	public const PROVIDER_CLASS = 'OCA\\Hermiq\\Service\\Llm\\ProviderFactory';

	public const STATUS_PENDING     = 'pending';
	public const STATUS_DONE        = 'done';
	public const STATUS_FAILED      = 'failed';
	public const STATUS_UNAVAILABLE = 'unavailable';

	public const REASON_NO_PROVIDER       = 'no-provider';
	public const REASON_RECORDING_EXPIRED = 'recording-expired';
	public const REASON_NO_AGENT          = 'no-agent';
	public const REASON_DOWNLOAD_FAILED   = 'download-failed';
	public const REASON_TASK_FAILED       = 'task-failed';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig   Pipelinq app config.
	 * @param IJobList               $jobList     Queues the transcription job.
	 * @param TicketService          $tickets     Reads and writes the contact moment.
	 * @param ITaskProcessingManager $taskManager Nextcloud's task processing.
	 * @param IClientService         $httpClients Fetches the recording.
	 * @param IRootFolder            $rootFolder  The file tree.
	 * @param ContainerInterface     $container   DI container for the lazy hermiq resolve.
	 * @param LoggerInterface        $logger      Logger.
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IJobList $jobList,
		private TicketService $tickets,
		private ITaskProcessingManager $taskManager,
		private IClientService $httpClients,
		private IRootFolder $rootFolder,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether an administrator switched transcription on.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function enabled(): bool {
		return $this->appConfig->getValueString(Application::APP_ID, self::ENABLED_KEY, 'false') === 'true';
	}//end enabled()

	/**
	 * Queue the transcription of a contact moment whose recording was just
	 * attached. Does nothing while transcription is off.
	 *
	 * @param string $ticketId The contact moment's uuid.
	 *
	 * @return bool True when a job was queued.
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function queue(string $ticketId): bool {
		if ($ticketId === '' || $this->enabled() === false) {
			return false;
		}

		$this->jobList->add(CallTranscriptionJob::class, ['ticketId' => $ticketId]);
		return true;
	}//end queue()

	/**
	 * Fetch the recording and hand it to speech to text.
	 *
	 * @param string $ticketId The contact moment's uuid.
	 *
	 * @return string The transcriptStatus written.
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function start(string $ticketId): string {
		$ticket = $this->readTicket(ticketId: $ticketId);
		if ($ticket === null) {
			return self::STATUS_FAILED;
		}

		$reason = $this->blocker(ticket: $ticket);
		if ($reason !== null) {
			return $this->writeStatus(ticketId: $ticketId, status: self::STATUS_UNAVAILABLE, reason: $reason);
		}

		$agent = (string)$ticket['assignee'];
		$file  = null;
		try {
			$file = $this->fetchRecording(agent: $agent, ticketId: $ticketId, url: (string)$ticket['recording_url']);
		} catch (Throwable $e) {
			$this->logger->warning('Call transcription: recording not fetched', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
			return $this->writeStatus(ticketId: $ticketId, status: self::STATUS_FAILED, reason: self::REASON_DOWNLOAD_FAILED);
		}

		$scheduled = false;
		try {
			$this->taskManager->scheduleTask(
				new Task(
					AudioToText::ID,
					['input' => $file->getId()],
					Application::APP_ID,
					$agent,
					self::CUSTOM_ID_PREFIX . $ticketId . ':' . $file->getId(),
				)
			);
			$scheduled = true;
		} catch (Throwable $e) {
			$this->logger->warning('Call transcription: task not scheduled', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
		} finally {
			if ($scheduled === false) {
				$this->deleteQuietly(file: $file);
			}
		}

		if ($scheduled === false) {
			return $this->writeStatus(ticketId: $ticketId, status: self::STATUS_FAILED, reason: self::REASON_TASK_FAILED);
		}

		return $this->writeStatus(ticketId: $ticketId, status: self::STATUS_PENDING, reason: null);
	}//end start()

	/**
	 * Take a finished speech-to-text task: delete the recording, then write
	 * the transcript and summary, or the failure.
	 *
	 * @param Task $task The finished task.
	 *
	 * @return string|null The transcriptStatus written, or null when the task
	 *                     is not one of ours.
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function complete(Task $task): ?string {
		$parsed = $this->parseCustomId(task: $task);
		if ($parsed === null) {
			return null;
		}

		[$ticketId, $fileId] = $parsed;
		try {
			if ($task->getStatus() !== Task::STATUS_SUCCESSFUL) {
				$this->logger->info('Call transcription: task did not succeed', ['ticket' => $ticketId, 'error' => $task->getErrorMessage()]);
				return $this->writeStatus(ticketId: $ticketId, status: self::STATUS_FAILED, reason: self::REASON_TASK_FAILED);
			}

			$transcript = trim((string)($task->getOutput()['output'] ?? ''));
			$fields     = [
				'transcript'             => $transcript,
				'transcriptStatus'       => self::STATUS_DONE,
				'transcriptStatusReason' => null,
				'transcribedAt'          => gmdate('Y-m-d\TH:i:s\Z'),
			];
			$summary    = $this->summarise(transcript: $transcript, agent: $task->getUserId());
			if ($summary !== '') {
				$fields['callSummary'] = $summary;
			}

			return $this->write(ticketId: $ticketId, fields: $fields, status: self::STATUS_DONE);
		} finally {
			$this->deleteById(agent: (string)$task->getUserId(), fileId: $fileId);
		}
	}//end complete()

	/**
	 * A summary of at most five sentences from hermiq, or '' when hermiq is
	 * absent, unconfigured or gives nothing.
	 *
	 * @param string      $transcript The transcript.
	 * @param string|null $agent      The identity the model call acts as.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function summarise(string $transcript, ?string $agent): string {
		if ($transcript === '') {
			return '';
		}

		$factory = $this->provider();
		if ($factory === null) {
			return '';
		}

		$prompt = implode(
			"\n",
			[
				'Summarise this phone call between a customer contact agent and a caller in at most five sentences.',
				'Say what the caller asked, what the agent agreed and who does what next.',
				'Write in the language of the call. Answer with the summary only.',
				'',
				mb_substr($transcript, 0, 20000, 'UTF-8'),
			]
		);

		try {
			return trim((string)$factory->generateText($prompt, $agent, true, null));
		} catch (Throwable $e) {
			$this->logger->info('Call transcription: hermiq did not summarise', ['exception' => $e->getMessage()]);
			return '';
		}
	}//end summarise()

	/**
	 * Why this contact moment cannot be transcribed, or null when it can.
	 *
	 * @param array<string, mixed> $ticket The contact moment.
	 *
	 * @return string|null One of the REASON_* constants.
	 */
	private function blocker(array $ticket): ?string {
		$expires = trim((string)($ticket['recording_retention_expires_at'] ?? ''));
		if (trim((string)($ticket['recording_url'] ?? '')) === ''
			|| ($expires !== '' && strtotime($expires) !== false && strtotime($expires) <= time())
		) {
			return self::REASON_RECORDING_EXPIRED;
		}

		if (array_key_exists(AudioToText::ID, $this->taskManager->getAvailableTaskTypes()) === false) {
			return self::REASON_NO_PROVIDER;
		}

		if (trim((string)($ticket['assignee'] ?? '')) === '') {
			return self::REASON_NO_AGENT;
		}

		return null;
	}//end blocker()

	/**
	 * Fetch the recording into the agent's home storage, outside `files/`.
	 *
	 * @param string $agent    The agent's uid.
	 * @param string $ticketId The contact moment's uuid.
	 * @param string $url      The recording's URL on the telephony platform.
	 *
	 * @return File The temporary file.
	 */
	private function fetchRecording(string $agent, string $ticketId, string $url): File {
		$home = $this->rootFolder->getUserFolder($agent)->getParent();
		if ($home->nodeExists(self::TEMP_FOLDER) === true) {
			$folder = $home->get(self::TEMP_FOLDER);
		} else {
			$folder = $home->newFolder(self::TEMP_FOLDER);
		}

		if (($folder instanceof Folder) === false) {
			throw new \RuntimeException('The temporary path is not a folder.');
		}

		$response = $this->httpClients->newClient()->get($url, ['stream' => true, 'timeout' => 120]);
		$file     = $folder->newFile($ticketId . '-' . bin2hex(random_bytes(4)) . '.audio');
		try {
			$file->putContent($response->getBody());
		} catch (Throwable $e) {
			$this->deleteQuietly(file: $file);
			throw $e;
		}

		return $file;
	}//end fetchRecording()

	/**
	 * Read `<ticket uuid>:<file id>` out of one of our task's customId.
	 *
	 * @param Task $task The task.
	 *
	 * @return array{0: string, 1: int}|null
	 */
	private function parseCustomId(Task $task): ?array {
		$customId = (string)$task->getCustomId();
		if ($task->getAppId() !== Application::APP_ID || str_starts_with($customId, self::CUSTOM_ID_PREFIX) === false) {
			return null;
		}

		$parts = explode(':', substr($customId, strlen(self::CUSTOM_ID_PREFIX)));
		if (count($parts) !== 2 || $parts[0] === '' || ctype_digit($parts[1]) === false) {
			return null;
		}

		return [$parts[0], (int)$parts[1]];
	}//end parseCustomId()

	/**
	 * The contact moment as an array, or null when it does not resolve.
	 *
	 * @param string $ticketId The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readTicket(string $ticketId): ?array {
		try {
			$found = $this->tickets->getObjectService()->find(
				id: $ticketId,
				register: $this->tickets->getRegisterId(),
				schema: $this->tickets->getSchemaId(),
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('Call transcription: contact moment not read', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
			return null;
		}

		return $found?->getObject();
	}//end readTicket()

	/**
	 * Write the status (and reason) onto the contact moment.
	 *
	 * @param string      $ticketId The uuid.
	 * @param string      $status   One of the STATUS_* constants.
	 * @param string|null $reason   One of the REASON_* constants, or null to clear it.
	 *
	 * @return string The status.
	 */
	private function writeStatus(string $ticketId, string $status, ?string $reason): string {
		return $this->write(
			ticketId: $ticketId,
			fields: ['transcriptStatus' => $status, 'transcriptStatusReason' => $reason],
			status: $status,
		);
	}//end writeStatus()

	/**
	 * Merge fields onto the contact moment as a server write.
	 *
	 * @param string               $ticketId The uuid.
	 * @param array<string, mixed> $fields   The fields.
	 * @param string               $status   The status the fields carry.
	 *
	 * @return string The status.
	 */
	private function write(string $ticketId, array $fields, string $status): string {
		try {
			$this->tickets->merge(uuid: $ticketId, fields: $fields, asSystem: true);
		} catch (Throwable $e) {
			$this->logger->error('Call transcription: contact moment not written', ['ticket' => $ticketId, 'exception' => $e->getMessage()]);
		}

		return $status;
	}//end write()

	/**
	 * Delete the temporary recording by its file id.
	 *
	 * @param string $agent  The agent's uid (owner of the home storage).
	 * @param int    $fileId The file id.
	 *
	 * @return void
	 */
	private function deleteById(string $agent, int $fileId): void {
		try {
			$node = $this->rootFolder->getUserFolder($agent)->getParent()->getFirstNodeById($fileId);
		} catch (Throwable $e) {
			$this->logger->error('Call transcription: temporary recording not found to delete', ['fileId' => $fileId, 'exception' => $e->getMessage()]);
			return;
		}

		if ($node instanceof File) {
			$this->deleteQuietly(file: $node);
		}
	}//end deleteById()

	/**
	 * Delete a file, logging rather than throwing.
	 *
	 * @param File $file The file.
	 *
	 * @return void
	 */
	private function deleteQuietly(File $file): void {
		try {
			$file->delete();
		} catch (Throwable $e) {
			$this->logger->error('Call transcription: temporary recording not deleted', ['fileId' => $file->getId(), 'exception' => $e->getMessage()]);
		}
	}//end deleteQuietly()

	/**
	 * Hermiq's provider factory, or null when hermiq is absent.
	 *
	 * @return object|null
	 */
	private function provider(): ?object {
		try {
			$factory = $this->container->get(self::PROVIDER_CLASS);
		} catch (Throwable) {
			return null;
		}

		if (is_object($factory) === false || method_exists($factory, 'generateText') === false) {
			return null;
		}

		return $factory;
	}//end provider()
}//end class
