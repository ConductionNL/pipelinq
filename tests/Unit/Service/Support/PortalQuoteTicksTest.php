<?php

/**
 * Behavioural tests for the PortalQuoteTicks trait.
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

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\PortalQuoteTicks;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;

/**
 * A ticked statement is a literal true; text is trimmed; a rejection is throttled but never throws.
 *
 * @covers \OCA\Pipelinq\Service\Support\PortalQuoteTicks
 * @uses \OCA\Pipelinq\Portal\PortalQuotes
 */
class PortalQuoteTicksTest extends TestCase {

	/**
	 * Build a host over the given request and throttler.
	 *
	 * @param IRequest   $request   The request.
	 * @param IThrottler $throttler The throttler.
	 *
	 * @return object The host.
	 */
	private function host(IRequest $request, IThrottler $throttler): object {
		return new class($request, $throttler) {
			use PortalQuoteTicks;

			private const THROTTLE_ACTION = 'test_action';

			/**
			 * @param IRequest   $request   The request.
			 * @param IThrottler $throttler The throttler.
			 */
			public function __construct(private IRequest $request, private IThrottler $throttler) {
			}

			/**
			 * @return array<int, string>
			 */
			public function callTicked(): array {
				return $this->ticked();
			}

			/**
			 * @param string $name Parameter name.
			 *
			 * @return string
			 */
			public function callText(string $name): string {
				return $this->text($name);
			}

			/**
			 * @return void
			 */
			public function callRegisterRejected(): void {
				$this->registerRejected();
			}
		};
	}//end host()

	/**
	 * Only a boolean true or the string 'true' counts as ticked.
	 *
	 * @return void
	 */
	public function testTickedKeepsOnlyTrueStatements(): void {
		$params = [
			'statementRead' => true,
			'statementTerms' => 'true',
			'statementPayment' => 'yes',
			'unrelated' => true,
		];
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));

		$ticked = $this->host($request, $this->createStub(IThrottler::class))->callTicked();

		$this->assertSame(['statementRead', 'statementTerms'], $ticked);
	}//end testTickedKeepsOnlyTrueStatements()

	/**
	 * Nothing set means nothing ticked.
	 *
	 * @return void
	 */
	public function testTickedIsEmptyWithoutParameters(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturn(null);

		$this->assertSame([], $this->host($request, $this->createStub(IThrottler::class))->callTicked());
	}//end testTickedIsEmptyWithoutParameters()

	/**
	 * Text is trimmed, and anything that is not a string reads as empty.
	 *
	 * @return void
	 */
	public function testTextTrimsStringsAndRejectsOthers(): void {
		$params = ['name' => '  Sanne de Vries ', 'number' => 12, 'list' => ['a']];
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));
		$host = $this->host($request, $this->createStub(IThrottler::class));

		$this->assertSame('Sanne de Vries', $host->callText('name'));
		$this->assertSame('', $host->callText('number'));
		$this->assertSame('', $host->callText('list'));
		$this->assertSame('', $host->callText('missing'));
	}//end testTextTrimsStringsAndRejectsOthers()

	/**
	 * A rejected attempt is registered against the caller's address under the class's action.
	 *
	 * @return void
	 */
	public function testRegisterRejectedThrottlesTheCaller(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.7');
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')->with('test_action', '203.0.113.7');

		$this->host($request, $throttler)->callRegisterRejected();
	}//end testRegisterRejectedThrottlesTheCaller()

	/**
	 * Throttling is best effort: a failing throttler never breaks the response.
	 *
	 * @return void
	 */
	public function testRegisterRejectedSwallowsThrottlerFailure(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.7');
		$throttler = $this->createStub(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new \RuntimeException('down'));

		$this->host($request, $throttler)->callRegisterRejected();

		$this->addToAssertionCount(1);
	}//end testRegisterRejectedSwallowsThrottlerFailure()
}//end class
