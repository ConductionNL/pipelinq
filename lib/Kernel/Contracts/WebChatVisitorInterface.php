<?php

/**
 * Contract of the visitor side of the web chat
 *
 * The calls a visitor's chat window makes: start a chat, send a turn, poll for messages.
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
 * the visitor side of the web chat
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WebChatVisitorInterface {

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
	public function start(string $token): array;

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
	public function send(string $token, string $conversationId, string $secret, array $turn): array;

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
	public function poll(string $token, string $conversationId, string $secret, string $since=''): array;
}//end interface
