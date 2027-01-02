<?php

/**
 * Contract of the colleague side of the web chat
 *
 * The calls a colleague makes on a chat: read it, take it, answer it, end it.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use OCA\Pipelinq\Service\WebChat\WebChatRefusal;

/**
 * the colleague side of the web chat
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WebChatAgentInterface {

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
	public function requireReadableChat(string $conversationId): void;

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
	public function agentView(string $conversationId): array;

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
	public function take(string $conversationId, string $userId): array;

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
	public function reply(string $conversationId, string $userId, string $displayName, string $text): array;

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
	public function end(string $conversationId): array;
}//end interface
