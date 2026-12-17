<?php

/**
 * Pipelinq CallAudioTranscriber
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\CallReview
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\CallReview;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Http\Client\IClientService;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Turns a call recording into text: fetches the audio into a temporary file,
 * runs Nextcloud's speech-to-text task on it and deletes the file in a
 * `finally` whatever happens.
 *
 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.3
 */
class CallAudioTranscriber {
	/**
	 * Nextcloud's speech-to-text task type (OCP\TaskProcessing\TaskTypes\AudioToText::ID).
	 */
	public const TASK_TYPE = 'core:audio2text';

	/**
	 * Where the audio waits while it is transcribed, inside pipelinq's app data.
	 */
	public const TEMP_FOLDER = 'pipelinq/call-transcription';

	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService  Fetches the recording.
	 * @param IRootFolder     $rootFolder     Holds the temporary audio file.
	 * @param IManager        $taskProcessing Nextcloud's TaskProcessing.
	 * @param LoggerInterface $logger         PSR logger.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly IRootFolder $rootFolder,
		private readonly IManager $taskProcessing,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a speech-to-text provider is installed.
	 *
	 * @return bool
	 */
	public function isAvailable(): bool {
		return in_array(self::TASK_TYPE, $this->taskProcessing->getAvailableTaskTypeIds(), true) === true;
	}//end isAvailable()

	/**
	 * Download the recording and turn it into text; null (logged) when that fails.
	 *
	 * @param string              $url    The recording URL.
	 * @param array<string,mixed> $ticket The contact moment.
	 *
	 * @return string|null The transcript.
	 *
	 * @spec openspec/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
	 */
	public function transcribeRecording(string $url, array $ticket): string|null {
		$file = null;
		try {
			$file       = $this->download(url: $url, ticketId: (string) ($ticket['id'] ?? ''));
			$transcript = $this->speechToText(file: $file, ticket: $ticket);
		} catch (Throwable $e) {
			$this->logger->warning(
				'CallTranscriptionService: the call was not transcribed',
				['ticket' => ($ticket['id'] ?? ''), 'exception' => $e->getMessage()]
			);
			return null;
		} finally {
			$this->discard(file: $file);
		}

		return $transcript;
	}//end transcribeRecording()

	/**
	 * Fetch the recording into a temporary file in pipelinq's app data.
	 *
	 * @param string $url      The recording's URL.
	 * @param string $ticketId The ticket, for the file name.
	 *
	 * @return File
	 */
	private function download(string $url, string $ticketId): File {
		$audio = $this->clientService->newClient()->get($url, ['timeout' => 120])->getBody();
		if (is_string($audio) === false) {
			$audio = stream_get_contents($audio);
		}

		$file = $this->folder()->newFile(sprintf('%s-%s.audio', preg_replace('/[^A-Za-z0-9-]/', '', $ticketId), bin2hex(random_bytes(6))), (string) $audio);
		if (($file instanceof File) === false) {
			throw new RuntimeException('The temporary audio file could not be created');
		}

		return $file;
	}//end download()

	/**
	 * Run the speech-to-text task on the file and read its text.
	 *
	 * @param File                $file   The audio.
	 * @param array<string,mixed> $ticket The contact moment.
	 *
	 * @return string
	 */
	private function speechToText(File $file, array $ticket): string {
		$task   = new Task(self::TASK_TYPE, ['input' => $file->getId()], AppIdentity::APP_ID, null, 'ticket:'.($ticket['id'] ?? ''));
		$done   = $this->taskProcessing->runTask($task);
		$output = $done->getOutput();
		if ($done->getStatus() !== Task::STATUS_SUCCESSFUL || is_array($output) === false || is_string($output['output'] ?? null) === false) {
			throw new RuntimeException('The speech-to-text task did not succeed');
		}

		return trim($output['output']);
	}//end speechToText()

	/**
	 * The temporary folder, created when absent.
	 *
	 * @return Folder
	 */
	private function folder(): Folder {
		$path = $this->rootFolder->getAppDataDirectoryName().'/'.self::TEMP_FOLDER;
		try {
			$folder = $this->rootFolder->get($path);
		} catch (NotFoundException) {
			$folder = $this->rootFolder->newFolder($path);
		}

		if (($folder instanceof Folder) === false) {
			throw new RuntimeException('The temporary audio folder is not a folder');
		}

		return $folder;
	}//end folder()

	/**
	 * Delete the temporary audio; a failure is logged, never thrown.
	 *
	 * @param File|null $file The audio, or null when none was written.
	 *
	 * @return void
	 */
	private function discard(?File $file): void {
		if ($file === null) {
			return;
		}

		try {
			$file->delete();
		} catch (Throwable $e) {
			$this->logger->error('CallTranscriptionService: the temporary audio could not be deleted', ['exception' => $e->getMessage()]);
		}
	}//end discard()
}//end class
