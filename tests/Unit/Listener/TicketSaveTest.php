<?php

/**
 * Tests for TicketSave.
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
use OCA\Pipelinq\Listener\TicketSave;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The ticket a creating or updating event saves, merged with what other
 * listeners already modified, and the merge of a listener's own property.
 */
class TicketSaveTest extends TestCase {

	/**
	 * App config with the given ticket schema id.
	 *
	 * @param string $schema The ticket schema id.
	 *
	 * @return IAppConfig
	 */
	private function config(string $schema='40'): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => (['ticket_schema' => $schema][$key] ?? $default)
		);
		return $config;
	}//end config()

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

		$save = TicketSave::from(event: $event, appConfig: $this->config());

		$this->assertNotNull($save);
		$this->assertSame(['id' => 't-1', 'status' => 'open', 'title' => 'Vraag'], $save->ticket);
	}//end testACreatingTicketIsTheObjectWithEarlierModifications()

	/**
	 * An updating event reads the new object, not the old one.
	 *
	 * @return void
	 */
	public function testAnUpdatingTicketIsTheNewObject(): void {
		$event = new ObjectUpdatingEvent($this->entity('40', ['status' => 'closed']), $this->entity('40', ['status' => 'open']));

		$save = TicketSave::from(event: $event, appConfig: $this->config());

		$this->assertSame(['id' => 't-1', 'status' => 'closed'], $save?->ticket);
	}//end testAnUpdatingTicketIsTheNewObject()

	/**
	 * Another schema, no configured schema, or another event is no ticket save.
	 *
	 * @return void
	 */
	public function testOnlyATicketBeingSavedCounts(): void {
		$this->assertNull(TicketSave::from(event: new ObjectCreatingEvent($this->entity('41', [])), appConfig: $this->config()));
		$this->assertNull(TicketSave::from(event: new ObjectCreatingEvent($this->entity('', [])), appConfig: $this->config(schema: '')));
		$this->assertNull(TicketSave::from(event: new ObjectCreatedEvent($this->entity('40', [])), appConfig: $this->config()));
		$this->assertNull(TicketSave::from(event: new Event(), appConfig: $this->config()));
	}//end testOnlyATicketBeingSavedCounts()

	/**
	 * Merging keeps what other listeners modified and overwrites only its own fields.
	 *
	 * @return void
	 */
	public function testMergeKeepsOtherModifications(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new']));
		$event->setModifiedData(['reference' => 'PQ-1', 'handlerName' => 'Old']);

		TicketSave::from(event: $event, appConfig: $this->config())?->merge(fields: ['handlerName' => 'Noor', 'agreement' => []]);

		$this->assertSame(['reference' => 'PQ-1', 'handlerName' => 'Noor', 'agreement' => []], $event->getModifiedData());
	}//end testMergeKeepsOtherModifications()
}//end class
