<?php

/**
 * Unit tests for the ClientMergeLedger trait: a client merge moves rows forward with a ledger and moves them back from it.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the client merge listener, the merge spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Pipelinq\Kernel\Contracts\PartyReferenceMoverInterface;
use OCA\Pipelinq\Listener\MergeMove;
use OCA\Pipelinq\Service\Support\ClientMergeLedger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The ledger of the rows a client merge moved.
 */
class ClientMergeLedgerTest extends TestCase {

	/**
	 * An object entity answering the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface The entity.
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}

	/**
	 * A host of the trait that records the card follow-ups.
	 *
	 * @param PartyReferenceMoverInterface $mover   The mover.
	 * @param ObjectServiceInterface       $objects The object service.
	 * @param LoggerInterface              $logger  The logger.
	 *
	 * @return object The host with `forward`, `back`, `ledger` and `followed`.
	 */
	private function host(PartyReferenceMoverInterface $mover, ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($mover, $objects, $logger) {
			use ClientMergeLedger;

			/**
			 * @var list<bool> The reversal flag of each card follow-up.
			 */
			public array $followed = [];

			public function __construct(
				private PartyReferenceMoverInterface $mover,
				private ObjectServiceInterface $objects,
				private LoggerInterface $logger,
			) {
			}

			private function followCard(MergeMove $move, bool $reversal): void {
				$this->followed[] = $reversal;
			}

			public function forward(MergeMove $move, string $type): void {
				$this->moveForward($move, $type);
			}

			public function back(ObjectsMergedEvent $event, MergeMove $move): void {
				$this->moveBack($event, $move);
			}

			public function ledger(ObjectEntityInterface $record): array {
				return $this->mergeLedger($record);
			}
		};
	}

	/**
	 * A forward move stores the moved rows on the merged-away record, then follows the card.
	 *
	 * @return void
	 */
	public function testMoveForwardWritesTheLedger(): void {
		$moved = [['schema' => 'lead', 'uuid' => 'l1', 'property' => 'client']];
		$mover = $this->createMock(PartyReferenceMoverInterface::class);
		$mover->expects($this->once())->method('move')->with('client', 'from-1', 'into-9')->willReturn($moved);
		$patches = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch) use (&$patches) {
				$patches[] = $patch;

				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$host = $this->host($mover, $objects, $this->createMock(LoggerInterface::class));

		$host->forward(new MergeMove($this->entity([]), 'from-1', 'into-9'), 'client');

		$this->assertCount(1, $patches);
		$this->assertSame('from-1', $patches[0]->objectId);
		$this->assertSame(['mergeMovedRows' => $moved], $patches[0]->data);
		$this->assertSame([false], $host->followed);
	}

	/**
	 * A move back restores from the stored ledger, logs each skipped row, clears the ledger and follows the card back.
	 *
	 * @return void
	 */
	public function testMoveBackRestoresLogsSkippedAndClearsTheLedger(): void {
		$ledger = [['schema' => 'lead', 'uuid' => 'l1', 'property' => 'client']];
		$skipped = ['schema' => 'lead', 'uuid' => 'l2', 'property' => 'client'];
		$mover = $this->createMock(PartyReferenceMoverInterface::class);
		$mover->expects($this->once())->method('restore')->with($ledger, 'from-1', 'into-9')
			->willReturn(['restored' => [], 'skipped' => [$skipped]]);
		$patches = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch) use (&$patches) {
				$patches[] = $patch;

				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('not moved back'),
			['mergedFrom' => 'from-1', 'survivor' => 'into-9', 'operation' => 'op-7'] + $skipped
		);
		$event = $this->createMock(ObjectsMergedEvent::class);
		$event->method('getMergeOperationId')->willReturn('op-7');
		$host = $this->host($mover, $objects, $logger);

		$host->back($event, new MergeMove($this->entity(['mergeMovedRows' => $ledger]), 'from-1', 'into-9'));

		$this->assertCount(1, $patches);
		$this->assertSame(['mergeMovedRows' => null], $patches[0]->data);
		$this->assertSame([true], $host->followed);
	}

	/**
	 * The ledger of a record is its stored list, or empty when none or not a list.
	 *
	 * @return void
	 */
	public function testMergeLedgerReadsTheStoredListOrEmpty(): void {
		$host = $this->host(
			$this->createMock(PartyReferenceMoverInterface::class),
			$this->createMock(ObjectServiceInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame([['uuid' => 'l1']], $host->ledger($this->entity(['mergeMovedRows' => [['uuid' => 'l1']]])));
		$this->assertSame([], $host->ledger($this->entity([])));
		$this->assertSame([], $host->ledger($this->entity(['mergeMovedRows' => 'broken'])));
	}
}//end class
