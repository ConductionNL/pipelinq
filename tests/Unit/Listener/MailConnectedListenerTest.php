<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\MailConnectedListener;
use OCA\Pipelinq\Service\Mail\ConnectedMailFiler;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A save that connects a mail to a ticket or lead files that mail, once, as the person who connected it.
 *
 * @covers \OCA\Pipelinq\Listener\MailConnectedListener
 * @uses   \OCA\Pipelinq\Service\Mail\ConnectedMailFiler
 */
class MailConnectedListenerTest extends TestCase {

	/**
	 * An object of a schema with mail links.
	 *
	 * @param string             $schema The schema id.
	 * @param array<int, string> $links  The mail links.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $schema, array $links): ObjectEntity {
		$entity = new class($links) extends ObjectEntity {
			/**
			 * @param array<int, string> $links The mail links.
			 */
			public function __construct(private readonly array $links) {
			}

			/**
			 * @return array<int, string>
			 */
			public function getMail(): array {
				return $this->links;
			}
		};
		$entity->setUuid('u-1');
		$entity->setSchema($schema);
		$entity->setRegister('27');

		return $entity;
	}//end object()

	/**
	 * A listener with ticket schema 68, lead schema 44 and the given user.
	 *
	 * @param ConnectedMailFiler $filer The filer.
	 * @param string|null        $uid   The signed-in user, or null.
	 *
	 * @return MailConnectedListener
	 */
	private function listener(ConnectedMailFiler $filer, ?string $uid = 'anna'): MailConnectedListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => ['ticket_schema' => '68', 'lead_schema' => '44'][$key] ?? ''
		);
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new MailConnectedListener(filer: $filer, appConfig: $config, userSession: $session, logger: $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * The link the save added is filed on the ticket, as the person who connected it.
	 *
	 * @return void
	 */
	public function testFilesTheAddedMailOnATicket(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->expects($this->once())->method('file')
			->with('u-1', '27', '1/4', 'anna')
			->willReturn(['filed' => true, 'reason' => '', 'files' => ['a.eml']]);

		$this->listener(filer: $filer)->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3', '1/4']), oldObject: self::object(schema: '68', links: ['1/3']))
		);
	}//end testFilesTheAddedMailOnATicket()

	/**
	 * A lead counts too; another schema, a save that adds no mail, no user or another event do not.
	 *
	 * @return void
	 */
	public function testOnlyAnAddedMailOnATicketOrLead(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->expects($this->once())->method('file')->willReturn(['filed' => true, 'reason' => '', 'files' => []]);
		$listener = $this->listener(filer: $filer);

		$listener->handle(event: new ObjectUpdatedEvent(newObject: self::object(schema: '44', links: ['1/3']), oldObject: null));
		$listener->handle(event: new ObjectUpdatedEvent(newObject: self::object(schema: '99', links: ['1/3']), oldObject: null));
		$listener->handle(event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: self::object(schema: '68', links: ['1/3'])));
		$listener->handle(event: new Event());
		$this->listener(filer: $filer, uid: null)->handle(event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/5']), oldObject: null));
	}//end testOnlyAnAddedMailOnATicketOrLead()

	/**
	 * A failure is logged and never undoes the save.
	 *
	 * @return void
	 */
	public function testAFailureDoesNotThrow(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->method('file')->willThrowException(new RuntimeException('IMAP down'));

		$this->listener(filer: $filer)->handle(event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: null));
		$this->addToAssertionCount(count: 1);
	}//end testAFailureDoesNotThrow()
}//end class
