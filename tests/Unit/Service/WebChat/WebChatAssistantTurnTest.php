<?php

/**
 * WebChatAssistantTurn: an assistant that gives no answer.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use OCA\Pipelinq\Service\WebChat\ChatAssistant;
use OCA\Pipelinq\Service\WebChat\WebChatAssistantTurn;
use OCA\Pipelinq\Service\WebChat\WebChatMessages;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The assistant turn over mocked collaborators.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatAssistantTurn::class)]
class WebChatAssistantTurnTest extends TestCase {

	/**
	 * Without an answer the conversation is marked failed and nothing is stored.
	 *
	 * @return void
	 */
	public function testNoAnswerMarksTheConversationFailed(): void {
		$assistant = $this->createMock(ChatAssistant::class);
		$assistant->expects($this->once())->method('ask')
			->with('ch-1', 'Waar is mijn pakket?', 'nl', 'tok-1')
			->willReturn(null);
		$store = $this->createMock(WebChatStore::class);
		$store->method('idOf')->willReturn('ch-1');
		$store->expects($this->never())->method('addMessage');

		$conversation = (new WebChatAssistantTurn($assistant, $store, $this->createMock(WebChatMessages::class)))->answer(
			channel: ['id' => 'ch-1'],
			conversation: ['assistantToken' => 'tok-1', 'unsourcedAnswers' => 2],
			conversationId: 'conv-1',
			question: ['text' => 'Waar is mijn pakket?', 'locale' => 'nl']
		);

		$this->assertSame(['assistantToken' => 'tok-1', 'unsourcedAnswers' => 2, 'assistantFailed' => true], $conversation);
	}//end testNoAnswerMarksTheConversationFailed()
}//end class
