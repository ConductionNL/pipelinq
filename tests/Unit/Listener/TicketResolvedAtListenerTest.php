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
use OCA\Pipelinq\Listener\TicketResolvedAtListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A ticket records when it was resolved, once, with no actor.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-it-was-resolved
 */
#[CoversClass(\OCA\Pipelinq\Listener\TicketResolvedAtListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketSaveListener::class)]
class TicketResolvedAtListenerTest extends TestCase {

	/**
	 * 2026-12-15T10:00:00+00:00.
	 *
	 * @var int
	 */
	private const NOW = 1797328800;

	/**
	 * The listener over ticket schema "40" at a fixed moment.
	 *
	 * @return TicketResolvedAtListener
	 */
	private function listener(): TicketResolvedAtListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		return new TicketResolvedAtListener($config, $time);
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
	 * Completing a request writes the moment of the save.
	 *
	 * @return void
	 */
	public function testACompletedTicketRecordsTheMoment(): void {
		$stored = ['ticketType' => 'request', 'status' => 'in_progress', 'assignee' => 'bram'];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['status' => 'completed'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(['resolvedAt' => '2026-12-15T10:00:00+00:00'], $event->getModifiedData());
	}//end testACompletedTicketRecordsTheMoment()

	/**
	 * A status a lifecycle transition set earlier in the save counts too.
	 *
	 * @return void
	 */
	public function testAResolvedStatusAnEarlierHookSetCounts(): void {
		$stored = ['ticketType' => 'complaint', 'status' => 'in_progress'];
		$event  = new ObjectUpdatingEvent($this->entity('40', $stored), $this->entity('40', $stored));
		$event->setModifiedData(['status' => 'resolved']);

		$this->listener()->handle($event);

		$this->assertSame(['status' => 'resolved', 'resolvedAt' => '2026-12-15T10:00:00+00:00'], $event->getModifiedData());
	}//end testAResolvedStatusAnEarlierHookSetCounts()

	/**
	 * A moment already stored stays, so a later save never moves it.
	 *
	 * @return void
	 */
	public function testAStoredMomentIsKept(): void {
		$stored = ['status' => 'completed', 'title' => 'Oud', 'resolvedAt' => '2026-12-14T09:00:00+00:00'];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame([], (array) $event->getModifiedData());
	}//end testAStoredMomentIsKept()

	/**
	 * An open ticket, a ticket of another schema and a new ticket that is not resolved get nothing.
	 *
	 * @return void
	 */
	public function testAnOpenOrForeignTicketGetsNothing(): void {
		$open = new ObjectUpdatingEvent($this->entity('40', ['status' => 'in_progress']), $this->entity('40', ['status' => 'new']));
		$this->listener()->handle($open);
		$this->assertSame([], (array) $open->getModifiedData());

		$foreign = new ObjectUpdatingEvent($this->entity('41', ['status' => 'completed']), $this->entity('41', ['status' => 'in_progress']));
		$this->listener()->handle($foreign);
		$this->assertSame([], (array) $foreign->getModifiedData());

		$created = new ObjectCreatingEvent($this->entity('40', ['status' => 'new']));
		$this->listener()->handle($created);
		$this->assertSame([], (array) $created->getModifiedData());
	}//end testAnOpenOrForeignTicketGetsNothing()
}//end class
