<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport;

use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Service\Marketing\Transport\MailAddressing;
use OCA\Pipelinq\Service\Marketing\Transport\MailContent;
use OCA\Pipelinq\Service\Marketing\Transport\RenderedMail;
use OCA\Pipelinq\Service\Marketing\Transport\TransportDispatcher;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The adapter of a transport kind sends the mail; a kind nobody knows is refused and logged.
 *
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\Transport\TransportDispatcher::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\InstanceMailerTransport::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\MailAccountTransport::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\ConnectorSourceTransport::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\MailAddressing::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\MailContent::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\RenderedMail::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\Transport\SendResult::class)]
class TransportDispatcherTest extends TestCase {

	private IMailer&MockObject $mailer;

	private LoggerInterface&MockObject $logger;

	private ContainerInterface&MockObject $container;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mailer    = $this->createMock(IMailer::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willThrowException(new RuntimeException('not available'));
	}//end setUp()

	/**
	 * The dispatcher under test.
	 *
	 * @return TransportDispatcher
	 */
	private function dispatcher(): TransportDispatcher {
		return new TransportDispatcher(
			$this->container,
			$this->mailer,
			$this->createMock(ConnectorSourceRegister::class),
			$this->logger
		);
	}//end dispatcher()

	/**
	 * A rendered mail.
	 *
	 * @return RenderedMail
	 */
	private function mail(): RenderedMail {
		return new RenderedMail(
			addressing: new MailAddressing(fromEmail: 'noreply@example.test', fromName: '', replyTo: '', toEmail: 'user@example.test'),
			content: new MailContent(subject: 'Hi', html: '<p>hi</p>', text: 'hi'),
			headers: [],
			deliveryId: 'd-1',
		);
	}//end mail()

	/**
	 * A kind nobody knows is refused, and the kind is logged.
	 *
	 * @return void
	 */
	public function testAnUnknownKindIsRefusedAndLogged(): void {
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('unknown transport kind'), ['kind' => 'carrier-pigeon']);
		$this->mailer->expects($this->never())->method('send');

		$result = $this->dispatcher()->send($this->mail(), ['kind' => 'carrier-pigeon']);

		$this->assertFalse($result->accepted);
		$this->assertSame('unknown-transport-kind', $result->error);
	}//end testAnUnknownKindIsRefusedAndLogged()

	/**
	 * A transport without a kind is an unknown kind.
	 *
	 * @return void
	 */
	public function testATransportWithoutAKindIsRefused(): void {
		$result = $this->dispatcher()->send($this->mail(), []);

		$this->assertFalse($result->accepted);
		$this->assertSame('unknown-transport-kind', $result->error);
	}//end testATransportWithoutAKindIsRefused()

	/**
	 * The instance kind sends through the instance mailer, to the recipient of the mail.
	 *
	 * @return void
	 */
	public function testTheInstanceKindSendsThroughTheInstanceMailer(): void {
		$message = $this->createMock(IMessage::class);
		$message->method('setFrom')->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('setHtmlBody')->willReturnSelf();
		$message->method('setPlainBody')->willReturnSelf();
		$message->expects($this->once())->method('setTo')->with(['user@example.test'])->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->expects($this->once())->method('send')->with($message)->willReturn([]);

		$result = $this->dispatcher()->send($this->mail(), ['kind' => 'instance']);

		$this->assertTrue($result->accepted);
		$this->assertNull($result->error);
	}//end testTheInstanceKindSendsThroughTheInstanceMailer()

	/**
	 * A recipient the instance mailer rejects is a refusal, not a success.
	 *
	 * @return void
	 */
	public function testARejectedRecipientIsARefusal(): void {
		$message = $this->createMock(IMessage::class);
		$message->method('setFrom')->willReturnSelf();
		$message->method('setTo')->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('setHtmlBody')->willReturnSelf();
		$message->method('setPlainBody')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willReturn(['user@example.test']);

		$result = $this->dispatcher()->send($this->mail(), ['kind' => 'instance']);

		$this->assertFalse($result->accepted);
		$this->assertSame('recipient-rejected', $result->error);
	}//end testARejectedRecipientIsARefusal()

	/**
	 * The mail-account and provider kinds never throw: without their app the mail is refused.
	 *
	 * @return void
	 */
	public function testTheAppBackedKindsAreRefusedWithoutTheirApp(): void {
		foreach (['mailAccount', 'provider'] as $kind) {
			$result = $this->dispatcher()->send($this->mail(), ['kind' => $kind]);

			$this->assertFalse($result->accepted, $kind);
			$this->assertNotNull($result->error, $kind);
			$this->assertNotSame('unknown-transport-kind', $result->error, $kind);
		}
	}//end testTheAppBackedKindsAreRefusedWithoutTheirApp()

	/**
	 * An adapter that cannot be built is refused with its own reason, and the failure is logged.
	 *
	 * @return void
	 */
	public function testAnAdapterThatCannotBeBuiltIsRefusedAndLogged(): void {
		$broken = new class () {

			/**
			 * @return string
			 */
			public function __toString(): string {
				throw new RuntimeException('no such account');
			}//end __toString()
		};
		$this->mailer->expects($this->never())->method('send');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('adapter construction failed'), ['kind' => 'mailAccount', 'exception' => 'no such account']);

		$result = $this->dispatcher()->send($this->mail(), ['kind' => 'mailAccount', 'mailAccountRef' => $broken]);

		$this->assertFalse($result->accepted);
		$this->assertSame('adapter-construction-failed', $result->error);
	}//end testAnAdapterThatCannotBeBuiltIsRefusedAndLogged()

	/**
	 * A container that answers the unsubscribe helper with something else leaves the instance mail without it.
	 *
	 * @return void
	 */
	public function testAForeignUnsubscribeHelperIsIgnored(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());
		$message = $this->createMock(IMessage::class);
		$message->method('setPlainBody')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willReturn([]);
		$dispatcher = new TransportDispatcher(
			$container,
			$this->mailer,
			$this->createMock(ConnectorSourceRegister::class),
			$this->logger
		);

		$result = $dispatcher->send($this->mail(), ['kind' => 'instance']);

		$this->assertTrue($result->accepted);
	}//end testAForeignUnsubscribeHelperIsIgnored()
}//end class
