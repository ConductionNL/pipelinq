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
use OCA\Pipelinq\Listener\AssigneeNames;
use OCA\Pipelinq\Listener\TicketAssignmentsListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A ticket records each handler it is given, by display name, never the uid.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
#[CoversClass(\OCA\Pipelinq\Listener\TicketAssignmentsListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\AssigneeNames::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketSaveListener::class)]
class TicketAssignmentsListenerTest extends TestCase {

	/**
	 * 2026-12-15T10:00:00+00:00.
	 *
	 * @var int
	 */
	private const NOW = 1797328800;

	/**
	 * The listener over ticket schema "40" at a fixed moment, with users jules (Jules Bakker) and bare (display name = uid).
	 *
	 * @return TicketAssignmentsListener
	 */
	private function listener(): TicketAssignmentsListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		$users = [];
		foreach (['jules' => 'Jules Bakker', 'sam' => 'Sam de Wit', 'bare' => 'bare'] as $uid => $display) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getDisplayName')->willReturn($display);
			$users[$uid] = $user;
		}

		$manager = $this->createStub(IUserManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));

		return new TicketAssignmentsListener($config, $time, new AssigneeNames($manager));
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
	 * A new ticket with a handler records the handler's full display name.
	 *
	 * @return void
	 */
	public function testANewTicketRecordsItsHandler(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new', 'assignee' => 'jules']));

		$this->listener()->handle($event);

		$this->assertSame(['assignments' => [['name' => 'Jules Bakker', 'at' => '2026-12-15T10:00:00+00:00']]], $event->getModifiedData());
	}//end testANewTicketRecordsItsHandler()

	/**
	 * Another handler appends one entry; the uid is never stored.
	 *
	 * @return void
	 */
	public function testAnotherHandlerAppendsOnce(): void {
		$stored = ['assignee' => 'jules', 'assignments' => [['name' => 'Jules Bakker', 'at' => '2026-12-14T09:00:00+00:00'], 'x']];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['assignee' => 'sam'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(
			['assignments' => [
				['name' => 'Jules Bakker', 'at' => '2026-12-14T09:00:00+00:00'],
				['name' => 'Sam de Wit', 'at' => '2026-12-15T10:00:00+00:00'],
			]],
			$event->getModifiedData()
		);
		$this->assertStringNotContainsString('sam"', (string) json_encode($event->getModifiedData()));
	}//end testAnotherHandlerAppendsOnce()

	/**
	 * The same handler, no handler, an unknown or uid-only user and another schema add nothing.
	 *
	 * @return void
	 */
	public function testNothingIsAddedWithoutANewNamedHandler(): void {
		$stored = ['assignee' => 'jules', 'assignments' => [['name' => 'Jules Bakker', 'at' => '2026-12-14T09:00:00+00:00']]];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('40', ['assignee' => 'agent-7'])),
			new ObjectCreatingEvent($this->entity('40', ['assignee' => 'bare'])),
			new ObjectCreatingEvent($this->entity('40', ['assignee' => ['jules']])),
			new ObjectCreatingEvent($this->entity('41', ['assignee' => 'jules'])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}
	}//end testNothingIsAddedWithoutANewNamedHandler()
}//end class
