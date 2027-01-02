<?php

/**
 * A website chat: a visitor without an account, the assistant first, a colleague through the Queue.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebChat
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

namespace OCA\Pipelinq\Service\WebChat;

use OCA\Pipelinq\Kernel\Contracts\WebChatAgentInterface;
use OCA\Pipelinq\Kernel\Contracts\WebChatVisitorInterface;
use Override;

/**
 * The visitor side (start, send, poll) runs for an anonymous caller: it
 * proves a chat by the secret only the visitor's window holds, stores a hash
 * of that secret and no address, and writes as the messaging service account.
 * The colleague side (view, take, reply, end) runs as the colleague, through
 * OpenRegister's checks: a conversation the colleague may not read is not there.
 *
 * Who may reach a chat is WebChatAccess, what the windows show is
 * WebChatWindow, the message rows are WebChatMessages, and the handover to a
 * ticket in the Queue (D5) is WebChatHandover. This class runs the turns.
 *
 * @spec openspec/specs/web-chat-and-handover/spec.md#requirement-a-visitor-chats-without-an-account-req-wch-002
 */
class WebChatService implements WebChatVisitorInterface, WebChatAgentInterface {

	/**
	 * The longest message a chat keeps.
	 *
	 * @var int
	 */
	public const TEXT_LIMIT = 2000;

	/**
	 * Answers in a row without a source after which the assistant hands over (D5).
	 *
	 * @var int
	 */
	public const UNSOURCED_LIMIT = 2;

	/**
	 * Constructor.
	 *
	 * @param WebChatRecords       $records  The rows, messages, access checks and windows of a chat.
	 * @param WebChatHandover      $handover The ticket a chat becomes.
	 * @param WebChatVisitorWrites $writes   A visitor's writes, as the messaging service account.
	 * @param WebChatAssistantTurn $turns    The assistant's turn.
	 */
	public function __construct(
		private readonly WebChatRecords $records,
		private readonly WebChatHandover $handover,
		private readonly WebChatVisitorWrites $writes,
		private readonly WebChatAssistantTurn $turns,
	) {
	}//end __construct()

	/**
	 * Start a chat on an active channel.
	 *
	 * @param string $token The channel token.
	 *
	 * @return array{conversation: string, secret: string, mode: string, greeting: string, offlineText: string}
	 *
	 * @throws WebChatRefusal When the channel is not active or the chat cannot be stored.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-2.1
	 */
	#[Override]
	public function start(string $token): array {
		$channel = $this->records->access->channelOrRefuse(token: $token);
		$secret  = $this->records->access->newSecret();

		$conversation = $this->writes->run(writes: fn (): array => $this->openConversation(channel: $channel, secret: $secret));

		return [
			'conversation' => $this->records->store->idOf(row: $conversation),
			'secret'       => $secret,
			'mode'         => $this->records->window->startMode(channel: $channel),
			'greeting'     => (string)($channel['greeting'] ?? ''),
			'offlineText'  => (string)($channel['offlineText'] ?? ''),
		];
	}//end start()

	/**
	 * Store a new open chat conversation on a channel.
	 *
	 * @param array<string, mixed> $channel The active channel.
	 * @param string               $secret  The visitor's new chat secret.
	 *
	 * @return array<string, mixed> The stored conversation.
	 */
	private function openConversation(array $channel, string $secret): array {
		$now = $this->records->messages->now();

		return $this->records->store->saveConversation(
			conversation: [
				'channel'           => 'chat',
				'status'            => 'open',
				'webChatChannel'    => $this->records->store->idOf(row: $channel),
				'visitorSecretHash' => $this->records->access->hashOf(secret: $secret),
				'lastMessageAt'     => $now,
				'lastInboundAt'     => $now,
				'unsourcedAnswers'  => 0,
			]
		);
	}//end openConversation()

