<?php

/**
 * Unit tests for the PortalQuoteTicks trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\PortalQuoteTicks;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The portal quote acceptance reads which statements the client ticked, a trimmed text field,
 * and counts a refused acceptance against the throttle.
 *
 * @spec exclude shared plumbing of the portal quote controller, no spec surface of its own.
 */
final class PortalQuoteTicksTest extends TestCase {

	/**
	 * A host using the trait over a request with the given parameters.
	 *
	 * @param array<string, mixed> $params    The request parameters.
	 * @param IThrottler|null      $throttler The throttler, a mock by default.
	 *
	 * @return object The host.
	 */
	private function host(array $params, ?IThrottler $throttler=null): object {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		$request->method('getRemoteAddress')->willReturn('198.51.100.4');

		return new class($request, ($throttler ?? $this->createMock(IThrottler::class))) {
			use PortalQuoteTicks;

			private const THROTTLE_ACTION = 'pipelinq-quote-test';

			public function __construct(private IRequest $request, private IThrottler $throttler) {
			}

			public function tickedStatements(): array {
				return $this->ticked();
			}

			public function field(string $name): string {
				return $this->text($name);
			}

			public function reject(): void {
				$this->registerRejected();
			}
		};
	}//end host()

	/**
	 * Only statements sent as true (boolean or the string) count as ticked, in the statements' order.
	 *
	 * @return void
	 */
	public function testOnlyTrueStatementsAreTicked(): void {
		$host = $this->host(['statementPayment' => 'true', 'statementRead' => true, 'statementTerms' => '1', 'other' => true]);

		$this->assertSame(['statementRead', 'statementPayment'], $host->tickedStatements());
	}//end testOnlyTrueStatementsAreTicked()

	/**
	 * A text field is trimmed; a missing or non-string one is empty.
	 *
	 * @return void
	 */
	public function testTextIsTrimmedOrEmpty(): void {
		$host = $this->host(['name' => '  Fatima  ', 'count' => 3]);

		$this->assertSame('Fatima', $host->field('name'));
		$this->assertSame('', $host->field('count'));
		$this->assertSame('', $host->field('missing'));
	}//end testTextIsTrimmedOrEmpty()

	/**
	 * A refused acceptance counts under the host's throttle action and the caller's address.
	 *
	 * @return void
	 */
	public function testRejectionIsThrottled(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')->with('pipelinq-quote-test', '198.51.100.4');

		$this->host([], $throttler)->reject();
	}//end testRejectionIsThrottled()

	/**
	 * A throttler that fails does not turn the refusal into an error.
	 *
	 * @return void
	 */
	public function testFailingThrottlerIsIgnored(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));

		$this->host([], $throttler)->reject();
		$this->addToAssertionCount(1);
	}//end testFailingThrottlerIsIgnored()
}//end class
