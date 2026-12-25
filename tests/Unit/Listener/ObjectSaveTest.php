<?php

/**
 * Tests for ObjectSave.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\ObjectSave;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * The object a creating or updating event saves, merged with what other
 * listeners already modified, and the merge of a listener's own property.
 */
class ObjectSaveTest extends TestCase {

	/**
	 * An object entity of the given schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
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
	 * A creating event reads the new object, merged with earlier modifications.
	 *
	 * @return void
	 */
	public function testACreatingTicketIsTheObjectWithEarlierModifications(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new', 'title' => 'Vraag']));
		$event->setModifiedData(['status' => 'open']);

		$save = ObjectSave::from(event: $event, schemaId: '40');

		$this->assertNotNull($save);
		$this->assertSame(['id' => 't-1', 'status' => 'open', 'title' => 'Vraag'], $save->object);
	}//end testACreatingTicketIsTheObjectWithEarlierModifications()

	/**
	 * An updating event reads the new object, not the old one.
	 *
	 * @return void
	 */
	public function testAnUpdatingTicketIsTheNewObject(): void {
		$event = new ObjectUpdatingEvent($this->entity('40', ['status' => 'closed']), $this->entity('40', ['status' => 'open']));

		$save = ObjectSave::from(event: $event, schemaId: '40');

		$this->assertSame(['id' => 't-1', 'status' => 'closed'], $save?->object);
	}//end testAnUpdatingTicketIsTheNewObject()

	/**
	 * Another schema, no configured schema, or another event is no ticket save.
	 *
	 * @return void
	 */
	public function testOnlyATicketBeingSavedCounts(): void {
		$this->assertNull(ObjectSave::from(event: new ObjectCreatingEvent($this->entity('41', [])), schemaId: '40'));
		$this->assertNull(ObjectSave::from(event: new ObjectCreatingEvent($this->entity('', [])), schemaId: ''));
		$this->assertNull(ObjectSave::from(event: new ObjectCreatedEvent($this->entity('40', [])), schemaId: '40'));
		$this->assertNull(ObjectSave::from(event: new Event(), schemaId: '40'));
	}//end testOnlyATicketBeingSavedCounts()

	/**
	 * The stored object is the update's old object, and empty for a creation.
	 *
	 * @return void
	 */
	public function testOldIsTheStoredObject(): void {
		$update = new ObjectUpdatingEvent($this->entity('40', ['stage' => 'Won']), $this->entity('40', ['stage' => 'New']));
		$create = new ObjectCreatingEvent($this->entity('40', ['stage' => 'New']));

		$this->assertSame(['id' => 't-1', 'stage' => 'New'], ObjectSave::from(event: $update, schemaId: '40')?->old());
		$this->assertSame([], ObjectSave::from(event: $create, schemaId: '40')?->old());
	}//end testOldIsTheStoredObject()

	/**
	 * Merging keeps what other listeners modified and overwrites only its own fields.
	 *
	 * @return void
	 */
	public function testMergeKeepsOtherModifications(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new']));
		$event->setModifiedData(['reference' => 'PQ-1', 'handlerName' => 'Old']);

		ObjectSave::from(event: $event, schemaId: '40')?->merge(fields: ['handlerName' => 'Noor', 'agreement' => []]);

		$this->assertSame(['reference' => 'PQ-1', 'handlerName' => 'Noor', 'agreement' => []], $event->getModifiedData());
	}//end testMergeKeepsOtherModifications()
}//end class
