<?php

/**
 * Coverage tests for ReadsMetaConversations — the conversations request and
 * the visitor-message read, through the two Meta adapters that use it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/inbound-ticket-intake/spec.md#requirement-facebook-and-instagram-messages-reach-the-queue-req-itq-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\FacebookPageAdapter;
use OCA\Pipelinq\Service\Social\InstagramBusinessAdapter;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for ReadsMetaConversations.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Social\ReadsMetaConversations::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\FacebookPageAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\InstagramBusinessAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\AbstractSocialAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
class ReadsMetaConversationsCoverageTest extends TestCase {

	/**
	 * The Facebook adapter over a mocked gateway.
	 *
	 * @return FacebookPageAdapter
	 */
	private function facebook(): FacebookPageAdapter {
		return new FacebookPageAdapter($this->createMock(SocialBrokerGateway::class));
	}//end facebook()

	/**
	 * Without a page id there is nothing to ask for.
	 *
	 * @return void
	 */
	public function testConversationsCallNeedsAPageId(): void {
		$this->assertNull($this->facebook()->conversationsCall(['externalAccountId' => '  ']));
		$this->assertNull($this->facebook()->conversationsCall([]));
	}//end testConversationsCallNeedsAPageId()

	/**
	 * The request is a GET on the pinned Graph version, the page id is encoded,
	 * and the platform is the adapter's own.
	 *
	 * @return void
	 */
	public function testConversationsCallShape(): void {
		$call = $this->facebook()->conversationsCall(['externalAccountId' => ' page/1 ']);

		$this->assertNotNull($call);
		$this->assertSame('GET', $call->method);
		$this->assertSame(
			'/v21.0/page%2F1/conversations?platform=messenger&limit=25'
			. '&fields=id%2Cupdated_time%2Cmessages.limit%2810%29%7Bid%2Cmessage%2Ccreated_time%2Cfrom%7D',
			$call->path
		);
		$this->assertSame([], $call->payload);

		$instagram = new InstagramBusinessAdapter($this->createMock(SocialBrokerGateway::class));
		$this->assertStringContainsString('platform=instagram&', $instagram->conversationsCall(['externalAccountId' => 'ig'])->path);
	}//end testConversationsCallShape()

	/**
	 * Only visitor messages with sender, text and time are kept, oldest first;
	 * the page's own messages, conversations without id and non-list values
	 * are skipped.
	 *
	 * @return void
	 */
	public function testVisitorMessagesFiltersAndSorts(): void {
		$payload = [
			'data' => [
				'not a conversation',
				['messages' => ['data' => [['id' => 'm0', 'message' => 'no conv id', 'created_time' => '2026-01-01T10:00:00+0000', 'from' => ['id' => 'u1']]]]],
				[
					'id' => 'c1',
					'messages' => [
						'data' => [
							['id' => 'm2', 'message' => ' later ', 'created_time' => '2026-01-02T10:00:00+0000', 'from' => ['id' => 'u1', 'name' => 'Ann']],
							['id' => 'm-page', 'message' => 'reply', 'created_time' => '2026-01-01T11:00:00+0000', 'from' => ['id' => 'page-1', 'name' => 'Us']],
							['id' => 'm-empty', 'message' => '  ', 'created_time' => '2026-01-01T11:00:00+0000', 'from' => ['id' => 'u1']],
							['id' => 'm-notime', 'message' => 'x', 'created_time' => 'not a time', 'from' => ['id' => 'u1']],
							['id' => 'm-nofrom', 'message' => 'x', 'created_time' => '2026-01-01T11:00:00+0000', 'from' => 'u1'],
							'not a message',
						],
					],
				],
				['id' => 'c2', 'messages' => ['data' => 'not a list']],
				[
					'id' => 'c3',
					'messages' => [
						'data' => [
							['message' => 'earlier', 'created_time' => '2026-01-01T09:00:00+0000', 'from' => ['id' => 'u2', 'username' => 'bob_ig']],
						],
					],
				],
			],
		];

		$out = $this->facebook()->visitorMessages($payload, ['externalAccountId' => 'page-1']);

		$this->assertSame(
			[
				[
					'conversationId' => 'c3',
					'messageId' => '',
					'text' => 'earlier',
					'fromId' => 'u2',
					'fromName' => 'bob_ig',
					'createdAt' => strtotime('2026-01-01T09:00:00+0000'),
				],
				[
					'conversationId' => 'c1',
					'messageId' => 'm2',
					'text' => 'later',
					'fromId' => 'u1',
					'fromName' => 'Ann',
					'createdAt' => strtotime('2026-01-02T10:00:00+0000'),
				],
			],
			$out
		);
	}//end testVisitorMessagesFiltersAndSorts()

	/**
	 * A payload whose data is not a list reads as no messages.
	 *
	 * @return void
	 */
	public function testVisitorMessagesOnMalformedPayload(): void {
		$this->assertSame([], $this->facebook()->visitorMessages(['data' => 'x'], []));
		$this->assertSame([], $this->facebook()->visitorMessages([], []));
	}//end testVisitorMessagesOnMalformedPayload()
}//end class
