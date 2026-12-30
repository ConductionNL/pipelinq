<?php

/**
 * WebChatVisitorWrites: a refusal passes through, a failure becomes 503.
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

use OCA\Pipelinq\Service\MessagingServiceAccount;
use OCA\Pipelinq\Service\WebChat\WebChatRefusal;
use OCA\Pipelinq\Service\WebChat\WebChatVisitorWrites;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The visitor writes over a mocked service account.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatVisitorWrites::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebChat\WebChatRefusal::class)]
class WebChatVisitorWritesTest extends TestCase {

	/**
	 * A refusal raised inside the writes reaches the caller unchanged, not as a 503.
	 *
	 * @return void
	 */
	public function testARefusalPassesThroughUnchanged(): void {
		$refusal = new WebChatRefusal(message: 'The message is too long.', status: 413);
		$account = $this->createMock(MessagingServiceAccount::class);
		$account->method('runAs')->willThrowException($refusal);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		try {
			(new WebChatVisitorWrites($account, $logger))->run(writes: static fn (): array => []);
			$this->fail('The refusal was swallowed.');
		} catch (WebChatRefusal $e) {
			$this->assertSame($refusal, $e);
			$this->assertSame(413, $e->getStatus());
		}
	}//end testARefusalPassesThroughUnchanged()

	/**
	 * A failing write is logged and refused as unavailable.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsUnavailable(): void {
		$account = $this->createMock(MessagingServiceAccount::class);
		$account->method('runAs')->willThrowException(new RuntimeException('disk full'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq web chat: a visitor write failed', ['exception' => 'disk full']);

		try {
			(new WebChatVisitorWrites($account, $logger))->run(writes: static fn (): array => []);
			$this->fail('The failure was swallowed.');
		} catch (WebChatRefusal $e) {
			$this->assertSame(503, $e->getStatus());
			$this->assertSame('The chat is not available right now.', $e->getMessage());
		}
	}//end testAFailingWriteIsUnavailable()
}//end class
