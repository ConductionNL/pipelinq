<?php

/**
 * Unit tests for EndpointMessageStart.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/portal-message-start/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Endpoint;

use DateTime;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageReply;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageStart;
use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EndpointMessageStart.
 *
 * @spec openspec/changes/portal-message-start/tasks.md#task-1
 */
class EndpointMessageStartTest extends TestCase {

	private const NOW = '2026-12-23T19:30:00+00:00';

	/**
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $reader;

	/**
	 * @var PortalRequestAttachments&MockObject
	 */
	private PortalRequestAttachments $attachments;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader      = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->attachments = $this->createMock(originalClassName: PortalRequestAttachments::class);
	}//end setUp()

	/**
	 * The service with a fixed clock.
	 *
	 * @return EndpointMessageStart
	 */
	private function service(): EndpointMessageStart {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(datetime: self::NOW));
		$replies = new EndpointMessageReply(reader: $this->reader, attachments: $this->attachments, time: $time);
		return new EndpointMessageStart(reader: $this->reader, attachments: $this->attachments, replies: $replies, time: $time);
	}//end service()

	/**
	 * A new message is an inbound portal interaction on the client, opening
	 * its own conversation, read by its writer, in the client's organisation.
	 *
	 * @return void
	 */
	public function testANewMessageIsAnInboundPortalInteractionInTheClientsOrganisation(): void {
		$this->reader->method('find')->with('client', 'client-zuiddrecht')->willReturn(
			['id' => 'client-zuiddrecht', '@self' => ['organisation' => 'org-conduction']]
		);
		$saved = [];
		$this->reader->expects($this->once())->method('save')->willReturnCallback(
			function (string $schema, array $data, ?string $id, ?string $organisation) use (&$saved): array {
				$saved = [$schema, $data, $id, $organisation];
				return ['id' => 'msg-1'] + $data;
			}
		);

		$result = $this->service()->start(clientRef: 'client-zuiddrecht', message: ['subject' => ' Vraag over de upgrade ', 'text' => 'Kan het op 18 december?', 'uploads' => []]);

		$this->assertSame(['status' => 'sent', 'id' => 'msg-1', 'attachmentCount' => 0], $result);
		$this->assertSame('ticket', $saved[0]);
		$this->assertNull($saved[2]);
		$this->assertSame('org-conduction', $saved[3]);
		$this->assertSame(
			[
				'ticketType'   => 'interaction',
				'channel'      => 'portal',
				'direction'    => 'inbound',
				'status'       => 'new',
				'client'       => 'client-zuiddrecht',
				'title'        => 'Vraag over de upgrade',
				'description'  => 'Kan het op 18 december?',
				'occurredAt'   => self::NOW,
				'portalSender' => 'Jij',
				'portalReadAt' => self::NOW,
			],
			$saved[1]
		);
	}//end testANewMessageIsAnInboundPortalInteractionInTheClientsOrganisation()

	/**
	 * A reference that names no client writes nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownClientWritesNothing(): void {
		$this->reader->method('find')->willReturn(null);
		$this->reader->expects($this->never())->method('save');

		$this->assertSame(['status' => 'not_found'], $this->service()->start(clientRef: 'nobody', message: ['subject' => 'Vraag', 'text' => 'Tekst', 'uploads' => []]));
		$this->assertSame(['status' => 'not_found'], $this->service()->start(clientRef: '', message: ['subject' => 'Vraag', 'text' => 'Tekst', 'uploads' => []]));
	}//end testAnUnknownClientWritesNothing()

	/**
	 * No subject, no text, a too long subject or too many files writes nothing.
	 *
	 * @return void
	 */
	public function testAnIncompleteMessageWritesNothing(): void {
		$this->reader->method('find')->willReturn(['id' => 'client-zuiddrecht']);
		$this->reader->expects($this->never())->method('save');
		$service = $this->service();

		$this->assertSame(['status' => 'incomplete'], $service->start(clientRef: 'client-zuiddrecht', message: ['subject' => '  ', 'text' => 'Tekst', 'uploads' => []]));
		$this->assertSame(['status' => 'incomplete'], $service->start(clientRef: 'client-zuiddrecht', message: ['subject' => 'Vraag', 'text' => '', 'uploads' => []]));
		$this->assertSame(['status' => 'incomplete'], $service->start(clientRef: 'client-zuiddrecht', message: ['subject' => str_repeat('a', 256), 'text' => 'Tekst', 'uploads' => []]));
		$this->assertSame(['status' => 'too_many_files'], $service->start(clientRef: 'client-zuiddrecht', message: ['subject' => 'Vraag', 'text' => 'Tekst', 'uploads' => array_fill(0, 6, ['name' => 'a.pdf'])]));
	}//end testAnIncompleteMessageWritesNothing()

	/**
	 * A file is checked before the save and stored on the saved message; a
	 * client without an organisation saves without one.
	 *
	 * @return void
	 */
	public function testAFileIsStoredOnTheNewMessage(): void {
		$this->reader->method('find')->willReturn(['id' => 'client-zuiddrecht']);
		$this->attachments->expects($this->once())->method('checkedFile')->willReturn(['plan.pdf', 'pdf-bytes']);
		$this->attachments->expects($this->once())->method('storeOn')
			->with('msg-2', '7', 'plan.pdf', 'pdf-bytes')
			->willReturn(['file-3', 'plan.pdf']);
		$organisations = [];
		$this->reader->method('save')->willReturnCallback(
			static function (string $schema, array $data, ?string $id = null, ?string $organisation = null) use (&$organisations): array {
				$organisations[] = $organisation;
				return ['id' => 'msg-2', '@self' => ['register' => '7']] + $data;
			}
		);

		$result = $this->service()->start(
			clientRef: 'client-zuiddrecht',
			message: ['subject' => 'Plan', 'text' => 'Zie bijlage', 'uploads' => [['name' => 'plan.pdf', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10]]]
		);

		$this->assertSame(['status' => 'sent', 'id' => 'msg-2', 'attachmentCount' => 1], $result);
		$this->assertSame([null, null], $organisations);
	}//end testAFileIsStoredOnTheNewMessage()
}//end class
