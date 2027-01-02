<?php

/**
 * Unit tests for EndpointMessageReply.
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

namespace OCA\Pipelinq\Tests\Unit\Service\Endpoint;

use DateTime;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Endpoint\EndpointAnswer;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageReply;
use OCA\Pipelinq\Service\Ticket\TicketUploads;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EndpointMessageReply.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
#[CoversClass(\OCA\Pipelinq\Service\Endpoint\EndpointMessageReply::class)]
#[UsesClass(\OCA\Pipelinq\Service\Endpoint\EndpointAnswer::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalException::class)]
class EndpointMessageReplyTest extends TestCase {

	private const NOW = '2026-12-05T10:15:00+00:00';

	/**
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $reader;

	/**
	 * @var TicketUploads&MockObject
	 */
	private TicketUploads $attachments;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader      = $this->createMock(type: MainRegisterReader::class);
		$this->attachments = $this->createMock(type: TicketUploads::class);
	}//end setUp()

	/**
	 * The service with a fixed clock.
	 *
	 * @return EndpointMessageReply
	 */
	private function service(): EndpointMessageReply {
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(datetime: self::NOW));
		return new EndpointMessageReply(reader: $this->reader, attachments: $this->attachments, time: $time);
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
		$this->reader->method('find')->willReturnMap([['ticket', 'msg-kees', $this->keesMessage()]]);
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
			answer: new EndpointAnswer(
				target: 'msg-kees',
				text: ' De meterkast is vrij ',
				uploads: [['name' => 'meterkast.jpg', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10]]
			)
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

		$result = $this->service()->reply(clientRef: 'client-wilma', answer: new EndpointAnswer(target: 'msg-kees', text: 'Dank je', uploads: []));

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
			$result = $service->reply(clientRef: 'client-wilma', answer: new EndpointAnswer(target: $messageId, text: 'Hallo', uploads: []));
			$this->assertSame(expected: ['status' => 'not_found'], actual: $result, message: $messageId);
		}

		$this->assertSame(
			expected: ['status' => 'not_found'],
			actual: $service->reply(clientRef: '', answer: new EndpointAnswer(target: 'msg-kees', text: 'Hallo', uploads: []))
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
			actual: $service->reply(clientRef: 'client-wilma', answer: new EndpointAnswer(target: 'msg-kees', text: '  ', uploads: []))['status']
		);
		$this->assertSame(
			expected: 'incomplete',
			actual: $service->reply(
				clientRef: 'client-wilma',
				answer: new EndpointAnswer(target: 'msg-kees', text: str_repeat('a', (EndpointMessageReply::MAX_TEXT + 1)), uploads: [])
			)['status']
		);
		$six = array_fill(0, 6, ['name' => 'a.pdf', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 1]);
		$this->assertSame(
			expected: 'too_many_files',
			actual: $service->reply(clientRef: 'client-wilma', answer: new EndpointAnswer(target: 'msg-kees', text: 'Hier', uploads: $six))['status']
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
			answer: new EndpointAnswer(
				target: 'msg-kees',
				text: 'Hier',
				uploads: [['name' => 'virus.exe', 'tmp_name' => '/tmp/x', 'error' => 0, 'size' => 1]]
			)
		);
	}//end testARefusedFileWritesNothing()

	/**
	 * A saved reply without any id cannot carry files: none is stored and the id is empty.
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
			answer: new EndpointAnswer(
				target: 'msg-kees',
				text: 'Foto erbij',
				uploads: [['name' => 'meterkast.jpg', 'tmp_name' => '/tmp/u1', 'error' => 0, 'size' => 10]]
			)
		);

		$this->assertSame(expected: ['status' => 'sent', 'id' => '', 'attachmentCount' => 1], actual: $result);
	}//end testASavedReplyWithoutAnIdStoresNoFiles()
	/**
	 * The municipality's own request, as the commonground example set holds it.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private function gemeenteRequest(array $extra = []): array {
		return array_merge(
			[
				'id' => 'req-1',
				'ticketType' => 'request',
				'status' => 'awaiting_customer',
				'client' => 'client-gemeente',
				'assignee' => 'joris',
				'category' => 'werkplek',
				'title' => 'Agenda synchroniseert niet',
				'@self' => ['organisation' => 'org-commonground', 'register' => '7'],
			],
			$extra
		);
	}//end gemeenteRequest()

	/**
	 * Scenario: the municipality answers its own request with a screenshot.
	 * An inbound portal interaction under the request, with the file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function testAnOrganisationAnswersItsRequestWithAFile(): void {
		$this->reader->method('find')->willReturnMap([['ticket', 'req-1', $this->gemeenteRequest(extra: ['parentTicket' => 'older'])]]);
		$this->attachments->expects($this->once())->method('checkedFile')->willReturn(['scherm.png', 'png-bytes']);
		$this->attachments->expects($this->once())->method('storeOn')
			->with('answer-1', '7', 'scherm.png', 'png-bytes')
			->willReturn(['file-3', 'scherm.png']);

		$saves = [];
		$this->reader->method('save')->willReturnCallback(
			static function (string $schemaKey, array $data, ?string $id = null, ?string $organisation = null) use (&$saves): array {
				$saves[] = [$schemaKey, $data, $id, $organisation];
				return array_merge($data, ['id' => 'answer-1', '@self' => ['register' => '7']]);
			}
		);

		$upload = ['name' => 'scherm.png', 'tmp_name' => '/tmp/u2', 'error' => 0, 'size' => 10];
		$result = $this->service()->replyToRequest(
			clientRef: 'client-gemeente',
			answer: new EndpointAnswer(target: 'req-1', text: 'Hier is een schermafdruk.', uploads: [$upload])
		);

		$this->assertSame(expected: ['status' => 'sent', 'id' => 'answer-1', 'attachmentCount' => 1], actual: $result);
		[, $answer, $id, $organisation] = $saves[0];
		$this->assertNull(actual: $id);
		$this->assertSame(expected: 'org-commonground', actual: $organisation);
		$this->assertSame(expected: 'interaction', actual: $answer['ticketType']);
		$this->assertSame(expected: 'portal', actual: $answer['channel']);
		$this->assertSame(expected: 'inbound', actual: $answer['direction']);
		$this->assertSame(expected: 'client-gemeente', actual: $answer['client']);
		// Under the request itself, never under whatever the request hangs under.
		$this->assertSame(expected: 'req-1', actual: $answer['parentTicket']);
		$this->assertSame(expected: 'Re: Agenda synchroniseert niet', actual: $answer['title']);
		$this->assertSame(expected: 'Hier is een schermafdruk.', actual: $answer['description']);
		$this->assertSame(expected: 'Jij', actual: $answer['portalSender']);
		$this->assertSame(expected: ['file-3'], actual: $saves[1][1]['attachmentIds']);
	}//end testAnOrganisationAnswersItsRequestWithAFile()

	/**
	 * Another client's request, a message instead of a request, or no request
	 * at all reads as not found, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function testAnAnswerOnSomeoneElsesRequestIsNotFound(): void {
		$this->reader->method('find')->willReturnOnConsecutiveCalls(
			$this->gemeenteRequest(extra: ['client' => 'client-other']),
			$this->gemeenteRequest(extra: ['ticketType' => 'interaction']),
			null
		);
		$this->reader->expects($this->never())->method('save');

		foreach ([1, 2, 3] as $round) {
			$result = $this->service()->replyToRequest(clientRef: 'client-gemeente', answer: new EndpointAnswer(target: 'req-1', text: 'Hallo', uploads: []));
			$this->assertSame(expected: ['status' => 'not_found'], actual: $result, message: 'round '.$round);
		}

		$this->assertSame(
			expected: ['status' => 'not_found'],
			actual: $this->service()->replyToRequest(clientRef: 'client-gemeente', answer: new EndpointAnswer(target: '', text: 'Hallo', uploads: []))
		);
	}//end testAnAnswerOnSomeoneElsesRequestIsNotFound()

	/**
	 * An empty answer or one file too many is refused before anything is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function testAnEmptyAnswerOrTooManyFilesIsRefused(): void {
		$this->reader->method('find')->willReturn($this->gemeenteRequest());
		$this->reader->expects($this->never())->method('save');
		$upload = ['name' => 'a.png', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 1];

		$this->assertSame(
			expected: ['status' => 'incomplete'],
			actual: $this->service()->replyToRequest(clientRef: 'client-gemeente', answer: new EndpointAnswer(target: 'req-1', text: '  ', uploads: []))
		);
		$this->assertSame(
			expected: ['status' => 'too_many_files'],
			actual: $this->service()->replyToRequest(
				clientRef: 'client-gemeente',
				answer: new EndpointAnswer(target: 'req-1', text: 'Hallo', uploads: array_fill(0, 6, $upload))
			)
		);
	}//end testAnEmptyAnswerOrTooManyFilesIsRefused()
}//end class
