<?php

/**
 * Unit tests for DrainMdmSyncQueue.
 *
 * Verifies the one-time drain of in-flight `syncQueueItem` rows through
 * OpenRegister's WebhookService: non-terminal rows dispatched exactly once and
 * marked terminal, terminal rows skipped, idempotent re-run (zero dispatches),
 * failed hand-offs left non-terminal, and an OR-absent / no-schema no-op
 * (REQ-MDM-014).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Repair\DrainMdmSyncQueue;
use OCA\Pipelinq\Tests\Unit\Service\Mdm\InMemoryMdmObjectRepository;
use OCP\EventDispatcher\Event;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../Service/Mdm/InMemoryMdmObjectRepository.php';

/**
 * Tests for DrainMdmSyncQueue.
 */
final class DrainMdmSyncQueueTest extends TestCase {
	/**
	 * The in-memory repository.
	 *
	 * @var InMemoryMdmObjectRepository
	 */
	private InMemoryMdmObjectRepository $repo;

	/**
	 * Records every WebhookService::dispatchEvent payload.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $dispatched = [];

	/**
	 * Set up an empty repo and dispatch sink.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repo = new InMemoryMdmObjectRepository();
		$this->dispatched = [];
	}//end setUp()

	/**
	 * Build the repair step against a WebhookService that either records
	 * dispatches or throws on a matching target (to test failure handling).
	 *
	 * @param string|null $failTarget A targetSystem whose dispatch throws, or null.
	 *
	 * @return DrainMdmSyncQueue The repair step.
	 */
	private function buildStep(?string $failTarget = null): DrainMdmSyncQueue {
		$sink = &$this->dispatched;
		$webhook = new class($sink, $failTarget) extends WebhookService {
			/**
			 * @param array<int, array<string, mixed>> $sink Reference to the record sink.
			 * @param string|null $failTarget A target that throws, or null.
			 */
			public function __construct(
				private array &$sink,
				private ?string $failTarget,
			) {
			}

			/**
			 * Record the dispatch, or throw for the configured failing target.
			 *
			 * @param string|Event|null $eventName The event name (an Event here is the published positional form).
			 * @param array<string, mixed>|string|null $payload The payload (the event name in the positional form).
			 * @param array<string, mixed>|null $positionalPayload The payload in the positional form.
			 * @param Event|null $_event The originating event; not read.
			 *
			 * @return void
			 */
			public function dispatchEvent(
				string|Event|null $eventName = null,
				array|string|null $payload = null,
				?array $positionalPayload = null,
				?Event $_event = null,
			): void {
				if ($eventName instanceof Event) {
					$eventName = $payload;
					$payload   = $positionalPayload;
				}

				if ($this->failTarget !== null && ($payload['targetSystem'] ?? '') === $this->failTarget) {
					throw new \RuntimeException('delivery failed');
				}

				$this->sink[] = $payload;
			}
		};

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($webhook);

		return new DrainMdmSyncQueue($this->repo, $container, new NullLogger());
	}//end buildStep()

	/**
	 * Build the repair step against an absent OpenRegister (container throws).
	 *
	 * @return DrainMdmSyncQueue The repair step.
	 */
	private function buildStepOrAbsent(): DrainMdmSyncQueue {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('OR absent'));

