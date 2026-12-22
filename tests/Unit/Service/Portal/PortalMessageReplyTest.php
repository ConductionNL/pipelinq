<?php

/**
 * Unit tests for PortalMessageReply.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use DateTime;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalMessageReply;
use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortalMessageReply.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
class PortalMessageReplyTest extends TestCase {

	private const NOW = '2026-12-05T10:15:00+00:00';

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
	 * @return PortalMessageReply
	 */
	private function service(): PortalMessageReply {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(datetime: self::NOW));
		return new PortalMessageReply(reader: $this->reader, attachments: $this->attachments, time: $time);
	}//end service()

	/**
	 * Kees's message to Wilma about the installation, as the example set holds it.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private function keesMessage(array $extra = []): array {
		return array_merge(
			[
				'id' => 'msg-kees',
				'ticketType' => 'interaction',
				'channel' => 'portal',
				'direction' => 'outbound',
				'status' => 'closed',
				'client' => 'client-wilma',
				'lead' => 'lead-wilma',
				'assignee' => 'kees',
				'category' => 'warmtepompen',
				'title' => 'Vanmiddag kom ik om 14.00 uur, is de meterkast vrij?',
				'portalSender' => 'Kees Rozendaal, monteur',
				'portalAbout' => 'Mijn project',
				'portalAboutLink' => '/mijn/planninq/clientProjects',
				'portalTab' => 'Over mijn project',
				'portalReadAt' => '2026-12-05T08:00:00+00:00',
				'@self' => ['organisation' => 'org-zuidwaard', 'register' => '7'],
			],
			$extra
		);
	}//end keesMessage()

	/**
	 * Scenario: Wilma replies to Kees with a photo. An inbound, open portal
	 * interaction on her record, in Kees's conversation, with the photo.
	 *
	 * @return void
	 */
	public function testWilmaRepliesToKeesWithAPhoto(): void {
		$this->reader->method('find')->with('ticket', 'msg-kees')->willReturn($this->keesMessage());
		$this->attachments->expects($this->once())->method('checkedFile')
			->with(['name' => 'meterkast.jpg', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10])
			->willReturn(['meterkast.jpg', 'jpeg-bytes']);
		$this->attachments->expects($this->once())->method('storeOn')
			->with('reply-1', '7', 'meterkast.jpg', 'jpeg-bytes')
			->willReturn(['file-9', 'meterkast.jpg']);

		$saves = [];
		$this->reader->method('save')->willReturnCallback(
			static function (string $schemaKey, array $data, ?string $id = null, ?string $organisation = null) use (&$saves): array {
				$saves[] = [$schemaKey, $data, $id, $organisation];
				return array_merge($data, ['id' => 'reply-1', '@self' => ['register' => '7']]);
			}
		);

		$result = $this->service()->reply(
			clientRef: 'client-wilma',
			messageId: 'msg-kees',
			text: ' De meterkast is vrij ',
			uploads: [['name' => 'meterkast.jpg', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10]]
		);

		$this->assertSame(expected: ['status' => 'sent', 'id' => 'reply-1', 'attachmentCount' => 1], actual: $result);
		$this->assertCount(expectedCount: 2, haystack: $saves);

		[$schemaKey, $reply, $id, $organisation] = $saves[0];
		$this->assertSame(expected: 'ticket', actual: $schemaKey);
		$this->assertNull(actual: $id);
		$this->assertSame(expected: 'org-zuidwaard', actual: $organisation);
		$this->assertSame(expected: 'interaction', actual: $reply['ticketType']);
		$this->assertSame(expected: 'portal', actual: $reply['channel']);
		$this->assertSame(expected: 'inbound', actual: $reply['direction']);
		$this->assertSame(expected: 'new', actual: $reply['status']);
		$this->assertSame(expected: 'client-wilma', actual: $reply['client']);
		$this->assertSame(expected: 'msg-kees', actual: $reply['parentTicket']);
		$this->assertSame(expected: 'kees', actual: $reply['assignee']);
		$this->assertSame(expected: 'lead-wilma', actual: $reply['lead']);
		$this->assertSame(expected: 'Over mijn project', actual: $reply['portalTab']);
		$this->assertSame(expected: 'Re: Vanmiddag kom ik om 14.00 uur, is de meterkast vrij?', actual: $reply['title']);
		$this->assertSame(expected: 'De meterkast is vrij', actual: $reply['description']);
		$this->assertSame(expected: 'Jij', actual: $reply['portalSender']);
		$this->assertSame(expected: self::NOW, actual: $reply['occurredAt']);
		$this->assertSame(expected: self::NOW, actual: $reply['portalReadAt']);

		// The second save names the stored photo on the reply.
		$this->assertSame(expected: 'reply-1', actual: $saves[1][2]);
		$this->assertSame(expected: ['file-9'], actual: $saves[1][1]['attachmentIds']);
	}//end testWilmaRepliesToKeesWithAPhoto()

	/**
	 * A reply to a message that is itself a reply joins that conversation;
	 * without files there is one save and no file is stored.
	 *
	 * @return void
	 */
	public function testAReplyJoinsTheMessagesOwnConversation(): void {
		$this->reader->method('find')->willReturn($this->keesMessage(extra: ['parentTicket' => 'msg-first', '@self' => []]));
		$this->attachments->expects($this->never())->method('storeOn');
		$this->reader->expects($this->once())->method('save')->with(
			'ticket',
			$this->callback(callback: static fn (array $data): bool => $data['parentTicket'] === 'msg-first'),
			null,
			$this->identicalTo(value: null)
		)->willReturn(['id' => 'reply-2']);

		$result = $this->service()->reply(clientRef: 'client-wilma', messageId: 'msg-kees', text: 'Dank je', uploads: []);

		$this->assertSame(expected: ['status' => 'sent', 'id' => 'reply-2', 'attachmentCount' => 0], actual: $result);
	}//end testAReplyJoinsTheMessagesOwnConversation()

	/**
	 * Scenario: another client's message, a phone call, a missing message or
	 * no client reference: not found, nothing written.
	 *
	 * @return void
	 */
	public function testAnotherClientsMessageIsNotFound(): void {
		$this->reader->method('find')->willReturnMap(
			[
				['ticket', 'msg-other', $this->keesMessage(extra: ['client' => 'client-ahmed'])],
				['ticket', 'msg-call', $this->keesMessage(extra: ['channel' => 'telefoon'])],
				['ticket', 'msg-request', $this->keesMessage(extra: ['ticketType' => 'request'])],
				['ticket', 'msg-gone', null],
				['ticket', 'msg-kees', $this->keesMessage()],
			]
		);
		$this->reader->expects($this->never())->method('save');
		$this->attachments->expects($this->never())->method('checkedFile');

		$service = $this->service();
		foreach (['msg-other', 'msg-call', 'msg-request', 'msg-gone', ''] as $messageId) {
			$result = $service->reply(clientRef: 'client-wilma', messageId: $messageId, text: 'Hallo', uploads: []);
			$this->assertSame(expected: ['status' => 'not_found'], actual: $result, message: $messageId);
		}

		$this->assertSame(
			expected: ['status' => 'not_found'],
			actual: $service->reply(clientRef: '', messageId: 'msg-kees', text: 'Hallo', uploads: [])
		);
	}//end testAnotherClientsMessageIsNotFound()

	/**
	 * No text, too long a text, or more files than a reply carries: refused, nothing written.
	 *
	 * @return void
	 */
	public function testAnIncompleteReplyIsRefused(): void {
		$this->reader->method('find')->willReturn($this->keesMessage());
		$this->reader->expects($this->never())->method('save');

		$service = $this->service();
		$this->assertSame(
			expected: 'incomplete',
			actual: $service->reply(clientRef: 'client-wilma', messageId: 'msg-kees', text: '  ', uploads: [])['status']
		);
		$this->assertSame(
			expected: 'incomplete',
			actual: $service->reply(
				clientRef: 'client-wilma',
				messageId: 'msg-kees',
				text: str_repeat('a', (PortalMessageReply::MAX_TEXT + 1)),
				uploads: []
			)['status']
		);
		$six = array_fill(0, 6, ['name' => 'a.pdf', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 1]);
		$this->assertSame(
			expected: 'too_many_files',
			actual: $service->reply(clientRef: 'client-wilma', messageId: 'msg-kees', text: 'Hier', uploads: $six)['status']
		);
	}//end testAnIncompleteReplyIsRefused()

	/**
	 * A refused file refuses the whole reply before anything is written.
	 *
	 * @return void
	 */
	public function testARefusedFileWritesNothing(): void {
		$this->reader->method('find')->willReturn($this->keesMessage());
		$this->attachments->method('checkedFile')->willThrowException(
			new PortalException(
				status: Http::STATUS_UNSUPPORTED_MEDIA_TYPE,
				errorCode: 'fileTypeNotAllowed',
				message: 'Dit soort bestand kan niet worden toegevoegd.'
			)
		);
		$this->reader->expects($this->never())->method('save');

		$this->expectException(exception: PortalException::class);
		$this->service()->reply(
			clientRef: 'client-wilma',
			messageId: 'msg-kees',
			text: 'Hier',
			uploads: [['name' => 'virus.exe', 'tmp_name' => '/tmp/x', 'error' => 0, 'size' => 1]]
		);
	}//end testARefusedFileWritesNothing()

	/**
	 * A saved reply without any id cannot carry files: none is stored and the id is empty.
	 *
	 * @covers \OCA\Pipelinq\Service\Portal\PortalMessageReply
	 *
	 * @return void
	 */
	public function testASavedReplyWithoutAnIdStoresNoFiles(): void {
		$this->reader->method('find')->willReturn($this->keesMessage());
		$this->attachments->method('checkedFile')->willReturn(['meterkast.jpg', 'jpeg-bytes']);
		$this->attachments->expects($this->never())->method('storeOn');
		$this->reader->expects($this->once())->method('save')->willReturn(['title' => 'Re: x', '@self' => ['id' => '']]);

		$result = $this->service()->reply(
			clientRef: 'client-wilma',
			messageId: 'msg-kees',
			text: 'Foto erbij',
			uploads: [['name' => 'meterkast.jpg', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10]]
		);

		$this->assertSame(expected: ['status' => 'sent', 'id' => '', 'attachmentCount' => 1], actual: $result);
	}//end testASavedReplyWithoutAnIdStoresNoFiles()
}//end class
