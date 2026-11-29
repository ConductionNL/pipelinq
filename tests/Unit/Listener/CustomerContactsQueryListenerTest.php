<?php

/**
 * CustomerContactsQueryListener unit tests.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/specify-capability-rows/specs/vng-klantinteracties-leaf/spec.md#requirement-stored-contact-moments-can-be-read-in-the-vng-klantinteracties-format
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Integriq\Event\CustomerContactsQueryEvent;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Listener\CustomerContactsQueryListener;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A logged contact moment is read back as a klantcontact.
 */
class CustomerContactsQueryListenerTest extends TestCase {

	/**
	 * A contact moment as OpenRegister lists it.
	 */
	private const MOMENT = [
		'id'          => 'abc',
		'ticketType'  => TicketServiceInterface::TYPE_CONTACTMOMENT,
		'reference'   => 'PQ-2026-0402',
		'title'       => 'Vraag over afvalpas',
		'description' => 'Belde over een nieuwe pas.',
		'channel'     => 'phone',
		'occurredAt'  => '2026-11-28T10:15:00+01:00',
	];

	/**
	 * The ticket store's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The listener, acting as `anna` unless said otherwise.
	 *
	 * @param string|null $actingUser The signed-in account, or null.
	 * @param bool        $configured Whether the ticket store is set up.
	 *
	 * @return CustomerContactsQueryListener
	 */
	private function listener(?string $actingUser='anna', bool $configured=true): CustomerContactsQueryListener {
		$this->objects = $this->createMock(ObjectServiceInterface::class);

		$tickets = $this->createMock(TicketServiceInterface::class);
		$tickets->method('isConfigured')->willReturn($configured);
		$tickets->method('getRegisterId')->willReturn('7');
		$tickets->method('getSchemaId')->willReturn('12');
		$tickets->method('getObjectService')->willReturn($this->objects);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($actingUser !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($actingUser);
		}

		$session->method('getUser')->willReturn($user);

		return new CustomerContactsQueryListener(tickets: $tickets, session: $session, logger: $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * A logged contact moment is returned as a klantcontact with onderwerp, kanaal and plaatsgevondenOp.
	 *
	 * @return void
	 */
	public function testALoggedContactMomentIsReadAsAKlantcontact(): void {
		$listener = $this->listener();
		$this->objects->expects($this->once())->method('findAll')
			->with(
				[
					'filters' => ['register' => '7', 'schema' => '12', 'ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT],
					'limit'   => 100,
					'offset'  => 100,
					'order'   => ['occurredAt' => 'DESC'],
				]
			)
			->willReturn([self::MOMENT]);
		$this->objects->method('count')->willReturn(101);

		$event = new CustomerContactsQueryEvent(userId: 'anna', page: 2, pageSize: 100);
		$listener->handle($event);

		$answer = $event->getAnswers()['pipelinq'];
		self::assertSame(101, $answer['count']);
		self::assertSame(
			[
				'uuid'             => 'abc',
				'nummer'           => 'PQ-2026-0402',
				'onderwerp'        => 'Vraag over afvalpas',
				'inhoud'           => 'Belde over een nieuwe pas.',
				'kanaal'           => 'phone',
				'plaatsgevondenOp' => '2026-11-28T10:15:00+01:00',
				'taal'             => 'nld',
				'vertrouwelijk'    => false,
			],
			$answer['results'][0]
		);
	}//end testALoggedContactMomentIsReadAsAKlantcontact()

	/**
	 * One contact moment by uuid; an object entity is read through jsonSerialize.
	 *
	 * @return void
	 */
	public function testOneContactMomentByUuid(): void {
		$listener = $this->listener();
		$entity   = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(self::MOMENT);
		$this->objects->method('find')->willReturn($entity);
		$this->objects->expects($this->never())->method('findAll');

		$event = new CustomerContactsQueryEvent(userId: 'anna', page: 1, pageSize: 1, uuid: 'abc');
		$listener->handle($event);

		self::assertSame('Vraag over afvalpas', $event->getAnswers()['pipelinq']['results'][0]['onderwerp']);
		self::assertSame(1, $event->getAnswers()['pipelinq']['count']);
	}//end testOneContactMomentByUuid()

	/**
	 * A uuid that is another kind of ticket, or not readable, answers an empty list.
	 *
	 * @return void
	 */
	public function testAnotherTicketOrAnUnreadableOneIsNotAKlantcontact(): void {
		$listener = $this->listener();
		$request  = $this->createMock(ObjectEntityInterface::class);
		$request->method('jsonSerialize')->willReturn(['id' => 'req', 'ticketType' => 'request']);
		$this->objects->method('find')->willReturnOnConsecutiveCalls($request, null);

		foreach (['req', 'hidden'] as $uuid) {
			$event = new CustomerContactsQueryEvent(userId: 'anna', page: 1, pageSize: 1, uuid: $uuid);
			$listener->handle($event);
			self::assertSame(['results' => [], 'count' => 0], $event->getAnswers()['pipelinq'], $uuid);
		}
	}//end testAnotherTicketOrAnUnreadableOneIsNotAKlantcontact()

	/**
	 * Silent for another account, for no account, and before the store is set up.
	 *
	 * @return void
	 */
	public function testSilentUnlessTheActingAccountIsTheOneAsked(): void {
		foreach ([['bert', true], [null, true], ['anna', false]] as [$acting, $configured]) {
			$listener = $this->listener(actingUser: $acting, configured: $configured);
			$this->objects->expects($this->never())->method('findAll');

			$event = new CustomerContactsQueryEvent(userId: 'anna', page: 1, pageSize: 100);
			$listener->handle($event);
			self::assertSame([], $event->getAnswers());
		}
	}//end testSilentUnlessTheActingAccountIsTheOneAsked()

	/**
	 * A failed read is silence, not an error, and any other event is ignored.
	 *
	 * @return void
	 */
	public function testAFailedReadIsSilenceAndOtherEventsAreIgnored(): void {
		$listener = $this->listener();
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));

		$event = new CustomerContactsQueryEvent(userId: 'anna', page: 1, pageSize: 100);
		$listener->handle($event);
		self::assertSame([], $event->getAnswers());

		$listener->handle(new Event());
		self::assertSame('OCA\Integriq\Event\CustomerContactsQueryEvent', CustomerContactsQueryListener::EVENT);
		self::assertSame(CustomerContactsQueryEvent::class, CustomerContactsQueryListener::EVENT);
	}//end testAFailedReadIsSilenceAndOtherEventsAreIgnored()
}//end class
