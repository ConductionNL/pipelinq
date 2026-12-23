<?php

/**
 * Unit tests for TicketResolvedAtListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TicketResolvedAtListener;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A ticket gets the time it was answered when it reaches a closed status.
 *
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 */
class TicketResolvedAtListenerTest extends TestCase {

	/**
	 * The listener over ticket schema "40".
	 *
	 * @return TicketResolvedAtListener The listener.
	 */
	private function listener(): TicketResolvedAtListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		return new TicketResolvedAtListener($config);
	}//end listener()

	/**
	 * An entity of the given schema and data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * An update from $old to $new on the ticket schema.
	 *
	 * @param array<string, mixed> $old The stored ticket.
	 * @param array<string, mixed> $new The ticket being written.
	 *
	 * @return ObjectUpdatingEvent The event.
	 */
	private function update(array $old, array $new): ObjectUpdatingEvent {
		return new ObjectUpdatingEvent($this->entity('40', $new), $this->entity('40', $old));
	}//end update()

	/**
	 * Resolving an open ticket stamps now, and an earlier hook's change stays.
	 *
	 * @return void
	 */
	public function testClosingAnOpenTicketStampsNow(): void {
		$event = $this->update(['status' => 'in_progress'], ['status' => 'resolved']);
		$event->setModifiedData(['reference' => 'PQ-2026-0001']);

		$this->listener()->handle($event);

		$data = $event->getModifiedData();
		self::assertSame('PQ-2026-0001', $data['reference']);
		self::assertEqualsWithDelta(time(), strtotime($data['resolvedAt']), 5);
	}//end testClosingAnOpenTicketStampsNow()

	/**
	 * A ticket created closed without a time gets one; one created with its
	 * own time keeps it.
	 *
	 * @return void
	 */
	public function testCreatedClosedGetsATimeUnlessItBringsOne(): void {
		$bare = new ObjectCreatingEvent($this->entity('40', ['status' => 'completed']));
		$this->listener()->handle($bare);
		self::assertArrayHasKey('resolvedAt', $bare->getModifiedData());

		$imported = new ObjectCreatingEvent($this->entity('40', ['status' => 'completed', 'resolvedAt' => '2026-01-05T10:00:00+00:00']));
		$this->listener()->handle($imported);
		self::assertArrayNotHasKey('resolvedAt', $imported->getModifiedData());
	}//end testCreatedClosedGetsATimeUnlessItBringsOne()

	/**
	 * An edit on a closed ticket keeps the time it was first closed.
	 *
	 * @return void
	 */
	public function testAClosedTicketKeepsItsTime(): void {
		$time  = '2026-10-12T10:00:00+00:00';
		$event = $this->update(['status' => 'resolved', 'resolvedAt' => $time], ['status' => 'closed', 'resolvedAt' => $time]);

		$this->listener()->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAClosedTicketKeepsItsTime()

	/**
	 * A reopened ticket closed again gets the new time, not the old one.
	 *
	 * @return void
	 */
	public function testReclosingAReopenedTicketStampsAgain(): void {
		$time  = '2026-10-01T10:00:00+00:00';
		$event = $this->update(['status' => 'in_progress', 'resolvedAt' => $time], ['status' => 'resolved', 'resolvedAt' => $time]);

		$this->listener()->handle($event);

		self::assertNotSame($time, $event->getModifiedData()['resolvedAt']);
	}//end testReclosingAReopenedTicketStampsAgain()

	/**
	 * An open ticket, and an object of another schema, are left alone.
	 *
	 * @return void
	 */
	public function testOpenTicketsAndOtherSchemasAreLeftAlone(): void {
		$open = $this->update(['status' => 'new'], ['status' => 'in_progress']);
		$this->listener()->handle($open);
		self::assertSame([], $open->getModifiedData());

		$lead = new ObjectCreatingEvent($this->entity('7', ['status' => 'closed']));
		$this->listener()->handle($lead);
		self::assertSame([], $lead->getModifiedData());
	}//end testOpenTicketsAndOtherSchemasAreLeftAlone()
}//end class
