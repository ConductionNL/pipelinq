<?php

/**
 * Behavioural tests for the OpensInboundTickets trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\InboundTicketService;
use OCA\Pipelinq\Service\OpensInboundTickets;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A message becomes a ticket through the intake service; no conversation or no intake means no ticket.
 */
#[CoversTrait(\OCA\Pipelinq\Service\OpensInboundTickets::class)]
class OpensInboundTicketsTest extends TestCase {

	/**
	 * Build a host over the given container and logger.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return object The host.
	 */
	private function host(ContainerInterface $container, LoggerInterface $logger): object {
		return new class($container, $logger) {
			use OpensInboundTickets;

			/**
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface    $logger    The logger.
			 */
			public function __construct(private ContainerInterface $container, private LoggerInterface $logger) {
			}

			/**
			 * @param string               $conversationId The conversation.
			 * @param array<string, mixed> $message        The message.
			 *
			 * @return string
			 */
			public function open(string $conversationId, array $message): string {
				return $this->openInboundTicket($conversationId, $message);
			}
		};
	}//end host()

	/**
	 * @return void
	 */
	public function testEmptyConversationOpensNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertSame('', $this->host($container, $this->createStub(LoggerInterface::class))->open('', ['channel' => 'sms']));
	}//end testEmptyConversationOpensNothing()

	/**
	 * @return void
	 */
	public function testMessageIsHandedToTheIntakeWithItsThreadKey(): void {
		$intake = $this->createMock(InboundTicketService::class);
		$intake->expects($this->once())->method('tryReceive')->with(
			['channel' => 'sms', 'threadKey' => 'conversation:c-1', 'body' => 'help']
		)->willReturn('ticket-9');
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($intake);

		$result = $this->host($container, $this->createStub(LoggerInterface::class))->open('c-1', ['channel' => 'sms', 'body' => 'help']);

		$this->assertSame('ticket-9', $result);
	}//end testMessageIsHandedToTheIntakeWithItsThreadKey()

	/**
	 * @return void
	 */
	public function testMessageFieldsOverrideTheDefaults(): void {
		$intake = $this->createMock(InboundTicketService::class);
		$intake->expects($this->once())->method('tryReceive')->with(
			['channel' => '', 'threadKey' => 'conversation:custom']
		)->willReturn('');
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($intake);

		$this->host($container, $this->createStub(LoggerInterface::class))->open('c-2', ['threadKey' => 'conversation:custom']);
	}//end testMessageFieldsOverrideTheDefaults()

	/**
	 * @return void
	 */
	public function testMissingIntakeIsLoggedAndOpensNothing(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no intake'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Inbound whatsapp message'),
			['exception' => 'no intake']
		);

		$this->assertSame('', $this->host($container, $logger)->open('c-3', ['channel' => 'whatsapp']));
	}//end testMissingIntakeIsLoggedAndOpensNothing()
}//end class
