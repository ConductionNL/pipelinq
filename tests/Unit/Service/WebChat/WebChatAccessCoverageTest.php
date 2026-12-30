<?php

/**
 * Coverage tests for WebChatAccess — the refusals a visitor or agent request
 * meets before it reaches a conversation.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebChat
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use OCA\Pipelinq\Service\WebChat\WebChatAccess;
use OCA\Pipelinq\Service\WebChat\WebChatRefusal;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for WebChatAccess.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatAccess::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebChat\WebChatRefusal::class)]
class WebChatAccessCoverageTest extends TestCase {

	/**
	 * The store mock.
	 *
	 * @var WebChatStore&MockObject
	 */
	private WebChatStore&MockObject $store;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The random mock.
	 *
	 * @var ISecureRandom&MockObject
	 */
	private ISecureRandom&MockObject $random;

	/**
	 * The access under test.
	 *
	 * @var WebChatAccess
	 */
	private WebChatAccess $access;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(WebChatStore::class);
		$this->store->method('idOf')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->random = $this->createMock(ISecureRandom::class);
		$this->access = new WebChatAccess($this->store, $this->logger, $this->random);
	}//end setUp()

	/**
	 * Assert a callable is refused with a message and status.
	 *
	 * @param callable $call The call.
	 * @param string $message The message.
	 * @param int $status The status.
	 *
	 * @return void
	 */
	private function assertRefused(callable $call, string $message, int $status): void {
		try {
			$call();
			$this->fail('expected WebChatRefusal');
		} catch (WebChatRefusal $e) {
			$this->assertSame($message, $e->getMessage());
			$this->assertSame($status, $e->getStatus());
		}
	}//end assertRefused()

	/**
	 * A secret is 48 alphanumerics from the secure random; its hash is sha256.
	 *
	 * @return void
	 */
	public function testSecretAndHash(): void {
		$this->random->expects($this->once())->method('generate')
			->with(48, ISecureRandom::CHAR_ALPHANUMERIC)->willReturn('s3cret');

		$this->assertSame('s3cret', $this->access->newSecret());
		$this->assertSame(hash('sha256', 'abc'), $this->access->hashOf('abc'));
	}//end testSecretAndHash()

	/**
	 * An active channel is returned; an unknown one is 404; an unreadable store is 503 and logged.
	 *
	 * @return void
	 */
	public function testChannelOrRefuse(): void {
		$this->store->method('activeChannel')->willReturnCallback(
			static function (string $token): ?array {
				if ($token === 'broken') {
					throw new RuntimeException('db down');
				}

				return ($token === 'tok' ? ['id' => 'ch-1'] : null);
			}
		);

		$this->assertSame(['id' => 'ch-1'], $this->access->channelOrRefuse('tok'));
		$this->assertRefused(fn () => $this->access->channelOrRefuse('nope'), 'This chat is not available.', 404);

		$this->logger->expects($this->once())->method('error')
			->with('Pipelinq web chat: channels cannot be read', ['exception' => 'db down']);
		$this->assertRefused(fn () => $this->access->channelOrRefuse('broken'), 'The chat is not available right now.', 503);
	}//end testChannelOrRefuse()

	/**
	 * Data provider: conversations that are not this channel's chat.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>|null, 2: string, 3: int}>
	 */
	public static function refusedChatProvider(): array {
		$hash = hash('sha256', 'good');
		$ok = ['channel' => 'chat', 'webChatChannel' => 'ch-1', 'visitorSecretHash' => $hash];
		return [
			'no conversation id' => ['', $ok, 'good', 404],
			'not found' => ['c-1', null, 'good', 404],
			'not a chat' => ['c-1', array_merge($ok, ['channel' => 'email']), 'good', 404],
			'other channel' => ['c-1', array_merge($ok, ['webChatChannel' => 'ch-2']), 'good', 404],
			'empty secret' => ['c-1', $ok, '', 403],
			'no stored hash' => ['c-1', array_merge($ok, ['visitorSecretHash' => '']), 'good', 403],
			'wrong secret' => ['c-1', $ok, 'bad', 403],
		];
	}//end refusedChatProvider()

	/**
	 * Each mismatch is refused; 404 for an unknown chat, 403 for a bad secret.
	 *
	 * @param string $conversationId The id asked for.
	 * @param array<string, mixed>|null $conversation What the store holds.
	 * @param string $secret The visitor secret.
	 * @param int $status The expected status.
	 *
	 * @return void
	 */
	#[DataProvider('refusedChatProvider')]
	public function testChatOrRefuseRefuses(string $conversationId, ?array $conversation, string $secret, int $status): void {
		$this->store->method('activeChannel')->willReturn(['id' => 'ch-1']);
		$this->store->method('conversation')->willReturn($conversation);
		if ($conversationId === '') {
			$this->store->expects($this->never())->method('conversation');
		}

		$this->assertRefused(
			fn () => $this->access->chatOrRefuse('tok', $conversationId, $secret),
			'This chat is not known.',
			$status
		);
	}//end testChatOrRefuseRefuses()

	/**
	 * The matching secret answers the channel and conversation.
	 *
	 * @return void
	 */
	public function testChatOrRefuseAccepts(): void {
		$conversation = ['channel' => 'chat', 'webChatChannel' => 'ch-1', 'visitorSecretHash' => hash('sha256', 'good')];
		$this->store->method('activeChannel')->willReturn(['id' => 'ch-1']);
		$this->store->expects($this->once())->method('conversation')->with('c-1')->willReturn($conversation);

		$this->assertSame([['id' => 'ch-1'], $conversation], $this->access->chatOrRefuse('tok', 'c-1', 'good'));
	}//end testChatOrRefuseAccepts()

	/**
	 * Readable chats are returned; missing or non-chat ones are 404; closed ones 409 for the open variant.
	 *
	 * @return void
	 */
	public function testReadableAndOpenReadable(): void {
		$this->store->method('readableConversation')->willReturnCallback(
			static fn (string $id): ?array => [
				'open' => ['channel' => 'chat'],
				'closed' => ['channel' => 'chat', 'status' => 'closed'],
				'mail' => ['channel' => 'email'],
			][$id] ?? null
		);

		$this->assertSame(['channel' => 'chat'], $this->access->readableOrRefuse('open'));
		$this->assertSame(['channel' => 'chat'], $this->access->openReadableOrRefuse('open'));
		$this->assertSame('closed', $this->access->readableOrRefuse('closed')['status']);
		$this->assertRefused(fn () => $this->access->readableOrRefuse('missing'), 'This chat is not known.', 404);
		$this->assertRefused(fn () => $this->access->readableOrRefuse('mail'), 'This chat is not known.', 404);
		$this->assertRefused(fn () => $this->access->openReadableOrRefuse('closed'), 'This chat has ended.', 409);
	}//end testReadableAndOpenReadable()
}//end class
