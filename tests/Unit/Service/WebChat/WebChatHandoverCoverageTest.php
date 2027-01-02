<?php

/**
 * Coverage tests for WebChatHandover.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebChat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\InboundTicketService;
use OCA\Pipelinq\Service\WebChat\WebChatHandover;
use OCA\Pipelinq\Service\WebChat\WebChatMessages;
use OCA\Pipelinq\Service\WebChat\WebChatRefusal;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Handing a chat over, following up on its ticket and assigning that ticket.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatHandover::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebChat\WebChatRefusal::class)]
class WebChatHandoverCoverageTest extends TestCase {

	/**
	 * Messages mock.
	 *
	 * @var WebChatMessages&MockObject
	 */
	private WebChatMessages&MockObject $messages;

	/**
	 * Inbound intake mock.
	 *
	 * @var InboundTicketService&MockObject
	 */
	private InboundTicketService&MockObject $inbound;

	/**
	 * Ticket service mock.
	 *
	 * @var TicketServiceInterface&MockObject
	 */
	private TicketServiceInterface&MockObject $tickets;

	/**
	 * Object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->messages = $this->createMock(WebChatMessages::class);
		$this->inbound  = $this->createMock(InboundTicketService::class);
		$this->tickets  = $this->createMock(TicketServiceInterface::class);
		$this->objects  = $this->createMock(ObjectServiceInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->tickets->method('getObjectService')->willReturn($this->objects);
		$this->tickets->method('getRegisterId')->willReturn('reg');
		$this->tickets->method('getSchemaId')->willReturn('sch');
	}//end setUp()

	/**
	 * The service.
	 *
	 * @return WebChatHandover
	 */
	private function handover(): WebChatHandover {
		return new WebChatHandover(messages: $this->messages, inbound: $this->inbound, tickets: $this->tickets, logger: $this->logger);
	}//end handover()

	/**
	 * Make find() return a ticket with the given data.
	 *
	 * @param array<string, mixed> $data The ticket.
	 * @param bool                 $rbac The rbac flag expected.
	 *
	 * @return void
	 */
	private function ticketFound(array $data, bool $rbac): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);
		$this->objects->expects($this->once())->method('find')
			->with('t1', $this->callback(static fn ($o): bool => $o->register === 'reg' && $o->schema === 'sch'), $rbac, $rbac)
			->willReturn($entity);
	}//end ticketFound()

	/**
	 * A chat that already has a ticket is returned untouched.
	 *
	 * @return void
	 */
	public function testAChatWithATicketGetsNoSecond(): void {
		$this->inbound->expects($this->never())->method('receive');
		$conversation = ['ticket' => 't9'];

		$this->assertSame($conversation, $this->handover()->handOver(conversation: $conversation, conversationId: 'c1', email: 'a@b.nl'));
	}//end testAChatWithATicketGetsNoSecond()

	/**
	 * Handing over makes one ticket with the transcript and the visitor's address.
	 *
	 * @return void
	 */
	public function testHandOverMakesATicket(): void {
		$this->messages->expects($this->once())->method('ofChat')->with('c1')->willReturn([['body' => 'hi']]);
		$this->messages->method('firstQuestion')->willReturn('Question?');
		$this->messages->method('transcript')->willReturn('the transcript');
		$this->messages->method('now')->willReturn('2026-12-07T10:00:00+00:00');
		$this->inbound->expects($this->once())->method('receive')->with(
			[
				'channel'     => 'chat',
				'threadKey'   => 'conversation:c1',
				'title'       => 'Question?',
				'text'        => 'the transcript',
				'fromAddress' => 'a@b.nl',
			]
		)->willReturn(['ticket' => 't1', 'created' => true, 'status' => 'new']);

		$result = $this->handover()->handOver(conversation: ['ticket' => ''], conversationId: 'c1', email: 'a@b.nl');

		$this->assertSame('t1', $result['ticket']);
		$this->assertSame('2026-12-07T10:00:00+00:00', $result['handedOverAt']);
	}//end testHandOverMakesATicket()

	/**
	 * Without an address the message carries none.
	 *
	 * @return void
	 */
	public function testHandOverWithoutAnAddress(): void {
		$this->messages->method('ofChat')->willReturn([]);
		$this->messages->method('firstQuestion')->willReturn('Q');
		$this->messages->method('transcript')->willReturn('T');
		$this->inbound->expects($this->once())->method('receive')
			->with($this->callback(static fn (array $m): bool => array_key_exists('fromAddress', $m) === false))
			->willReturn(['ticket' => 't2', 'created' => true, 'status' => 'new']);

		$this->assertSame('t2', $this->handover()->handOver(conversation: [], conversationId: 'c1', email: '')['ticket']);
	}//end testHandOverWithoutAnAddress()

	/**
	 * A follow-up with nothing to say does nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyFollowUpDoesNothing(): void {
		$this->inbound->expects($this->never())->method('receive');
		$this->objects->expects($this->never())->method('find');

		$this->handover()->followUp(conversationId: 'c1', ticketId: 't1', text: '', email: '');
	}//end testAnEmptyFollowUpDoesNothing()

	/**
	 * A follow-up without an address is added to the ticket and the ticket is not changed.
	 *
	 * @return void
	 */
	public function testAFollowUpWithoutAnAddress(): void {
		$this->inbound->expects($this->once())->method('receive')
			->with(['channel' => 'chat', 'threadKey' => 'conversation:c1', 'text' => 'more'])
			->willReturn(['ticket' => 't1', 'created' => false, 'status' => 'new']);
		$this->objects->expects($this->never())->method('find');

		$this->handover()->followUp(conversationId: 'c1', ticketId: 't1', text: 'more', email: '');
	}//end testAFollowUpWithoutAnAddress()

	/**
	 * A follow-up with an address adds the address line and records the address on the ticket.
	 *
	 * @return void
	 */
	public function testAFollowUpWithAnAddressUpdatesTheTicket(): void {
		$this->inbound->expects($this->once())->method('receive')->with(
			[
				'channel'     => 'chat',
				'threadKey'   => 'conversation:c1',
				'text'        => "more\nEmail address to answer at: a@b.nl",
				'fromAddress' => 'a@b.nl',
			]
		)->willReturn(['ticket' => 't1', 'created' => false, 'status' => 'new']);
		$this->ticketFound(
			data: ['@self' => [], 'id' => 'x', 'uuid' => 't1', 'ticketType' => 'complaint', 'channelMetadata' => ['mailbox' => 'm']],
			rbac: false
		);
		$this->tickets->expects($this->once())->method('save')->with(
			'complaint',
			['ticketType' => 'complaint', 'channelMetadata' => ['mailbox' => 'm', 'fromAddress' => 'a@b.nl']],
			't1'
		)->willReturn(new \stdClass());

		$this->handover()->followUp(conversationId: 'c1', ticketId: 't1', text: 'more', email: 'a@b.nl');
	}//end testAFollowUpWithAnAddressUpdatesTheTicket()

	/**
	 * Only an address: the metadata is made when the ticket had none, the type defaults to request.
	 *
	 * @return void
	 */
	public function testAnAddressOnlyFollowUpOnATicketWithoutMetadata(): void {
		$this->inbound->expects($this->once())->method('receive')
			->with($this->callback(static fn (array $m): bool => $m['text'] === 'Email address to answer at: a@b.nl'))
			->willReturn(['ticket' => 't1', 'created' => false, 'status' => 'new']);
		$this->ticketFound(data: ['channelMetadata' => 'bad'], rbac: false);
		$this->tickets->expects($this->once())->method('save')
			->with('request', ['channelMetadata' => ['fromAddress' => 'a@b.nl']], 't1')
			->willReturn(new \stdClass());

		$this->handover()->followUp(conversationId: 'c1', ticketId: 't1', text: '', email: 'a@b.nl');
	}//end testAnAddressOnlyFollowUpOnATicketWithoutMetadata()

	/**
	 * Taking the ticket assigns it and puts it in progress, through the RBAC checks.
	 *
	 * @return void
	 */
	public function testAssignTicket(): void {
		$this->ticketFound(data: ['ticketType' => 'request', 'status' => 'new'], rbac: true);
		$this->tickets->expects($this->once())->method('save')
			->with('request', ['ticketType' => 'request', 'status' => 'in_progress', 'assignee' => 'bob'], 't1')
			->willReturn(new \stdClass());

		$this->handover()->assignTicket(ticketId: 't1', userId: 'bob');
	}//end testAssignTicket()

	/**
	 * A ticket that is not there is refused with 404, not logged.
	 *
	 * @return void
	 */
	public function testAMissingTicketIsRefusedWith404(): void {
		$this->objects->method('find')->willReturn(null);
		$this->logger->expects($this->never())->method('error');
		$this->tickets->expects($this->never())->method('save');

		try {
			$this->handover()->assignTicket(ticketId: 't1', userId: 'bob');
			$this->fail('Expected a refusal');
		} catch (WebChatRefusal $e) {
			$this->assertSame(404, $e->getStatus());
		}
	}//end testAMissingTicketIsRefusedWith404()

	/**
	 * A failing write is logged and refused with 503.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsRefusedWith503(): void {
		$this->ticketFound(data: [], rbac: true);
		$this->tickets->method('save')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error');

		try {
			$this->handover()->assignTicket(ticketId: 't1', userId: 'bob');
			$this->fail('Expected a refusal');
		} catch (WebChatRefusal $e) {
			$this->assertSame(503, $e->getStatus());
		}
	}//end testAFailingWriteIsRefusedWith503()
}//end class
