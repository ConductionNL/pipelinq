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
use OCA\Pipelinq\Listener\TicketTakeOnListener;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Taking a ticket on unassigned assigns it to the person taking it on.
 *
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-taking-a-ticket-on-assigns-it-req-mtl-006
 */
#[CoversClass(\OCA\Pipelinq\Listener\TicketTakeOnListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketSaveListener::class)]
class TicketTakeOnListenerTest extends TestCase {

	/**
	 * The listener over ticket schema "40", with ruben signed in or nobody.
	 *
	 * @param string|null $uid The signed-in user, or null.
	 *
	 * @return TicketTakeOnListener
	 */
	private function listener(?string $uid='ruben'): TicketTakeOnListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);
		$session = $this->createStub(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new TicketTakeOnListener($config, $session);
	}//end listener()

	/**
	 * An entity of the given schema and data.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $schema='40'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('82871584-3c63-4106-996e-8bc75f2d8070');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * The update event of a ticket going from one state to another.
	 *
	 * @param array<string, mixed> $stored The stored ticket.
	 * @param array<string, mixed> $change What the save changes.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $stored, array $change, string $schema='40'): ObjectUpdatingEvent {
		return new ObjectUpdatingEvent($this->entity(array_merge($stored, $change), $schema), $this->entity($stored, $schema));
	}//end update()

	/**
	 * Taking a new, unassigned request on assigns it to the person who takes it on.
	 *
	 * @return void
	 */
	public function testTakingANewTicketOnAssignsIt(): void {
		$event = $this->update(['ticketType' => 'request', 'status' => 'new', 'assignee' => null], ['status' => 'in_progress']);

		$this->listener()->handle($event);

		$this->assertSame(['assignee' => 'ruben'], $event->getModifiedData());
	}//end testTakingANewTicketOnAssignsIt()

	/**
	 * The status a lifecycle transition set through modified data counts too.
	 *
	 * @return void
	 */
	public function testATransitionSetByAnEarlierHookAssigns(): void {
		$stored = ['ticketType' => 'complaint', 'status' => 'new'];
		$event  = new ObjectUpdatingEvent($this->entity($stored), $this->entity($stored));
		$event->setModifiedData(['status' => 'in_progress']);

		$this->listener()->handle($event);

		$this->assertSame(['status' => 'in_progress', 'assignee' => 'ruben'], $event->getModifiedData());
	}//end testATransitionSetByAnEarlierHookAssigns()

	/**
	 * Nothing changes for an assigned ticket, another status, a ticket already in progress,
	 * a contactmoment, another schema, a create, or a save without a signed-in user.
	 *
	 * @return void
	 */
	public function testNothingIsAssignedOtherwise(): void {
		$new    = ['ticketType' => 'request', 'status' => 'new'];
		$events = [
			$this->update(array_merge($new, ['assignee' => 'bram']), ['status' => 'in_progress']),
			$this->update($new, ['status' => 'awaiting_customer']),
			$this->update(['ticketType' => 'request', 'status' => 'in_progress'], ['title' => 'Other title']),
			$this->update(['ticketType' => 'interaction', 'status' => 'new'], ['status' => 'in_progress']),
			$this->update($new, ['status' => 'in_progress'], '41'),
			new ObjectCreatingEvent($this->entity(['ticketType' => 'request', 'status' => 'in_progress'])),
		];
		foreach ($events as $event) {
			$this->listener()->handle($event);
			$this->assertArrayNotHasKey('assignee', (array)$event->getModifiedData());
		}

		$event = $this->update($new, ['status' => 'in_progress']);
		$this->listener(null)->handle($event);
		$this->assertArrayNotHasKey('assignee', (array)$event->getModifiedData());
	}//end testNothingIsAssignedOtherwise()
}//end class
