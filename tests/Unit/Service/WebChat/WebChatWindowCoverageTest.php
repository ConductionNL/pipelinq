<?php

/**
 * What a website chat's windows show: the visitor's state and messages, the colleague's thread, the start mode.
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

use OCA\Pipelinq\Service\RoutingService;
use OCA\Pipelinq\Service\WebChat\ChatAssistant;
use OCA\Pipelinq\Service\WebChat\WebChatMessages;
use OCA\Pipelinq\Service\WebChat\WebChatWindow;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * WebChatWindow with an in-memory store and mocked message views, assistant and routing.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatWindow::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebChat\WebChatStore::class)]
class WebChatWindowCoverageTest extends TestCase {

	/**
	 * The in-memory store.
	 *
	 * @var FakeWebChatStore
	 */
	private FakeWebChatStore $store;

	/**
	 * The message views.
	 *
	 * @var WebChatMessages&MockObject
	 */
	private WebChatMessages $messages;

	/**
	 * The assistant.
	 *
	 * @var ChatAssistant&MockObject
	 */
	private ChatAssistant $assistant;

	/**
	 * The routing service.
	 *
	 * @var RoutingService&MockObject
	 */
	private RoutingService $routing;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store     = new FakeWebChatStore();
		$this->messages  = $this->createMock(originalClassName: WebChatMessages::class);
		$this->assistant = $this->createMock(originalClassName: ChatAssistant::class);
		$this->routing   = $this->createMock(originalClassName: RoutingService::class);
		$this->messages->method('view')->willReturnCallback(
			static fn (array $message, bool $showAgentName): array => [
				'body' => $message['body'],
				'name' => $showAgentName,
			]
		);
		$this->messages->method('threadLine')->willReturnCallback(
			static fn (array $message): array => ['line' => $message['body']]
		);
	}//end setUp()

	/**
	 * The window under test.
	 *
	 * @return WebChatWindow
	 */
	private function window(): WebChatWindow {
		return new WebChatWindow(
			store: $this->store,
			messages: $this->messages,
			assistant: $this->assistant,
			routing: $this->routing,
		);
	}//end window()

	/**
	 * Add three messages to conv-1 and one to another chat.
	 *
	 * @return void
	 */
	private function seedMessages(): void {
		$this->store->messages = [
			['conversationId' => 'conv-1', 'body' => 'a', 'sentAt' => '2026-01-01T10:00:00+00:00'],
			['conversationId' => 'conv-1', 'body' => 'b', 'sentAt' => '2026-01-01T10:01:00+00:00'],
			['conversationId' => 'conv-2', 'body' => 'x', 'sentAt' => '2026-01-01T10:01:30+00:00'],
			['conversationId' => 'conv-1', 'body' => 'c', 'sentAt' => '2026-01-01T10:02:00+00:00'],
		];
	}//end seedMessages()

	/**
	 * Without a since, every message of the chat is shown; the offline text comes from the channel.
	 *
	 * @return void
	 */
	public function testVisitorViewShowsAllMessagesAndReadsTheStoredConversation(): void {
		$this->seedMessages();
		$this->store->conversations['conv-1'] = ['status' => 'closed'];

		$view = $this->window()->visitorView(
			channel: ['offlineText' => 'Mail ons', 'showAgentFirstName' => true],
			conversationId: 'conv-1',
			since: '',
		);

		self::assertSame('closed', $view['state']);
		self::assertSame(
			[['body' => 'a', 'name' => true], ['body' => 'b', 'name' => true], ['body' => 'c', 'name' => true]],
			$view['messages']
		);
		self::assertSame('Mail ons', $view['offlineText']);
	}//end testVisitorViewShowsAllMessagesAndReadsTheStoredConversation()

	/**
	 * With a since, only later messages are shown; showAgentFirstName must be exactly true.
	 *
	 * @return void
	 */
	public function testVisitorViewOnlyShowsMessagesAfterSince(): void {
		$this->seedMessages();

		$view = $this->window()->visitorView(
			channel: ['showAgentFirstName' => 'yes'],
			conversationId: 'conv-1',
			since: '2026-01-01T10:01:00+00:00',
			conversation: ['status' => 'assigned'],
		);

		self::assertSame('with-agent', $view['state']);
		self::assertSame([['body' => 'c', 'name' => false]], $view['messages']);
		self::assertSame('', $view['offlineText']);
	}//end testVisitorViewOnlyShowsMessagesAfterSince()

	/**
	 * A missing conversation is an open chat without a ticket: the start mode decides.
	 *
	 * @return void
	 */
	public function testVisitorViewOfUnknownConversationFallsBackToStartMode(): void {
		$this->assistant->method('answersFor')->willReturn(true);

		$view = $this->window()->visitorView(channel: [], conversationId: 'nope', since: '');

		self::assertSame('assistant', $view['state']);
		self::assertSame([], $view['messages']);
	}//end testVisitorViewOfUnknownConversationFallsBackToStartMode()

	/**
	 * A handed-over chat waits until the channel's wait is over, then turns offline.
	 *
	 * @return void
	 */
	public function testHandedOverChatWaitsThenGoesOffline(): void {
		$this->messages->method('secondsSince')->willReturnMap(
			[
				['t-recent', 59],
				['t-exact', 60],
				['t-old', 500],
				['', -1],
			]
		);
		$channel = ['waitSeconds' => 60];
		$window  = $this->window();

		$state = static fn (array $conversation): string => $window->visitorView(
			channel: $channel,
			conversationId: 'conv-1',
			since: '',
			conversation: $conversation,
		)['state'];

		self::assertSame('waiting', $state(['ticket' => 't', 'handedOverAt' => 't-recent']));
		self::assertSame('offline', $state(['ticket' => 't', 'handedOverAt' => 't-exact']));
		self::assertSame('offline', $state(['ticket' => 't', 'handedOverAt' => 't-old']));
		self::assertSame('waiting', $state(['ticket' => 't']));
	}//end testHandedOverChatWaitsThenGoesOffline()

	/**
	 * Without waitSeconds on the channel, the default wait of 180 seconds applies.
	 *
	 * @return void
	 */
	public function testHandedOverChatUsesTheDefaultWait(): void {
		$this->messages->method('secondsSince')->willReturnMap(
			[
				['t-179', 179],
				['t-180', 180],
			]
		);
		$window = $this->window();

		$state = static fn (string $at): string => $window->visitorView(
			channel: [],
			conversationId: 'conv-1',
			since: '',
			conversation: ['status' => 'open', 'ticket' => 'ticket-1', 'handedOverAt' => $at],
		)['state'];

		self::assertSame(180, WebChatWindow::DEFAULT_WAIT);
		self::assertSame('waiting', $state('t-179'));
		self::assertSame('offline', $state('t-180'));
	}//end testHandedOverChatUsesTheDefaultWait()

	/**
	 * The colleague's view reads status, assignee and ticket, defaulting each, and draws every thread line.
	 *
	 * @return void
	 */
	public function testAgentView(): void {
		$this->seedMessages();

		$view = $this->window()->agentView(
			conversationId: 'conv-1',
			conversation: ['status' => 'assigned', 'assignedTo' => 'alice', 'ticket' => 'ticket-9'],
		);
		self::assertSame(
			[
				'conversation' => 'conv-1',
				'status'       => 'assigned',
				'assignedTo'   => 'alice',
				'ticket'       => 'ticket-9',
				'messages'     => [['line' => 'a'], ['line' => 'b'], ['line' => 'c']],
			],
			$view
		);

		$empty = $this->window()->agentView(conversationId: 'conv-3', conversation: []);
		self::assertSame('open', $empty['status']);
		self::assertSame('', $empty['assignedTo']);
		self::assertSame('', $empty['ticket']);
		self::assertSame([], $empty['messages']);
	}//end testAgentView()

	/**
	 * The assistant answers first when it is on; routing is then not asked.
	 *
	 * @return void
	 */
	public function testStartModeAssistant(): void {
		$this->assistant->expects(self::once())->method('answersFor')->with(['assistantEnabled' => true])->willReturn(true);
		$this->routing->expects(self::never())->method('filterByAvailability');

		self::assertSame('assistant', $this->window()->startMode(channel: ['assistantEnabled' => true]));
	}//end testStartModeAssistant()

	/**
	 * Without agent profiles a colleague is assumed to pick up, without asking routing.
	 *
	 * @return void
	 */
	public function testStartModePersonWhenNoProfilesAreKept(): void {
		$this->assistant->method('answersFor')->willReturn(false);
		$this->routing->expects(self::never())->method('filterByAvailability');

		self::assertSame('person', $this->window()->startMode(channel: []));
	}//end testStartModePersonWhenNoProfilesAreKept()

	/**
	 * With profiles, routing decides whether any colleague is available.
	 *
	 * @return void
	 */
	public function testStartModeAsksRoutingForAvailableProfiles(): void {
		$this->assistant->method('answersFor')->willReturn(false);
		$this->store->profiles = [['user' => 'alice'], ['user' => 'bob']];
		$this->routing->expects(self::exactly(2))
			->method('filterByAvailability')
			->with($this->store->profiles)
			->willReturnOnConsecutiveCalls([['user' => 'bob']], []);

		$window = $this->window();
		self::assertSame('person', $window->startMode(channel: []));
		self::assertSame('offline', $window->startMode(channel: []));
	}//end testStartModeAsksRoutingForAvailableProfiles()
}//end class