	/**
	 * A visitor's message, a request for a person, or an address to be answered at.
	 *
	 * @param string               $token          The channel token.
	 * @param string               $conversationId The chat.
	 * @param string               $secret         The visitor's chat secret.
	 * @param array<string, mixed> $turn           `text` (the message, '' for none), `email` (an address to be
	 *                                             answered at by mail, '' for none), `handover` (whether the
	 *                                             visitor asks for a person) and `locale` (their language).
	 *
	 * @return array{state: string, messages: list<array<string, mixed>>, offlineText: string}
	 *
	 * @throws WebChatRefusal When the chat is unknown, the secret is wrong, or the message is empty or invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.1
	 */
	#[Override]
	public function send(string $token, string $conversationId, string $secret, array $turn): array {
		[$channel, $conversation] = $this->records->access->chatOrRefuse(token: $token, conversationId: $conversationId, secret: $secret);
		if (($conversation['status'] ?? 'open') === 'closed') {
			throw new WebChatEnded();
		}

		$turn = $this->validTurn(turn: $turn);
		$this->writes->run(
			writes: function () use ($channel, $conversation, $conversationId, $turn): array {
				$this->visitorTurn(channel: $channel, conversation: $conversation, conversationId: $conversationId, turn: $turn);
				return [];
			}
		);

		return $this->records->window->visitorView(channel: $channel, conversationId: $conversationId, since: '');
	}//end send()

	/**
	 * Clean a visitor's turn and refuse an invalid or empty one.
	 *
	 * @param array<string, mixed> $turn The turn as sent: `text`, `email`, `handover`, `locale`.
	 *
	 * @return array{text: string, email: string, handover: bool, locale: string} The cleaned turn.
	 *
	 * @throws WebChatRefusal When the address is invalid or the turn is empty.
	 */
	private function validTurn(array $turn): array {
		$clean = [
			'text'     => mb_substr(trim((string)($turn['text'] ?? '')), 0, self::TEXT_LIMIT, 'UTF-8'),
			'email'    => trim((string)($turn['email'] ?? '')),
			'handover' => (($turn['handover'] ?? false) === true),
			'locale'   => (string)($turn['locale'] ?? 'nl'),
		];
		$this->refuseUnusableTurn(turn: $clean);

		return $clean;
	}//end validTurn()

	/**
	 * Refuse a turn with an invalid address or nothing in it.
	 *
	 * @param array{text: string, email: string, handover: bool, locale: string} $turn The cleaned turn; email is '' for none.
	 *
	 * @return void
	 *
	 * @throws WebChatRefusal When the address is invalid or the turn is empty.
	 */
	private function refuseUnusableTurn(array $turn): void {
		$email = $turn['email'];
		if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new WebChatInvalidInput(message: 'This email address is not valid.');
		}

