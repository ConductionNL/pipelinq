<?php

/**
 * CtiService::attachRecording() queues the transcript behind the admin switch.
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

use OCA\Pipelinq\BackgroundJob\CallTranscriptionJob;
use OCA\Pipelinq\Service\CallTranscriptionService;
use OCA\Pipelinq\Service\Cti\AdapterRegistry;
use OCA\Pipelinq\Service\CtiContactMatcher;
use OCA\Pipelinq\Service\CtiDispositionService;
use OCA\Pipelinq\Service\CtiService;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCA\Pipelinq\Service\TicketService;
use OCP\BackgroundJob\IJobList;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The recording write and the transcription queue.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CtiRecordingTranscriptionTest extends TestCase {

	/**
	 * A real CtiService over a real CallTranscriptionService.
	 *
	 * @param bool     $enabled    The admin switch.
	 * @param bool     $writeFails Whether the ticket write throws.
	 * @param IJobList $jobs       The job list double.
	 * @param array    $merged     Receives the merged fields.
	 *
	 * @return CtiService
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	private function cti(bool $enabled, bool $writeFails, IJobList $jobs, array &$merged): CtiService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				CallTranscriptionService::ENABLED_KEY => $enabled ? 'true' : 'false',
				default => $default,
			}
		);

		$tickets = $this->createMock(TicketService::class);
		$tickets->method('isConfigured')->willReturn(true);
		$tickets->expects($this->never())->method('save');
		$tickets->method('merge')->willReturnCallback(
			static function (string $uuid, array $fields) use ($writeFails, &$merged): object {
				if ($writeFails === true) {
					throw new RuntimeException('ticket not found');
				}

				$merged = ['uuid' => $uuid] + $fields;
				return new \stdClass();
			}
		);

		$transcription = new CallTranscriptionService(
			$appConfig,
			$jobs,
			$tickets,
			$this->createMock(ITaskProcessingManager::class),
			$this->createMock(IClientService::class),
			$this->createMock(IRootFolder::class),
			$this->createMock(ContainerInterface::class),
			new NullLogger(),
		);

		return new CtiService(
			$this->createMock(ContainerInterface::class),
			$appConfig,
			$this->createMock(AdapterRegistry::class),
			$this->createMock(PhoneNormaliser::class),
			$this->createMock(CtiContactMatcher::class),
			$this->createMock(CtiDispositionService::class),
			$tickets,
			new NullLogger(),
			$transcription,
		);
	}//end cti()

	/**
	 * Switched off: the recording is written onto the stored contact moment
	 * and nothing is queued.
	 *
	 * @return void
	 */
	public function testSwitchOffWritesTheRecordingOnly(): void {
		$merged = [];
		$jobs   = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		$this->assertTrue($this->cti(false, false, $jobs, $merged)->attachRecording('cm-1', 'https://pbx.example/rec/9.wav', '2027-01-01T00:00:00Z'));
		$this->assertSame('https://pbx.example/rec/9.wav', $merged['recording_url']);
		$this->assertSame('cm-1', $merged['uuid']);
	}//end testSwitchOffWritesTheRecordingOnly()

	/**
	 * Switched on: the transcription job is queued for that contact moment.
	 *
	 * @return void
	 */
	public function testSwitchOnQueuesTheTranscription(): void {
		$merged = [];
		$jobs   = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(CallTranscriptionJob::class, ['ticketId' => 'cm-1']);

		$this->assertTrue($this->cti(true, false, $jobs, $merged)->attachRecording('cm-1', 'https://pbx.example/rec/9.wav', ''));
	}//end testSwitchOnQueuesTheTranscription()

	/**
	 * A recording that was not written is not transcribed.
	 *
	 * @return void
	 */
	public function testFailedWriteQueuesNothing(): void {
		$merged = [];
		$jobs   = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		$this->assertFalse($this->cti(true, true, $jobs, $merged)->attachRecording('cm-1', 'https://pbx.example/rec/9.wav', ''));
	}//end testFailedWriteQueuesNothing()
}//end class
