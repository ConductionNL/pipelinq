<?php

/**
 * Tests for TicketHandlerNameListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-handles-its-request-by-first-name
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\AssigneeNames;
use OCA\Pipelinq\Listener\TicketHandlerNameListener;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * A ticket keeps its handler's first name, never the uid.
 */
class TicketHandlerNameListenerTest extends TestCase {

	/**
	 * The listener, with users noor ("Noor de Vries") and bram ("bram").
	 *
	 * @return TicketHandlerNameListener
	 */
	private function listener(): TicketHandlerNameListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				$names = ['noor' => 'Noor de Vries', 'bram' => 'bram'];
				if (isset($names[$uid]) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('getDisplayName')->willReturn($names[$uid]);
				return $user;
			}
		);

		return new TicketHandlerNameListener($config, new AssigneeNames($users));
	}//end listener()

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
	 * Assigning a ticket stores the handler's first name and not the uid.
	 *
	 * @return void
	 */
	public function testAnAssignedTicketKeepsTheFirstName(): void {
		$stored = ['status' => 'new'];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['assignee' => 'noor'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(['handlerName' => 'Noor'], $event->getModifiedData());
	}//end testAnAssignedTicketKeepsTheFirstName()

	/**
	 * An assignee set by an earlier hook counts, and other modified data is kept.
	 *
	 * @return void
	 */
	public function testAnAssigneeAnEarlierHookSetCounts(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new']));
		$event->setModifiedData(['assignee' => 'noor', 'reference' => 'PQ-1']);

		$this->listener()->handle($event);

		$this->assertSame(['assignee' => 'noor', 'reference' => 'PQ-1', 'handlerName' => 'Noor'], $event->getModifiedData());
	}//end testAnAssigneeAnEarlierHookSetCounts()

	/**
	 * Unassigning, an agent, or a display name equal to the uid clear the name.
	 *
	 * @return void
	 */
	public function testNoNameWithoutAPersonsName(): void {
		$stored = ['assignee' => 'noor', 'handlerName' => 'Noor'];
		foreach (['', 'agent-7', 'bram'] as $assignee) {
			$event = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['assignee' => $assignee])), $this->entity('40', $stored));

			$this->listener()->handle($event);

			$this->assertSame(['handlerName' => ''], $event->getModifiedData(), "assignee '{$assignee}'");
		}
	}//end testNoNameWithoutAPersonsName()

	/**
	 * Nothing is written when the name holds, for other schemas, or other events.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenNothingChanges(): void {
		$stored = ['assignee' => 'noor', 'handlerName' => 'Noor'];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('41', ['assignee' => 'noor'])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingIsWrittenWhenNothingChanges()
}//end class
