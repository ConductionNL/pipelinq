<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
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

namespace OCA\Pipelinq\Tests\Unit\Repair;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Repair\Support\TicketBackfillStep;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The shared run and save skeleton of the ticket backfill repair steps.
 *
 * @spec exclude shared plumbing of the repair steps that extend it, no spec surface of its own.
 */
#[CoversClass(TicketBackfillStep::class)]
class TicketBackfillStepTest extends TestCase {

	/**
	 * A step over the given tickets that records its saves.
	 *
	 * @param TicketServiceInterface $service The ticket service.
	 * @param LoggerInterface        $logger  The logger.
	 * @param array                  $rows    The tickets it walks.
	 *
	 * @return object
	 */
	private function step(TicketServiceInterface $service, LoggerInterface $logger, array $rows = []): object {
		return new class($service, $this->createStub(IGroupManager::class), $logger, $rows) extends TicketBackfillStep {

			/**
			 * Saved [uuid, row] pairs.
			 *
			 * @var array
			 */
			public array $saves = [];

			/**
			 * Test double method.
			 *
			 * @param mixed $s Value.
			 * @param mixed $g Value.
			 * @param mixed $l Value.
			 * @param array $rows Value.
			 *
			 * @return mixed
			 */
			public function __construct(TicketServiceInterface $s, IGroupManager $g, LoggerInterface $l, private array $rows) {
				parent::__construct(ticketService: $s, groupManager: $g, logger: $l);
			}

			/**
			 * Test double method.
			 *
			 * @return mixed
			 */
			public function getName(): string {
				return 'test';
			}

			/**
			 * Test double method.
			 *
			 * @param mixed $output Value.
			 *
			 * @return mixed
			 */
			public function run(IOutput $output): void {
				$this->backfillTickets(
					output: $output,
					skipNotice: 'skipped',
					tally: ['a' => 0, 'b' => 0],
					backfill: static fn (array $row): string => ($row['kind'] ?? 'a'),
					summary: static fn (array $t): string => sprintf('a=%d b=%d', $t['a'], $t['b'])
				);
			}

			/**
			 * Test double method.
			 *
			 * @param mixed $visit Value.
			 *
			 * @return mixed
			 */
			protected function eachTicket(callable $visit): void {
				foreach ($this->rows as $row) {
					$visit($row);
				}
			}

			/**
			 * Test double method.
			 *
			 * @param mixed $row Value.
			 * @param mixed $uuid Value.
			 *
			 * @return mixed
			 */
			protected function saveTicket(array $row, string $uuid): void {
				if ($uuid === 'boom') {
					throw new RuntimeException('no');
				}

				$this->saves[] = [$uuid, $row];
			}

			/**
			 * Test double method.
			 *
			 * @param mixed $row Value.
			 *
			 * @return mixed
			 */
			public function uuid(array $row): string {
				return $this->ticketUuid(row: $row);
			}

			/**
			 * Test double method.
			 *
			 * @param mixed $uuid Value.
			 * @param mixed $prepare Value.
			 *
			 * @return mixed
			 */
			public function trySave(string $uuid, callable $prepare): bool {
				return $this->trySaveTicket(uuid: $uuid, label: 'Step', prepare: $prepare);
			}
		};
	}//end step()

	/**
	 * An unconfigured ticket surface says so and walks nothing.
	 *
	 * @return void
	 */
	public function testUnconfiguredSurfaceIsSkipped(): void {
		$service = $this->createStub(TicketServiceInterface::class);
		$service->method('isConfigured')->willReturn(false);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('skipped');

		$this->step($service, $this->createStub(LoggerInterface::class), [['kind' => 'a']])->run($output);
	}//end testUnconfiguredSurfaceIsSkipped()

	/**
	 * Each ticket's outcome is tallied and the summary line is built from the tally.
	 *
	 * @return void
	 */
	public function testOutcomesAreTalliedIntoTheSummary(): void {
		$service = $this->createStub(TicketServiceInterface::class);
		$service->method('isConfigured')->willReturn(true);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('a=1 b=2');

		$this->step($service, $this->createStub(LoggerInterface::class), [['kind' => 'b'], ['kind' => 'a'], ['kind' => 'b']])->run($output);
	}//end testOutcomesAreTalliedIntoTheSummary()

	/**
	 * The uuid is the id, else the uuid, else empty.
	 *
	 * @return void
	 */
	public function testTicketUuidPrefersIdThenUuid(): void {
		$step = $this->step($this->createStub(TicketServiceInterface::class), $this->createStub(LoggerInterface::class));

		$this->assertSame('i', $step->uuid(['id' => 'i', 'uuid' => 'u']));
		$this->assertSame('u', $step->uuid(['uuid' => 'u']));
		$this->assertSame('', $step->uuid([]));
	}//end testTicketUuidPrefersIdThenUuid()

	/**
	 * A prepared row is saved; a failure while preparing or saving is logged and reported as false.
	 *
	 * @return void
	 */
	public function testTrySaveTicketSavesOrLogsTheFailure(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error')->with(
			'Step: failed to save ticket',
			$this->callback(static fn (array $ctx): bool => isset($ctx['uuid'], $ctx['exception']))
		);
		$step = $this->step($this->createStub(TicketServiceInterface::class), $logger);

		$this->assertTrue($step->trySave('x', static fn (): array => ['v' => 1]));
		$this->assertSame([['x', ['v' => 1]]], $step->saves);
		$this->assertFalse($step->trySave('boom', static fn (): array => ['v' => 2]));
		$this->assertFalse($step->trySave('y', static function (): array {
			throw new RuntimeException('prepare failed');
		}));
	}//end testTrySaveTicketSavesOrLogsTheFailure()
}//end class
