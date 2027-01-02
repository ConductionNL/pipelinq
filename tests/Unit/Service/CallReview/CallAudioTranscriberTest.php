<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\CallReview
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\CallReview;

use OCA\Pipelinq\Service\CallReview\CallAudioTranscriber;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The audio of a call becomes text, and the temporary file never stays.
 *
 *
 * @spec openspec/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */
#[CoversClass(\OCA\Pipelinq\Service\CallReview\CallAudioTranscriber::class)]
class CallAudioTranscriberTest extends TestCase {

	/**
	 * Files written to the temporary folder, as [name, content].
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $written = [];

	/**
	 * How many temporary files were deleted.
	 *
	 * @var int
	 */
	private int $deleted = 0;

	/**
	 * The logger of the transcriber under test.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logger;

	/**
	 * A transcriber over a fetched body, a speech-to-text answer and a temporary folder.
	 *
	 * @param mixed       $body     What the recording fetch returns.
	 * @param string|null $text     The task's output text; null makes the task fail.
	 * @param bool        $writable Whether the temporary folder hands back a file.
	 * @param bool        $failGet  Whether the fetch throws.
	 *
	 * @return CallAudioTranscriber
	 */
	private function transcriber(mixed $body = 'RIFF-audio', ?string $text = '  hallo  ', bool $writable = true, bool $failGet = false): CallAudioTranscriber {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		if ($failGet === true) {
			$client->method('get')->willThrowException(new RuntimeException('unreachable'));
		} else {
			$client->method('get')->willReturn($response);
		}

		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(7);
		$file->method('delete')->willReturnCallback(function (): void {
			$this->deleted++;
		});
		$folder = $this->createMock(Folder::class);
		$folder->method('newFile')->willReturnCallback(function (string $name, $content) use ($file, $writable) {
			$this->written[] = [$name, $content];
			return ($writable === true) ? $file : null;
		});
		$root = $this->createMock(IRootFolder::class);
		$root->method('getAppDataDirectoryName')->willReturn('appdata_x');
		$root->method('get')->willThrowException(new NotFoundException());
		$root->method('newFolder')->willReturnCallback(
			function (string $path) use ($folder) {
				$this->assertSame('appdata_x/pipelinq/call-transcription', $path);

				return $folder;
			}
		);

		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willReturn(['core:audio2text']);
		$manager->method('runTask')->willReturnCallback(function (Task $task) use ($text): Task {
			if ($text === null) {
				$task->setStatus(Task::STATUS_FAILED);
				return $task;
			}

			$task->setStatus(Task::STATUS_SUCCESSFUL);
			$task->setOutput(['output' => $text]);
			return $task;
		});

		$this->logger = $this->createMock(LoggerInterface::class);

		return new CallAudioTranscriber($clients, $root, $manager, $this->logger);
	}//end transcriber()

	/**
	 * The transcript is trimmed, the audio was written under a safe name and then deleted.
	 *
	 * @return void
	 */
	public function testTheTranscriptIsReturnedAndTheAudioDeleted(): void {
		$this->assertSame('hallo', $this->transcriber()->transcribeRecording('https://rec/1', ['id' => 'cm 1/../x']));

		$this->assertSame('RIFF-audio', $this->written[0][1]);
		$this->assertMatchesRegularExpression('/^cm1x-[0-9a-f]{12}\.audio$/', $this->written[0][0]);
		$this->assertSame(1, $this->deleted);
	}//end testTheTranscriptIsReturnedAndTheAudioDeleted()

	/**
	 * A streamed body is read to the end before it is written.
	 *
	 * @return void
	 */
	public function testAStreamedBodyIsReadFirst(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'streamed');
		rewind($stream);

		$this->assertSame('hallo', $this->transcriber(body: $stream)->transcribeRecording('https://rec/1', ['id' => 'a']));
		$this->assertSame('streamed', $this->written[0][1]);
	}//end testAStreamedBodyIsReadFirst()

	/**
	 * A failed task gives null, logs a warning and still deletes the audio.
	 *
	 * @return void
	 */
	public function testAFailedTaskIsNullAndLoggedAndTheAudioDeleted(): void {
		$transcriber = $this->transcriber(text: null);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('not transcribed'));

		$this->assertNull($transcriber->transcribeRecording('https://rec/1', ['id' => 'a']));
		$this->assertSame(1, $this->deleted);
	}//end testAFailedTaskIsNullAndLoggedAndTheAudioDeleted()

	/**
	 * A recording that cannot be fetched gives null and leaves nothing to delete.
	 *
	 * @return void
	 */
	public function testAnUnreachableRecordingIsNullWithNothingToDelete(): void {
		$transcriber = $this->transcriber(failGet: true);
		$this->logger->expects($this->once())->method('warning');

		$this->assertNull($transcriber->transcribeRecording('https://rec/1', []));
		$this->assertSame([], $this->written);
		$this->assertSame(0, $this->deleted);
	}//end testAnUnreachableRecordingIsNullWithNothingToDelete()

	/**
	 * A temporary file that is not a file is a failure.
	 *
	 * @return void
	 */
	public function testATemporaryFileThatCannotBeCreatedIsNull(): void {
		$this->assertNull($this->transcriber(writable: false)->transcribeRecording('https://rec/1', ['id' => 'a']));
		$this->assertSame(0, $this->deleted);
	}//end testATemporaryFileThatCannotBeCreatedIsNull()

	/**
	 * Availability follows the installed task types.
	 *
	 * @return void
	 */
	public function testItIsAvailableWhenTheSpeechToTextTypeIsInstalled(): void {
		$this->assertTrue($this->transcriber()->isAvailable());
	}//end testItIsAvailableWhenTheSpeechToTextTypeIsInstalled()
}//end class
