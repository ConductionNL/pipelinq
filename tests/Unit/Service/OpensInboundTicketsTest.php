<?php

/**
 * Unit tests for the OpensInboundTickets trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\InboundTicketService;
use OCA\Pipelinq\Service\OpensInboundTickets;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An inbound message of a conversation goes to the ticket intake, threaded by its conversation.
 *
 * @spec exclude shared plumbing of the inbound channel services, no spec surface of its own.
 */
final class OpensInboundTicketsTest extends TestCase {

	/**
	 * A host using the trait over a container that answers the given intake, or throws.
	 *
	 * @param object|null          $intake The intake, or null for a container that cannot build it.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return object The host, with `open()`.
	 */
	private function host(?object $intake, ?LoggerInterface $logger=null): object {
		$container = $this->createMock(ContainerInterface::class);
		if ($intake === null) {
			$container->method('get')->willThrowException(new RuntimeException('not registered'));
		} else {
			$container->method('get')->with(InboundTicketService::class)->willReturn($intake);
		}

		return new class($container, ($logger ?? $this->createMock(LoggerInterface::class))) {
			use OpensInboundTickets;

			public function __construct(private ContainerInterface $container, private LoggerInterface $logger) {
			}

			public function open(string $conversationId, array $message): string {
				return $this->openInboundTicket($conversationId, $message);
			}
		};
	}//end host()

	/**
	 * A recording intake that answers a ticket id.
	 *
	 * @return object The intake.
	 */
	private static function intake(): object {
		return new class {
			/** @var array<int, array<string, mixed>> */
			public array $received = [];

			public function tryReceive(array $message): string {
				$this->received[] = $message;
				return 'ticket-9';
			}
		};
	}//end intake()

	/**
	 * The message reaches the intake with its channel and the conversation as thread key, and the ticket id comes back.
	 *
	 * @return void
	 */
	public function testMessageReachesTheIntakeThreadedByConversation(): void {
		$intake = self::intake();

		$this->assertSame('ticket-9', $this->host($intake)->open('conv-1', ['channel' => 'whatsapp', 'body' => 'Hallo']));
		$this->assertSame(
			[['channel' => 'whatsapp', 'threadKey' => 'conversation:conv-1', 'body' => 'Hallo']],
			$intake->received
		);
	}//end testMessageReachesTheIntakeThreadedByConversation()

	/**
	 * A message without a conversation opens nothing.
	 *
	 * @return void
	 */
	public function testNoConversationOpensNothing(): void {
		$intake = self::intake();

		$this->assertSame('', $this->host($intake)->open('', ['channel' => 'sms']));
		$this->assertSame([], $intake->received);
	}//end testNoConversationOpensNothing()

	/**
	 * Without a ticket intake the message is logged with its channel and opens nothing.
	 *
	 * @return void
	 */
	public function testMissingIntakeIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Inbound sms message: no ticket intake', ['exception' => 'not registered']);

		$this->assertSame('', $this->host(null, $logger)->open('conv-1', ['channel' => 'sms']));
	}//end testMissingIntakeIsLogged()
}//end class
