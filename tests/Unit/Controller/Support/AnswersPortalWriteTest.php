<?php

/**
 * Behavioural tests for the AnswersPortalWrite trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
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

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\AnswersPortalWrite;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A portal write answers 200 with its result, a refusal with its status, a crash with 503.
 *
 * @covers \OCA\Pipelinq\Controller\Support\AnswersPortalWrite
 */
class AnswersPortalWriteTest extends TestCase {

	/**
	 * Build a host that uses the trait, with the collaborators it reads.
	 *
	 * @param IThrottler      $throttler The throttler.
	 * @param LoggerInterface $logger    The logger.
	 *
	 * @return PortalWriteHost The host.
	 */
	private function host(IThrottler $throttler, LoggerInterface $logger): PortalWriteHost {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.9');

		return new PortalWriteHost(request: $request, throttler: $throttler, logger: $logger);
	}//end host()

	/**
	 * A result that is not a refusal is answered 200 as it is, with no throttle hit.
	 *
	 * @return void
	 */
	public function testAnOrdinaryResultIsAnswered200(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');
		$host = $this->host(throttler: $throttler, logger: $this->createMock(LoggerInterface::class));

		$answer = $host->run(fn (): array => ['status' => 'accepted', 'id' => 'q1'], 'x');

		$this->assertSame([200, ['status' => 'accepted', 'id' => 'q1']], [$answer->getStatus(), $answer->getData()]);
	}//end testAnOrdinaryResultIsAnswered200()

	/**
	 * Each refusal maps to its status, and only a missing record counts as a rejected token.
	 *
	 * @return void
	 */
	public function testRefusalsMapToTheirStatusAndOnlyNotFoundIsThrottled(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())
			->method('registerAttempt')
			->with('portal_write', '203.0.113.9');
		$host = $this->host(throttler: $throttler, logger: $this->createMock(LoggerInterface::class));

		$seen = [];
		foreach (['not_open' => 409, 'incomplete' => 422, 'not_found' => 404] as $status => $code) {
			$answer = $host->run(fn (): array => ['status' => $status], 'x');
			$seen[$status] = [$answer->getStatus(), $answer->getData()];
			$this->assertSame($code, $answer->getStatus());
		}

		$this->assertSame(['error' => 'not_found'], $seen['not_found'][1]);
		$this->assertSame(['error' => 'not_open'], $seen['not_open'][1]);
	}//end testRefusalsMapToTheirStatusAndOnlyNotFoundIsThrottled()

	/**
	 * A write that throws is logged with its reason and answered 503, never leaked.
	 *
	 * @return void
	 */
	public function testACrashIsLoggedAndAnswered503(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('portal quote failed', ['reason' => 'db down']);
		$host = $this->host(throttler: $this->createMock(IThrottler::class), logger: $logger);

		$answer = $host->run(function (): array {
			throw new RuntimeException('db down');
		}, 'portal quote failed');

		$this->assertSame([503, ['error' => 'unavailable']], [$answer->getStatus(), $answer->getData()]);
	}//end testACrashIsLoggedAndAnswered503()

	/**
	 * A throttler that fails does not break the refusal: it is logged and the 404 still goes out.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerStillAnswers404(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$host = $this->host(throttler: $throttler, logger: $logger);

		$answer = $host->run(fn (): array => ['status' => 'not_found'], 'x');

		$this->assertSame([404, ['error' => 'not_found']], [$answer->getStatus(), $answer->getData()]);
	}//end testAFailingThrottlerStillAnswers404()
}//end class

/**
 * A named host: the trait's log line reads the short name of its class.
 */
class PortalWriteHost {
	use AnswersPortalWrite;

	private const THROTTLE_ACTION = 'portal_write';

	/**
	 * @param IRequest        $request   The request.
	 * @param IThrottler      $throttler The throttler.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private IRequest $request,
		private IThrottler $throttler,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Expose the trait method.
	 *
	 * @param callable $write   The write.
	 * @param string   $failure The log line for a crash.
	 *
	 * @return JSONResponse The answer.
	 */
	public function run(callable $write, string $failure): JSONResponse {
		return $this->answer(write: $write, failure: $failure);
	}//end run()
}//end class
