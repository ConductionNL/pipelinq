<?php

/**
 * WebChatMessages: new rows, how a window and a thread show them, the transcript and idle time.
 *
 * @category Test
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
 *
 * @spec openspec/specs/web-chat-and-handover/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use DateTimeImmutable;
use OCA\Pipelinq\Service\WebChat\WebChatMessages;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for {@see WebChatMessages}.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatMessages::class)]
class WebChatMessagesCoverageTest extends TestCase {

	/**
	 * The store, mocked.
	 *
	 * @var WebChatStore&MockObject
	 */
	private WebChatStore $store;

	/**
	 * The clock, mocked.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $time;

	/**
	 * The subject.
	 *
	 * @var WebChatMessages
	 */
	private WebChatMessages $messages;

	/**
	 * Build the subject with a fixed clock at 2026-11-25T10:00:00+00:00.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(WebChatStore::class);
		$this->store->method('idOf')->willReturnCallback(fn (array $row): string => (string) ($row['id'] ?? ''));
		$this->time = $this->createMock(ITimeFactory::class);
		$now        = new DateTimeImmutable('2026-11-25T10:00:00+00:00');
		$this->time->method('getTime')->willReturn($now->getTimestamp());
		$this->time->method('getDateTime')->willReturn(new \DateTime('2026-11-25T10:00:00+00:00'));
		$this->messages = new WebChatMessages(store: $this->store, time: $this->time);
	}

	/**
	 * A new row is a delivered chat message stamped now.
	 *
	 * @return void
	 */
	public function testRowIsADeliveredChatMessageStampedNow(): void {
		$this->assertSame(
			[
				'conversationId' => 'c-1',
				'channel'        => 'chat',
				'direction'      => 'inbound',
				'body'           => 'Hallo',
				'deliveryStatus' => 'delivered',
				'metadata'       => ['author' => 'visitor'],
				'sentAt'         => '2026-11-25T10:00:00+00:00',
			],
			$this->messages->row(conversationId: 'c-1', direction: 'inbound', body: 'Hallo', metadata: ['author' => 'visitor'])
		);
	}

	/**
	 * An inbound message without metadata is the visitor's; non-array metadata is ignored.
	 *
	 * @return void
	 */
	public function testViewOfAnInboundMessageIsTheVisitors(): void {
		$view = $this->messages->view(
			message: ['id' => 'm-1', 'direction' => 'inbound', 'body' => 'Hi', 'sentAt' => 'T', 'metadata' => 'junk'],
			showAgentName: true
		);

		$this->assertSame(['id' => 'm-1', 'author' => 'visitor', 'body' => 'Hi', 'at' => 'T'], $view);
	}

	/**
	 * An assistant message carries its sources and disclosure.
	 *
	 * @return void
	 */
	public function testViewOfAnAssistantMessageCarriesSourcesAndDisclosure(): void {
		$view = $this->messages->view(
			message: ['id' => 'm-2', 'direction' => 'outbound', 'body' => 'Answer', 'metadata' => ['author' => 'assistant', 'sources' => [['title' => 'FAQ']], 'disclosure' => 'AI']],
			showAgentName: true
		);

		$this->assertSame('assistant', $view['author']);
		$this->assertSame([['title' => 'FAQ']], $view['sources']);
		$this->assertSame('AI', $view['disclosure']);
		$this->assertSame('', $view['at']);
		$this->assertArrayNotHasKey('agentName', $view);
	}

	/**
	 * An assistant message without sources gets empty ones.
	 *
	 * @return void
	 */
	public function testViewOfAnAssistantMessageWithoutSources(): void {
		$view = $this->messages->view(message: ['metadata' => ['author' => 'assistant']], showAgentName: false);

		$this->assertSame([], $view['sources']);
		$this->assertSame('', $view['disclosure']);
		$this->assertSame('', $view['body']);
	}

	/**
	 * An outbound message is the agent's; the first name shows only when asked and known.
	 *
	 * @return void
	 */
	public function testViewOfAnAgentMessageShowsTheFirstNameOnlyWhenAsked(): void {
		$message = ['id' => 'm-3', 'direction' => 'outbound', 'body' => 'Ik help u', 'metadata' => ['agentFirstName' => 'Marieke']];

		$this->assertSame('Marieke', $this->messages->view(message: $message, showAgentName: true)['agentName']);
		$this->assertArrayNotHasKey('agentName', $this->messages->view(message: $message, showAgentName: false));
		$this->assertSame('agent', $this->messages->view(message: $message, showAgentName: false)['author']);
		$this->assertArrayNotHasKey(
			'agentName',
			$this->messages->view(message: ['direction' => 'outbound', 'metadata' => ['agentFirstName' => '']], showAgentName: true)
		);
	}

	/**
	 * The first non-empty inbound message is the ticket title, else a default.
	 *
	 * @return void
	 */
	public function testFirstQuestion(): void {
		$this->assertSame(
			'Waar is mijn pakket?',
			$this->messages->firstQuestion(
				messages: [
					['direction' => 'outbound', 'body' => 'Welkom'],
					['direction' => 'inbound', 'body' => '   '],
					['direction' => 'inbound', 'body' => '  Waar is mijn pakket? '],
					['direction' => 'inbound', 'body' => 'Later'],
				]
			)
		);
		$this->assertSame('Website chat', $this->messages->firstQuestion(messages: [['direction' => 'outbound', 'body' => 'x'], []]));
	}

	/**
	 * The chat's messages come from the store.
	 *
	 * @return void
	 */
	public function testOfChatReadsTheStore(): void {
		$this->store->expects($this->once())->method('messages')->with('c-9')->willReturn([['id' => 'm-1']]);

		$this->assertSame([['id' => 'm-1']], $this->messages->ofChat(conversationId: 'c-9'));
	}

	/**
	 * A thread line says the side and who said it.
	 *
	 * @return void
	 */
	public function testThreadLine(): void {
		$visitor = $this->messages->threadLine(message: ['direction' => 'inbound', 'body' => 'Hoi']);
		$this->assertSame('them', $visitor['side']);
		$this->assertSame('Visitor', $visitor['authorName']);

		$agent = $this->messages->threadLine(message: ['direction' => 'outbound', 'metadata' => ['agentFirstName' => 'Joost']]);
		$this->assertSame('us', $agent['side']);
		$this->assertSame('Joost', $agent['authorName']);

		$anonymous = $this->messages->threadLine(message: ['direction' => 'outbound']);
		$this->assertSame('Colleague', $anonymous['authorName']);

		$assistant = $this->messages->threadLine(message: ['metadata' => ['author' => 'assistant']]);
		$this->assertSame('us', $assistant['side']);
		$this->assertSame('Assistant', $assistant['authorName']);

		$unknown = $this->messages->threadLine(message: ['metadata' => ['author' => 'robot']]);
		$this->assertSame('Visitor', $unknown['authorName']);
		$this->assertSame('us', $unknown['side']);
	}

	/**
	 * The transcript has one line per message, without agent names.
	 *
	 * @return void
	 */
	public function testTranscript(): void {
		$this->assertSame(
			"Visitor: Hoi\nAssistant: Hallo\nColleague: Ik neem het over\nVisitor: ?",
			$this->messages->transcript(
				messages: [
					['direction' => 'inbound', 'body' => ' Hoi '],
					['metadata' => ['author' => 'assistant'], 'body' => 'Hallo'],
					['direction' => 'outbound', 'body' => 'Ik neem het over', 'metadata' => ['agentFirstName' => 'Joost']],
					['metadata' => ['author' => 'robot'], 'body' => '?'],
				]
			)
		);
		$this->assertSame('', $this->messages->transcript(messages: []));
	}

	/**
	 * Seconds since a time, and whether the chat is idle.
	 *
	 * @return void
	 */
	public function testSecondsSinceAndIdle(): void {
		$this->assertSame(-1, $this->messages->secondsSince(value: null));
		$this->assertSame(-1, $this->messages->secondsSince(value: ''));
		$this->assertSame(-1, $this->messages->secondsSince(value: 'yesterday'));
		$this->assertSame(60, $this->messages->secondsSince(value: '2026-11-25T09:59:00+00:00'));

		$this->assertTrue($this->messages->idle(conversation: ['lastMessageAt' => '2026-11-25T09:30:00+00:00']));
		$this->assertFalse($this->messages->idle(conversation: ['lastMessageAt' => '2026-11-25T09:30:01+00:00']));
		$this->assertFalse($this->messages->idle(conversation: []));
	}

	/**
	 * Now is the clock's time as ISO 8601.
	 *
	 * @return void
	 */
	public function testNow(): void {
		$this->assertSame('2026-11-25T10:00:00+00:00', $this->messages->now());
	}
}