		return new DrainMdmSyncQueue($this->repo, $container, new NullLogger());
	}//end buildStepOrAbsent()

	/**
	 * Seed a syncQueueItem row.
	 *
	 * @param string $id The row id.
	 * @param string $status The row status.
	 * @param string $target The target system.
	 *
	 * @return void
	 */
	private function seedRow(string $id, string $status, string $target = 'shillinq'): void {
		$this->repo->seed(
			'syncQueueItem',
			$id,
			[
				'id' => $id,
				'status' => $status,
				'targetSystem' => $target,
				'changeType' => 'merge',
				'masterEntity' => 'm-' . $id,
				'payload' => ['k' => $id],
			]
		);
	}//end seedRow()

	/**
	 * Pending rows are drained once; the already-delivered row is skipped.
	 *
	 * @return void
	 */
	public function testPendingRowsDrainedOnceDeliveredSkipped(): void {
		$this->seedRow('a', 'queued');
		$this->seedRow('b', 'failed');
		$this->seedRow('c', 'sending');
		$this->seedRow('d', 'acknowledged');

		$this->buildStep()->run($this->createStub(IOutput::class));

		// Exactly three dispatches (a, b, c); the acknowledged row d is skipped.
		$this->assertCount(3, $this->dispatched);

		foreach (['a', 'b', 'c'] as $id) {
			$row = $this->repo->find('syncQueueItem', $id);
			$this->assertSame('sent', $row['status']);
			$this->assertStringStartsWith('drained:', (string)$row['acknowledgmentReference']);
		}

		$this->assertSame('acknowledged', $this->repo->find('syncQueueItem', 'd')['status']);
	}//end testPendingRowsDrainedOnceDeliveredSkipped()

	/**
	 * A second run dispatches nothing (idempotent).
	 *
	 * @return void
	 */
	public function testIdempotentRerun(): void {
		$this->seedRow('a', 'queued');
		$this->seedRow('b', 'queued');

		$this->buildStep()->run($this->createStub(IOutput::class));
		$this->assertCount(2, $this->dispatched);

		// Reset the sink and run again — everything is now terminal (`sent`).
		$this->dispatched = [];
		$this->buildStep()->run($this->createStub(IOutput::class));
		$this->assertCount(0, $this->dispatched);
	}//end testIdempotentRerun()

	/**
	 * A failed hand-off leaves its row non-terminal; a re-run retries only it.
	 *
	 * @return void
	 */
	public function testFailedHandOffStaysPending(): void {
		$this->seedRow('a', 'queued', 'shillinq');
		$this->seedRow('b', 'queued', 'procest');

		// Dispatch to procest throws.
		$this->buildStep(failTarget: 'procest')->run($this->createStub(IOutput::class));

		$this->assertSame('sent', $this->repo->find('syncQueueItem', 'a')['status']);
		$this->assertSame('queued', $this->repo->find('syncQueueItem', 'b')['status']);

		// Re-run without the injected failure: only b (still queued) is retried.
		$this->dispatched = [];
		$this->buildStep()->run($this->createStub(IOutput::class));
		$this->assertCount(1, $this->dispatched);
		$this->assertSame('procest', $this->dispatched[0]['targetSystem']);
		$this->assertSame('sent', $this->repo->find('syncQueueItem', 'b')['status']);
	}//end testFailedHandOffStaysPending()

	/**
	 * OpenRegister absent: rows are left untouched (no dispatch, no throw).
	 *
	 * @return void
	 */
	public function testOrAbsentLeavesRowsInPlace(): void {
		$this->seedRow('a', 'queued');

		$this->buildStepOrAbsent()->run($this->createStub(IOutput::class));

		$this->assertCount(0, $this->dispatched);
		$this->assertSame('queued', $this->repo->find('syncQueueItem', 'a')['status']);
	}//end testOrAbsentLeavesRowsInPlace()

	/**
	 * An empty queue is a clean no-op.
	 *
	 * @return void
	 */
	public function testEmptyQueueNoOp(): void {
		$this->buildStep()->run($this->createStub(IOutput::class));
		$this->assertCount(0, $this->dispatched);
	}//end testEmptyQueueNoOp()

	/**
	 * A recording output.
	 *
	 * @param \ArrayObject<int, array<int, string>> $lines The lines written.
	 *
	 * @return IOutput
	 */
	private function recordingOutput(\ArrayObject $lines): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use ($lines): void {
			$lines[] = ['info', $message];
		});
		$output->method('warning')->willReturnCallback(static function (string $message) use ($lines): void {
			$lines[] = ['warning', $message];
		});
		return $output;
	}//end recordingOutput()

	/**
	 * The run reports its counts on the output and in the log, logs each
	 * failed hand-off with its row and target, and warns about the rows left.
	 *
	 * @return void
	 */
	public function testSummaryAndFailureLines(): void {
		$this->seedRow('a', 'queued');
		$this->seedRow('b', 'acknowledged');
		$this->seedRow('c', 'sending', 'erp');
		$lines = new \ArrayObject();
		$logged = new \ArrayObject();
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(static function (string $message, array $context = []) use ($logged, $level): void {
				$logged[] = [$level, $message, $context];
			});
		}

		$step = $this->buildStep(failTarget: 'erp');
		$container = (new \ReflectionProperty($step, 'container'))->getValue($step);
		(new DrainMdmSyncQueue($this->repo, $container, $logger))->run($this->recordingOutput(lines: $lines));

		$summary = 'Pipelinq MDM sync-queue drain: 1 drained, 1 skipped (terminal), 1 failed (left non-terminal).';
		$this->assertSame(
			[['info', $summary], ['warning', 'Pipelinq MDM sync-queue drain: 1 row(s) could not be handed off — they remain for the next run.']],
			$lines->getArrayCopy()
		);
		$this->assertSame(
			[
				['error', 'Pipelinq MDM sync-queue drain: hand-off failed; row left in place', ['item' => 'c', 'target' => 'erp', 'exception' => 'delivery failed']],
				['info', $summary, []],
			],
			$logged->getArrayCopy()
		);
		$this->assertSame([['targetSystem' => 'shillinq', 'changeType' => 'merge', 'masterEntity' => 'm-a', 'payload' => ['k' => 'a']]], $this->dispatched);
	}//end testSummaryAndFailureLines()

	/**
	 * Without the queue schema, an empty queue or OpenRegister's webhook
	 * service, the run says so and changes nothing.
	 *
	 * @return void
	 */
	public function testNothingToDrainLines(): void {
		$lines = new \ArrayObject();
		$this->buildStep()->run($this->recordingOutput(lines: $lines));
		$this->assertSame([['info', 'Pipelinq MDM sync-queue drain: queue is empty, nothing to drain.']], $lines->getArrayCopy());

		$this->seedRow('a', 'queued');
		$lines = new \ArrayObject();
		$this->buildStepOrAbsent()->run($this->recordingOutput(lines: $lines));
		$this->assertSame([['warning', 'Pipelinq MDM sync-queue drain: OpenRegister WebhookService unavailable — rows left in place for a later run.']], $lines->getArrayCopy());

		$repo = $this->createMock(\OCA\Pipelinq\Service\Mdm\MdmObjectRepository::class);
		$repo->method('findAll')->willThrowException(new \RuntimeException('no such schema'));
		$lines = new \ArrayObject();
		(new DrainMdmSyncQueue($repo, $this->createStub(ContainerInterface::class), new NullLogger()))->run($this->recordingOutput(lines: $lines));
		$this->assertSame([['info', 'Pipelinq MDM sync-queue drain: no queue schema present, nothing to drain (no such schema).']], $lines->getArrayCopy());
	}//end testNothingToDrainLines()

	/**
	 * The repair step names what it does.
	 *
	 * @covers \OCA\Pipelinq\Repair\DrainMdmSyncQueue
	 *
	 * @return void
	 */
	public function testNameSaysWhatIsDrained(): void {
		$this->assertSame(
			'Drain in-flight Pipelinq MDM sync-queue rows through OpenRegister WebhookService (retire-mdm-sync-queue)',
			$this->buildStepOrAbsent()->getName()
		);
	}//end testNameSaysWhatIsDrained()

	/**
	 * A row without an id is dispatched and saved as sent under a fresh id, not under ''.
	 *
	 * @covers \OCA\Pipelinq\Repair\DrainMdmSyncQueue
	 *
	 * @return void
	 */
	public function testARowWithoutAnIdIsSavedUnderAFreshId(): void {
		$this->repo->store['syncQueueItem']['k'] = ['status' => 'queued', 'targetSystem' => 'shillinq', 'changeType' => 'merge'];

		$this->buildStep()->run($this->createStub(IOutput::class));

		$this->assertCount(1, $this->dispatched);
		$this->assertArrayNotHasKey('', $this->repo->store['syncQueueItem']);
		$this->assertSame('sent', $this->repo->store['syncQueueItem']['uuid-0001']['status']);
	}//end testARowWithoutAnIdIsSavedUnderAFreshId()
}//end class
