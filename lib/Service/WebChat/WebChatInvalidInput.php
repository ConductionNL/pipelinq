<?php

/**
 * The visitor or colleague sent something the chat cannot take.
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
 * @spec openspec/specs/web-chat-and-handover/spec.md#requirement-a-visitor-chats-without-an-account-req-wch-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\WebChat;

/**
 * A refusal for input the chat cannot take: an invalid address or an empty message (400).
 *
 * @spec openspec/specs/web-chat-and-handover/spec.md#requirement-a-visitor-chats-without-an-account-req-wch-002
 */
class WebChatInvalidInput extends WebChatRefusal {

	/**
	 * Constructor.
	 *
	 * @param string $message The message the window may show.
	 * @param int    $status  The HTTP status, 400 unless the answer is more specific.
	 */
	public function __construct(string $message, int $status=400) {
		parent::__construct(message: $message, status: $status);
	}//end __construct()
}//end class
