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
use OCA\Pipelinq\Service\Mail\ConnectedMailContactmoment;
use OCA\Pipelinq\Service\Mail\ConnectedMailFiler;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A save that connects a mail to a ticket or lead files that mail, once, as the person who connected it.
 */
#[CoversClass(\OCA\Pipelinq\Listener\MailConnectedListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\Mail\ConnectedMailFiler::class)]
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
	 * @param ConnectedMailFiler    $filer   The filer.
	 * @param string|null           $uid     The signed-in user, or null.
	 * @param LoggerInterface|null  $logger  The logger, or a mock.
	 * @param array<string, string> $schemas The configured schema ids.
	 * @param ConnectedMailContactmoment|null $contactmoment Records the contactmoment, or a mock.
	 *
	 * @return MailConnectedListener
	 */
	private function listener(
		ConnectedMailFiler $filer,
		?string $uid = 'anna',
		?LoggerInterface $logger = null,
		array $schemas = ['ticket_schema' => '68', 'lead_schema' => '44'],
		?ConnectedMailContactmoment $contactmoment = null,
	): MailConnectedListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => $schemas[$key] ?? ''
		);
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new MailConnectedListener(
			filer: $filer,
			appConfig: $config,
			userSession: $session,
			logger: $logger ?? $this->createMock(LoggerInterface::class),
			contactmoment: $contactmoment ?? $this->createMock(ConnectedMailContactmoment::class)
		);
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
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: filing a connected mail failed; the connection itself is saved',
			['object' => 'u-1', 'mail' => '1/3', 'error' => 'IMAP down']
		);

		$this->listener(filer: $filer, logger: $logger)->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: null)
		);
	}//end testAFailureDoesNotThrow()

	/**
	 * A mail the filer declines is logged with its reason, never thrown.
	 *
	 * @return void
	 */
	public function testANotFiledMailIsLoggedWithItsReason(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->method('file')->willReturn(['filed' => false, 'reason' => 'no_account', 'files' => []]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Pipelinq: a connected mail was not filed',
			['object' => 'u-1', 'mail' => '1/3', 'reason' => 'no_account']
		);

		$this->listener(filer: $filer, logger: $logger)->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: null)
		);
	}//end testANotFiledMailIsLoggedWithItsReason()

	/**
	 * An object without a schema is never a ticket or lead, even when a schema key is unset.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNotFiled(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->expects($this->never())->method('file');

		$this->listener(filer: $filer, schemas: ['ticket_schema' => '68'])->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '', links: ['1/3']), oldObject: null)
		);
	}//end testAnObjectWithoutASchemaIsNotFiled()
	/**
	 * The added mail becomes the ticket's contactmoment, with its subject and date.
	 *
	 * @return void
	 */
	public function testTheAddedMailIsRecordedAsAContactmoment(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->method('file')->willReturn(['filed' => true, 'reason' => '', 'files' => ['a.eml'], 'subject' => 'Beveiligingsmelding', 'sentAt' => '2026-12-22T09:08:00+00:00']);
		$moment = $this->createMock(ConnectedMailContactmoment::class);
		$moment->expects($this->once())->method('record')->with(
			['id' => 'u-1', 'data' => ['id' => 'u-1']],
			'1/3',
			['subject' => 'Beveiligingsmelding', 'sentAt' => '2026-12-22T09:08:00+00:00']
		)->willReturn('cm-1');

		$this->listener(filer: $filer, contactmoment: $moment)->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: null)
		);
	}//end testTheAddedMailIsRecordedAsAContactmoment()

	/**
	 * A mail that could not be filed still becomes a contactmoment, and a failing record is logged, never thrown.
	 *
	 * @return void
	 */
	public function testAContactmomentFailureDoesNotThrow(): void {
		$filer = $this->createMock(ConnectedMailFiler::class);
		$filer->method('file')->willThrowException(new RuntimeException('IMAP down'));
		$moment = $this->createMock(ConnectedMailContactmoment::class);
		$moment->expects($this->once())->method('record')
			->with(['id' => 'u-1', 'data' => ['id' => 'u-1']], '1/3', ['subject' => '', 'sentAt' => ''])
			->willThrowException(new RuntimeException('store refused'));
		$logger   = $this->createMock(LoggerInterface::class);
		$messages = [];
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->listener(filer: $filer, logger: $logger, contactmoment: $moment)->handle(
			event: new ObjectUpdatedEvent(newObject: self::object(schema: '68', links: ['1/3']), oldObject: null)
		);

		$this->assertSame(
			[
				'Pipelinq: filing a connected mail failed; the connection itself is saved',
				'Pipelinq: a connected mail could not be recorded as a contactmoment',
			],
			$messages
		);
	}//end testAContactmomentFailureDoesNotThrow()
}//end class
