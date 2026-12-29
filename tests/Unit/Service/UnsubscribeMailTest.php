<?php

/**
 * Unit tests for UnsubscribeMail.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\UnsubscribeMail;
use OCP\IL10N;
use OCP\Mail\IMessage;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The unsubscribe body line and headers.
 */
#[CoversClass(\OCA\Pipelinq\Service\UnsubscribeMail::class)]
class UnsubscribeMailTest extends TestCase {

	/**
	 * Build the service over a container answering the given helper.
	 *
	 * @param \Closure             $get    Answers container get().
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return UnsubscribeMail
	 */
	private function mail(\Closure $get, ?LoggerInterface $logger = null): UnsubscribeMail {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback($get);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);

		return new UnsubscribeMail(
			container: $container,
			l10n: $l10n,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end mail()

	/**
	 * The body line carries the link, and is empty without one.
	 *
	 * @return void
	 */
	public function testBodyLineAndAppend(): void {
		$mail = $this->mail(get: static fn (): object => new \stdClass());

		$this->assertSame('', $mail->bodyLine(unsubscribe: null));
		$this->assertSame('', $mail->bodyLine(unsubscribe: ['url' => '  ']));
		$this->assertSame('No longer want these messages? Unsubscribe: https://u', $mail->bodyLine(unsubscribe: ['url' => ' https://u ']));
		$this->assertSame("Hi\n", $mail->appendLine(body: "Hi\n", unsubscribe: null));
		$this->assertSame(
			"Hi\n\nNo longer want these messages? Unsubscribe: https://u\n",
			$mail->appendLine(body: "Hi  \n", unsubscribe: ['url' => 'https://u'])
		);
	}//end testBodyLineAndAppend()

	/**
	 * No material sets no headers and asks nothing of the container.
	 *
	 * @return void
	 */
	public function testNoMaterialSetsNoHeaders(): void {
		$mail = $this->mail(
			get: function (): object {
				$this->fail('the container must not be asked');
			}
		);

		$this->assertFalse($mail->applyHeaders(message: $this->createMock(IMessage::class), unsubscribe: null));
		$this->assertFalse($mail->applyHeaders(message: $this->createMock(IMessage::class), unsubscribe: []));
	}//end testNoMaterialSetsNoHeaders()

	/**
	 * A missing helper is logged and sets no headers.
	 *
	 * @return void
	 */
	public function testMissingHelperIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('Pipelinq: OpenRegister has no UnsubscribeHeaders helper; the mail carries the body link only');
		$mail = $this->mail(
			get: static function (): object {
				throw new RuntimeException('not registered');
			},
			logger: $logger
		);

		$this->assertFalse($mail->applyHeaders(message: $this->createMock(IMessage::class), unsubscribe: ['url' => 'https://u']));
	}//end testMissingHelperIsLogged()

	/**
	 * A helper without apply() sets no headers.
	 *
	 * @return void
	 */
	public function testHelperWithoutApplySetsNoHeaders(): void {
		$mail = $this->mail(get: static fn (): object => new \stdClass());

		$this->assertFalse($mail->applyHeaders(message: $this->createMock(IMessage::class), unsubscribe: ['url' => 'https://u']));
	}//end testHelperWithoutApplySetsNoHeaders()

	/**
	 * The helper's answer is passed through, and a throwing helper is false.
	 *
	 * @return void
	 */
	public function testHelperAnswerIsPassedThrough(): void {
		$message = $this->createMock(IMessage::class);
		$material = ['url' => 'https://u', 'oneClickUrl' => 'https://one'];
		$seen = [];
		$helper = new class ($seen) {
			/**
			 * @param array<int, mixed> $seen Receives the calls.
			 */
			public function __construct(private array &$seen) {
			}

			/**
			 * @param IMessage             $message  The message.
			 * @param array<string, mixed> $material The material.
			 *
			 * @return mixed
			 */
			public function apply(IMessage $message, array $material): mixed {
				$this->seen[] = [$message, $material];
				if (($material['mode'] ?? '') === 'throw') {
					throw new RuntimeException('bad header');
				}

				return ($material['mode'] ?? true);
			}
		};
		$mail = $this->mail(get: static fn (): object => $helper);

		$this->assertTrue($mail->applyHeaders(message: $message, unsubscribe: $material));
		$this->assertSame([[$message, $material]], $seen);
		$this->assertFalse($mail->applyHeaders(message: $message, unsubscribe: ['mode' => 'yes']));
		$this->assertFalse($mail->applyHeaders(message: $message, unsubscribe: ['mode' => 'throw']));
	}//end testHelperAnswerIsPassedThrough()
}//end class