		if ($turn['text'].$email === '' && $turn['handover'] === false) {
			throw new WebChatInvalidInput(message: 'Type a message first.');
		}
	}//end refuseUnusableTurn()

	/**
	 * The messages after a time and the state of the chat, for the visitor's window.
	 *
	 * @param string $token          The channel token.
	 * @param string $conversationId The chat.
	 * @param string $secret         The visitor's chat secret.
	 * @param string $since          The time of the last message the window has, '' for all.
	 *
	 * @return array{state: string, messages: list<array<string, mixed>>, offlineText: string}
	 *
	 * @throws WebChatRefusal When the chat is unknown or the secret is wrong.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-2.1
	 */
	#[Override]
	public function poll(string $token, string $conversationId, string $secret, string $since=''): array {
		[$channel, $conversation] = $this->records->access->chatOrRefuse(token: $token, conversationId: $conversationId, secret: $secret);
		if (($conversation['status'] ?? 'open') !== 'closed' && $this->records->messages->idle(conversation: $conversation) === true) {
			$conversation['status'] = 'closed';
			$this->writes->run(writes: fn (): array => $this->records->store->saveConversation(conversation: $conversation, id: $conversationId));
		}

		return $this->records->window->visitorView(channel: $channel, conversationId: $conversationId, since: $since, conversation: $conversation);
	}//end poll()

	/**
	 * Refuse unless the current colleague may read this chat: the per-object check of every colleague route.
	 *
	 * @param string $conversationId The chat.
	 *
	 * @return void
	 *
	 * @throws WebChatRefusal When they may not, or it is not a chat.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.2
	 */
	#[Override]
	public function requireReadableChat(string $conversationId): void {
		$this->records->access->readableOrRefuse(conversationId: $conversationId);
	}//end requireReadableChat()

	/**
	 * A chat as the colleague on its ticket sees it.
	 *
	 * @param string $conversationId The chat.
	 *
	 * @return array{conversation: string, status: string, assignedTo: string, ticket: string, messages: list<array<string, mixed>>}
	 *
	 * @throws WebChatRefusal When the colleague may not read this chat.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.2
	 */
	#[Override]
	public function agentView(string $conversationId): array {
		$conversation = $this->records->access->readableOrRefuse(conversationId: $conversationId);
		return $this->records->window->agentView(conversationId: $conversationId, conversation: $conversation);
	}//end agentView()

	/**
	 * The colleague takes the chat: the conversation and its ticket are theirs, and the ticket leaves the Queue.
	 *
	 * @param string $conversationId The chat.
	 * @param string $userId         The colleague.
	 *
	 * @return array{conversation: string, status: string, assignedTo: string, ticket: string, messages: list<array<string, mixed>>}
	 *
	 * @throws WebChatRefusal When the colleague may not read this chat or it has ended.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.2
	 */
	#[Override]
	public function take(string $conversationId, string $userId): array {
		$conversation = $this->records->access->openReadableOrRefuse(conversationId: $conversationId);
		$conversation['assignedTo'] = $userId;
		$conversation['status']     = 'assigned';
		$this->records->store->saveConversation(conversation: $conversation, id: $conversationId);

		$ticketId = (string)($conversation['ticket'] ?? '');
		if ($ticketId !== '') {
			$this->handover->assignTicket(ticketId: $ticketId, userId: $userId);
		}

		return $this->agentView(conversationId: $conversationId);
	}//end take()

	/**
	 * The colleague's answer, shown in the visitor's window.
	 *
	 * @param string $conversationId The chat.
	 * @param string $userId         The colleague.
	 * @param string $displayName    The colleague's name; the window shows the first name when the channel says so.
	 * @param string $text           The answer.
	 *
	 * @return array{conversation: string, status: string, assignedTo: string, ticket: string, messages: list<array<string, mixed>>}
	 *
	 * @throws WebChatRefusal When the colleague may not read this chat, it has ended, or the answer is empty.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.2
	 */
	#[Override]
	public function reply(string $conversationId, string $userId, string $displayName, string $text): array {
		$conversation = $this->records->access->openReadableOrRefuse(conversationId: $conversationId);
		$text         = mb_substr(trim($text), 0, self::TEXT_LIMIT, 'UTF-8');
		if ($text === '') {
			throw new WebChatInvalidInput(message: 'Type a message first.');
		}

		$firstName = trim((string)strtok(trim($displayName), ' '));
		$this->records->store->addMessage(
			message: $this->records->messages->row(
				conversationId: $conversationId,
				direction: 'outbound',
				body: $text,
				metadata: ['author' => 'agent', 'agent' => $userId, 'agentFirstName' => $firstName]
			)
		);
		$conversation['lastMessageAt'] = $this->records->messages->now();
		$this->records->store->saveConversation(conversation: $conversation, id: $conversationId);

		return $this->agentView(conversationId: $conversationId);
	}//end reply()

	/**
	 * The colleague ends the chat; the ticket stays as it is (D8).
	 *
	 * @param string $conversationId The chat.
	 *
	 * @return array{conversation: string, status: string, assignedTo: string, ticket: string, messages: list<array<string, mixed>>}
	 *
	 * @throws WebChatRefusal When the colleague may not read this chat.
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-3.2
	 */
	#[Override]
	public function end(string $conversationId): array {
		$conversation = $this->records->access->readableOrRefuse(conversationId: $conversationId);
		if (($conversation['status'] ?? 'open') !== 'closed') {
			$conversation['status'] = 'closed';
			$this->records->store->saveConversation(conversation: $conversation, id: $conversationId);
		}

		return $this->agentView(conversationId: $conversationId);
	}//end end()

	/**
	 * One visitor turn: store the message, then hand over or let the assistant answer.
	 *
	 * @param array<string, mixed> $channel        The channel.
	 * @param array<string, mixed> $conversation   The conversation.
	 * @param string               $conversationId Its id.
	 * @param array<string, mixed> $turn           `text`, `email`, `handover` and `locale`.
	 *
	 * @return void
	 */
	private function visitorTurn(array $channel, array $conversation, string $conversationId, array $turn): void {
		$this->storeInbound(conversationId: $conversationId, text: $turn['text']);
		$conversation = $this->stamped(conversation: $conversation, hasText: $turn['text'] !== '');
		$ticketId     = (string)($conversation['ticket'] ?? '');
		if ($ticketId !== '') {
			$this->handover->followUp(conversationId: $conversationId, ticketId: $ticketId, text: $turn['text'], email: $turn['email']);
			$this->records->store->saveConversation(conversation: $conversation, id: $conversationId);
			return;
		}

		$visit        = ['channel' => $channel, 'conversationId' => $conversationId, 'turn' => $turn];
		$conversation = $this->answerOrHandOver(visit: $visit, conversation: $conversation);
		$this->records->store->saveConversation(conversation: $conversation, id: $conversationId);
	}//end visitorTurn()

	/**
	 * Store the visitor's text as an inbound message; nothing for an empty text.
	 *
	 * @param string $conversationId Its conversation.
	 * @param string $text           The visitor's text.
	 *
	 * @return void
	 */
	private function storeInbound(string $conversationId, string $text): void {
		if ($text === '') {
			return;
		}

		$this->records->store->addMessage(
			message: $this->records->messages->row(
				conversationId: $conversationId,
				direction: 'inbound',
				body: $text,
				metadata: ['author' => 'visitor']
			)
		);
	}//end storeInbound()

	/**
	 * Stamp the conversation's last-message time, and its last-inbound time when the visitor wrote.
	 *
	 * @param array<string, mixed> $conversation The conversation.
	 * @param bool                 $hasText      Whether the visitor wrote text.
	 *
	 * @return array<string, mixed>
	 */
	private function stamped(array $conversation, bool $hasText): array {
		$now = $this->records->messages->now();
		if ($hasText === true) {
			$conversation['lastInboundAt'] = $now;
		}

		$conversation['lastMessageAt'] = $now;

		return $conversation;
	}//end stamped()

	/**
	 * Let the assistant answer a turn without a ticket, or hand the conversation to a person.
	 *
	 * @param array<string, mixed> $visit        `channel`, `conversationId` and the visitor `turn`.
	 * @param array<string, mixed> $conversation The conversation.
	 *
	 * @return array<string, mixed> The conversation after the answer or the hand-over.
	 */
	private function answerOrHandOver(array $visit, array $conversation): array {
		$toPerson = $this->wantsPerson(visit: $visit);
		if ($toPerson === false && $visit['turn']['text'] !== '') {
			$conversation = $this->answerFor(visit: $visit, conversation: $conversation);
			$toPerson     = $this->unanswered(conversation: $conversation);
			unset($conversation['assistantFailed']);
		}

		if ($toPerson === true) {
			$conversation = $this->handover->handOver(conversation: $conversation, conversationId: $visit['conversationId'], email: $visit['turn']['email']);
		}

		return $conversation;
	}//end answerOrHandOver()

	/**
	 * Whether the visitor asked for a person, left an email, or the channel has no assistant.
	 *
	 * @param array<string, mixed> $visit The visit.
	 *
	 * @return bool
	 */
	private function wantsPerson(array $visit): bool {
		return $visit['turn']['handover'] === true || $visit['turn']['email'] !== '' || $this->turns->answersFor(channel: $visit['channel']) === false;
	}//end wantsPerson()

	/**
	 * Let the assistant answer the visitor's text.
	 *
	 * @param array<string, mixed> $visit        The visit.
	 * @param array<string, mixed> $conversation The conversation.
	 *
	 * @return array<string, mixed> The conversation with the answer.
	 */
	private function answerFor(array $visit, array $conversation): array {
		return $this->turns->answer(
			channel: $visit['channel'],
			conversation: $conversation,
			conversationId: $visit['conversationId'],
			question: ['text' => $visit['turn']['text'], 'locale' => $visit['turn']['locale']]
		);
	}//end answerFor()

	/**
	 * Whether the assistant's answers ran out of sources or the assistant failed.
	 *
	 * @param array<string, mixed> $conversation The conversation after an answer.
	 *
	 * @return bool
	 */
	private function unanswered(array $conversation): bool {
		return (int)($conversation['unsourcedAnswers'] ?? 0) >= self::UNSOURCED_LIMIT || ($conversation['assistantFailed'] ?? false) === true;
	}//end unanswered()
}//end class
