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

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TicketStatusChangesListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A ticket records each status it takes, with the moment and nothing else.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Listener\TicketStatusChangesListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketSaveListener::class)]
class TicketStatusChangesListenerTest extends TestCase {

	/**
	 * 2026-12-15T10:00:00+00:00.
	 *
	 * @var int
	 */
	private const NOW = 1797328800;

	/**
	 * The listener over ticket schema "40" at a fixed moment.
	 *
	 * @return TicketStatusChangesListener
	 */
	private function listener(): TicketStatusChangesListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		return new TicketStatusChangesListener($config, $time);
	}//end listener()

	/**
	 * An entity of the given schema and data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A new ticket starts its history with its first status, beside an earlier hook's change.
	 *
	 * @return void
	 */
	public function testANewTicketRecordsItsFirstStatus(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['ticketType' => 'request', 'status' => 'new']));
		$event->setModifiedData(['reference' => 'PQ-2026-0001']);

		$this->listener()->handle($event);

		$this->assertSame(
			['reference' => 'PQ-2026-0001', 'statusChanges' => [['status' => 'new', 'at' => '2026-12-15T10:00:00+00:00']]],
			$event->getModifiedData()
		);
	}//end testANewTicketRecordsItsFirstStatus()

	/**
	 * A status change appends one entry to what is stored, with no actor in it.
	 *
	 * @return void
	 */
	public function testAChangedStatusAppendsOnce(): void {
		$stored = ['status' => 'new', 'assignee' => 'bram', 'statusChanges' => [['status' => 'new', 'at' => '2026-12-14T09:00:00+00:00']]];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['status' => 'in_progress'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(
			['statusChanges' => [
				['status' => 'new', 'at' => '2026-12-14T09:00:00+00:00'],
				['status' => 'in_progress', 'at' => '2026-12-15T10:00:00+00:00'],
			]],
			$event->getModifiedData()
		);
	}//end testAChangedStatusAppendsOnce()

	/**
	 * A status an earlier hook set (a lifecycle transition) is the one recorded.
	 *
	 * @return void
	 */
	public function testAStatusAnEarlierHookSetCounts(): void {
		$stored = ['status' => 'in_progress', 'statusChanges' => [['status' => 'in_progress', 'at' => '2026-12-14T09:00:00+00:00']]];
		$event  = new ObjectUpdatingEvent($this->entity('40', $stored), $this->entity('40', $stored));
		$event->setModifiedData(['status' => 'resolved']);

		$this->listener()->handle($event);

		$this->assertSame('resolved', $event->getModifiedData()['statusChanges'][1]['status']);
		$this->assertSame('resolved', $event->getModifiedData()['status']);
	}//end testAStatusAnEarlierHookSetCounts()

	/**
	 * An unchanged status, a ticket without status, another schema and another event add nothing.
	 *
	 * @return void
	 */
	public function testNothingIsAddedWhenTheStatusDidNotChange(): void {
		$stored = ['status' => 'new', 'statusChanges' => [['status' => 'new', 'at' => '2026-12-14T09:00:00+00:00']]];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('41', ['status' => 'new'])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingIsAddedWhenTheStatusDidNotChange()

	/**
	 * A stored history that is not a list of entries is rebuilt from the well-formed ones.
	 *
	 * @return void
	 */
	public function testAMalformedHistoryKeepsOnlyWellFormedEntries(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new', 'statusChanges' => ['x', ['status' => '']]]));

		$this->listener()->handle($event);

		$this->assertSame([['status' => 'new', 'at' => '2026-12-15T10:00:00+00:00']], $event->getModifiedData()['statusChanges']);
	}//end testAMalformedHistoryKeepsOnlyWellFormedEntries()
}//end class
