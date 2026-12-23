<?php

/**
 * Unit tests for CallTranscriptionService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\BackgroundJob\CallTranscriptionJob;
use OCA\Pipelinq\Service\CallTranscriptionService;
use OCA\Pipelinq\Service\TicketService;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\AudioToText;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Transcript and summary of a recorded contact moment.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class CallTranscriptionServiceTest extends TestCase {

	/**
	 * Every merge() written, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $writes = [];

	/**
	 * How often the temporary recording was deleted.
	 *
	 * @var int
	 */
	private int $deleted = 0;

	/**
	 * Whether a temporary recording was created.
	 *
	 * @var bool
	 */
	private bool $created = false;

	/**
	 * The task handed to scheduleTask(), if any.
	 *
	 * @var Task|null
	 */
	private ?Task $scheduled = null;

	/**
	 * Build the service around one stored contact moment.
	 *
	 * @param array<string, mixed> $ticket       The stored contact moment.
	 * @param bool                 $provider     Whether a speech-to-text provider is installed.
	 * @param bool                 $enabled      The admin switch.
	 * @param object|null          $hermiq       Hermiq's provider factory, or null when absent.
	 * @param bool                 $downloadFail Whether fetching the recording throws.
	 * @param bool                 $scheduleFail Whether scheduleTask() throws.
	 * @param IJobList|null        $jobList      Optional job list double.
	 *
	 * @return CallTranscriptionService
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
	 */
	private function service(
		array $ticket=[],
		bool $provider=true,
		bool $enabled=true,
		?object $hermiq=null,
		bool $downloadFail=false,
		bool $scheduleFail=false,
		?IJobList $jobList=null,
	): CallTranscriptionService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				CallTranscriptionService::ENABLED_KEY => $enabled ? 'true' : 'false',
				default => $default,
			}
		);

		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($ticket);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);

		$tickets = $this->createMock(TicketService::class);
		$tickets->method('getObjectService')->willReturn($objects);
		$tickets->method('merge')->willReturnCallback(
			function (string $uuid, array $fields, bool $asSystem=false): object {
				$this->writes[] = ['uuid' => $uuid, 'asSystem' => $asSystem] + $fields;
				return new \stdClass();
			}
		);

		$taskManager = $this->createMock(ITaskProcessingManager::class);
		$taskManager->method('getAvailableTaskTypes')->willReturn($provider ? [AudioToText::ID => []] : []);
		$taskManager->method('scheduleTask')->willReturnCallback(
			function (Task $task) use ($scheduleFail): void {
				if ($scheduleFail === true) {
					throw new RuntimeException('no provider answered');
				}

				$this->scheduled = $task;
			}
		);

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('RIFF-audio');
		$client = $this->createMock(IClient::class);
		if ($downloadFail === true) {
			$client->method('get')->willThrowException(new RuntimeException('connection refused'));
		} else {
			$client->method('get')->willReturn($response);
		}

		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$container = $this->createMock(ContainerInterface::class);
		if ($hermiq === null) {
			$container->method('get')->willThrowException(new RuntimeException('hermiq is not installed'));
		} else {
			$container->method('get')->willReturn($hermiq);
		}

		return new CallTranscriptionService(
			$appConfig,
			($jobList ?? $this->createMock(IJobList::class)),
			$tickets,
			$taskManager,
			$clients,
			$this->rootFolder(),
			$container,
			new NullLogger(),
		);
	}//end service()

	/**
	 * A file tree whose temporary recording counts its own creation and deletion.
	 *
	 * @return IRootFolder
	 */
	private function rootFolder(): IRootFolder {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('delete')->willReturnCallback(
			function (): void {
				$this->deleted++;
			}
		);

		$temp = $this->createMock(Folder::class);
		$temp->method('newFile')->willReturnCallback(
			function () use ($file): File {
				$this->created = true;
				return $file;
			}
		);

		$home = $this->createMock(Folder::class);
		$home->method('nodeExists')->willReturn(false);
		$home->method('newFolder')->willReturn($temp);
		$home->method('getFirstNodeById')->willReturnCallback(
			static fn (int $id): ?File => ($id === 42 ? $file : null)
		);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getParent')->willReturn($home);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);
		return $root;
	}//end rootFolder()

	/**
	 * A recorded contact moment handled by Pieter.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private function recorded(array $overrides=[]): array {
		return array_merge(
			[
				'ticketType' => 'interaction',
				'direction' => 'inbound',
				'assignee' => 'pieter',
				'recording_url' => 'https://pbx.example/rec/9.wav',
				'recording_retention_expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400),
			],
			$overrides
		);
	}//end recorded()

	/**
	 * A finished task as the task manager hands it to the listener.
	 *
	 * @param int                       $status   A Task::STATUS_* constant.
	 * @param array<string, mixed>|null $output   The task output.
	 * @param string                    $customId The customId.
	 *
	 * @return Task
	 */
	private function finished(int $status, ?array $output, string $customId='pipelinq-call-transcript:cm-1:42'): Task {
		$task = new Task(AudioToText::ID, ['input' => 42], 'pipelinq', 'pieter', $customId);
		$task->setStatus($status);
		$task->setOutput($output);
		return $task;
	}//end finished()

	/**
	 * A hermiq provider factory that answers with a fixed text.
	 *
	 * @param string $answer What it answers.
	 *
	 * @return object
	 */
	private function hermiq(string $answer): object {
		return new class($answer) {
			/**
			 * Constructor.
			 *
			 * @param string $answer The fixed answer.
			 */
			public function __construct(private string $answer) {
			}//end __construct()

			/**
			 * The fixed answer.
			 *
			 * @return string
			 */
			public function generateText(): string {
				return $this->answer;
			}//end generateText()
		};
	}//end hermiq()

	/**
	 * Off by default: no job is queued.
	 *
	 * @return void
	 */
	public function testQueueDoesNothingWhileSwitchedOff(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		$this->assertFalse($this->service(enabled: false, jobList: $jobs)->queue('cm-1'));
	}//end testQueueDoesNothingWhileSwitchedOff()

	/**
	 * Switched on: the job is queued for the contact moment.
	 *
	 * @return void
	 */
	public function testQueueAddsTheJobWhenSwitchedOn(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(CallTranscriptionJob::class, ['ticketId' => 'cm-1']);

		$this->assertTrue($this->service(jobList: $jobs)->queue('cm-1'));
	}//end testQueueAddsTheJobWhenSwitchedOn()

	/**
	 * No speech-to-text provider: unavailable, and no audio was fetched.
	 *
	 * @return void
	 */
	public function testNoProviderIsUnavailable(): void {
		$status = $this->service(ticket: $this->recorded(), provider: false)->start('cm-1');

		$this->assertSame('unavailable', $status);
		$this->assertSame('no-provider', $this->writes[0]['transcriptStatusReason']);
		$this->assertTrue($this->writes[0]['asSystem']);
		$this->assertFalse($this->created);
	}//end testNoProviderIsUnavailable()

	/**
	 * A recording past its retention is not fetched.
	 *
	 * @return void
	 */
	public function testExpiredRecordingIsUnavailable(): void {
		$ticket = $this->recorded(['recording_retention_expires_at' => '2020-01-01T00:00:00Z']);

		$this->assertSame('unavailable', $this->service(ticket: $ticket)->start('cm-1'));
		$this->assertSame('recording-expired', $this->writes[0]['transcriptStatusReason']);
		$this->assertFalse($this->created);
	}//end testExpiredRecordingIsUnavailable()

	/**
	 * Without an agent there is no user whose file the task may read.
	 *
	 * @return void
	 */
	public function testNoAgentIsUnavailable(): void {
		$this->assertSame('unavailable', $this->service(ticket: $this->recorded(['assignee' => '']))->start('cm-1'));
		$this->assertSame('no-agent', $this->writes[0]['transcriptStatusReason']);
	}//end testNoAgentIsUnavailable()

	/**
	 * A recording that cannot be fetched fails, and leaves no file.
	 *
	 * @return void
	 */
	public function testDownloadFailureFails(): void {
		$status = $this->service(ticket: $this->recorded(), downloadFail: true)->start('cm-1');

		$this->assertSame('failed', $status);
		$this->assertSame('download-failed', $this->writes[0]['transcriptStatusReason']);
		$this->assertFalse($this->created);
	}//end testDownloadFailureFails()

	/**
	 * A task that cannot be scheduled fails, and the fetched audio is deleted.
	 *
	 * @return void
	 */
	public function testScheduleFailureDeletesTheRecording(): void {
		$status = $this->service(ticket: $this->recorded(), scheduleFail: true)->start('cm-1');

		$this->assertSame('failed', $status);
		$this->assertSame('task-failed', $this->writes[0]['transcriptStatusReason']);
		$this->assertTrue($this->created);
		$this->assertSame(1, $this->deleted);
	}//end testScheduleFailureDeletesTheRecording()

	/**
	 * A scheduled task names the file and the contact moment, and the file
	 * stays until the task is finished.
	 *
	 * @return void
	 */
	public function testScheduledTaskIsPending(): void {
		$status = $this->service(ticket: $this->recorded())->start('cm-1');

		$this->assertSame('pending', $status);
		$this->assertNull($this->writes[0]['transcriptStatusReason']);
		$this->assertNotNull($this->scheduled);
		$this->assertSame(AudioToText::ID, $this->scheduled->getTaskTypeId());
		$this->assertSame(['input' => 42], $this->scheduled->getInput());
		$this->assertSame('pieter', $this->scheduled->getUserId());
		$this->assertSame('pipelinq-call-transcript:cm-1:42', $this->scheduled->getCustomId());
		$this->assertSame(0, $this->deleted);
	}//end testScheduledTaskIsPending()

	/**
	 * A finished task writes transcript and summary and deletes the audio.
	 *
	 * @return void
	 */
	public function testSuccessfulTaskWritesTranscriptAndSummary(): void {
		$service = $this->service(hermiq: $this->hermiq('He asked for a new bin pass.'));

		$status = $service->complete($this->finished(Task::STATUS_SUCCESSFUL, ['output' => ' Good morning, Zuiddrecht. ']));

		$this->assertSame('done', $status);
		$this->assertSame('Good morning, Zuiddrecht.', $this->writes[0]['transcript']);
		$this->assertSame('He asked for a new bin pass.', $this->writes[0]['callSummary']);
		$this->assertSame('done', $this->writes[0]['transcriptStatus']);
		$this->assertNull($this->writes[0]['transcriptStatusReason']);
		$this->assertSame('cm-1', $this->writes[0]['uuid']);
		$this->assertSame(1, $this->deleted);
	}//end testSuccessfulTaskWritesTranscriptAndSummary()

	/**
	 * Without hermiq the transcript is written and the summary left alone.
	 *
	 * @return void
	 */
	public function testWithoutHermiqTheSummaryStaysEmpty(): void {
		$status = $this->service()->complete($this->finished(Task::STATUS_SUCCESSFUL, ['output' => 'Hello.']));

		$this->assertSame('done', $status);
		$this->assertArrayNotHasKey('callSummary', $this->writes[0]);
		$this->assertSame(1, $this->deleted);
	}//end testWithoutHermiqTheSummaryStaysEmpty()

	/**
	 * A failed task says so and still deletes the audio.
	 *
	 * @return void
	 */
	public function testFailedTaskFailsAndDeletesTheRecording(): void {
		$status = $this->service()->complete($this->finished(Task::STATUS_FAILED, null));

		$this->assertSame('failed', $status);
		$this->assertSame('task-failed', $this->writes[0]['transcriptStatusReason']);
		$this->assertSame(1, $this->deleted);
	}//end testFailedTaskFailsAndDeletesTheRecording()

	/**
	 * Another app's task is left alone.
	 *
	 * @return void
	 */
	public function testForeignTaskIsIgnored(): void {
		$this->assertNull($this->service()->complete($this->finished(Task::STATUS_SUCCESSFUL, ['output' => 'x'], 'assistant:7')));
		$this->assertSame([], $this->writes);
		$this->assertSame(0, $this->deleted);
	}//end testForeignTaskIsIgnored()

	/**
	 * An empty transcript is not sent to hermiq.
	 *
	 * @return void
	 */
	public function testEmptyTranscriptIsNotSummarised(): void {
		$this->assertSame('', $this->service(hermiq: $this->hermiq('made up'))->summarise('', 'pieter'));
	}//end testEmptyTranscriptIsNotSummarised()
}//end class
