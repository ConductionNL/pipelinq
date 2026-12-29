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
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\AnswersPortalWrite;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A portal write answers 200 with its result, a refusal with its HTTP status, and a failed write with 503.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
class AnswersPortalWriteTest extends TestCase {

	/**
	 * A result that is not a refusal comes back as it is with status 200.
	 *
	 * @return void
	 */
	public function testAResultThatIsNotARefusalAnswers200(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$response = $this->host($throttler, $this->createMock(LoggerInterface::class))
			->run(write: static fn (): array => ['status' => 'accepted', 'id' => 'q-1'], failure: 'unused');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'accepted', 'id' => 'q-1'], $response->getData());
	}//end testAResultThatIsNotARefusalAnswers200()

	/**
	 * Each refusal answers its own status, and only `not_found` is counted by the throttler.
	 *
	 * @return void
	 */
	public function testEachRefusalAnswersItsStatus(): void {
		$expected = [
			'not_found' => Http::STATUS_NOT_FOUND,
			'not_open' => Http::STATUS_CONFLICT,
			'incomplete' => Http::STATUS_UNPROCESSABLE_ENTITY,
		];
		foreach ($expected as $refusal => $status) {
			$throttler = $this->createMock(IThrottler::class);
			$throttler->expects($refusal === 'not_found' ? $this->once() : $this->never())->method('registerAttempt')->with('probe_action', '10.0.0.1');

			$response = $this->host($throttler, $this->createMock(LoggerInterface::class))
				->run(write: static fn (): array => ['status' => $refusal], failure: 'unused');

			$this->assertSame($status, $response->getStatus(), $refusal);
			$this->assertSame(['error' => $refusal], $response->getData(), $refusal);
		}
	}//end testEachRefusalAnswersItsStatus()

	/**
	 * A result without a status counts as a success.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStatusAnswers200(): void {
		$response = $this->host($this->createMock(IThrottler::class), $this->createMock(LoggerInterface::class))
			->run(write: static fn (): array => [], failure: 'unused');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $response->getData());
	}//end testAResultWithoutAStatusAnswers200()

	/**
	 * A write that throws is logged with the given line and the reason, and answers 503 without leaking the reason.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedAndAnswers503(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('quote write failed', ['reason' => 'store down']);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$response = $this->host($throttler, $logger)->run(
			write: static function (): array {
				throw new RuntimeException('store down');
			},
			failure: 'quote write failed'
		);

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'unavailable'], $response->getData());
	}//end testAFailedWriteIsLoggedAndAnswers503()

	/**
	 * Build the host class over the doubles.
	 *
	 * @param IThrottler      $throttler The throttler double.
	 * @param LoggerInterface $logger    The logger double.
	 *
	 * @return AnswersPortalWriteHost The host.
	 */
	private function host(IThrottler $throttler, LoggerInterface $logger): AnswersPortalWriteHost {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		return new AnswersPortalWriteHost($throttler, $request, $logger);
	}//end host()
}//end class

/**
 * A class that uses the trait the way the portal controllers do.
 */
final class AnswersPortalWriteHost {
	use AnswersPortalWrite;

	private const THROTTLE_ACTION = 'probe_action';

	/**
	 * Constructor.
	 *
	 * @param IThrottler      $throttler The throttler.
	 * @param IRequest        $request   The request.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private IThrottler $throttler,
		private IRequest $request,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run a write through the trait.
	 *
	 * @param callable $write   The write.
	 * @param string   $failure The log line when it throws.
	 *
	 * @return \OCP\AppFramework\Http\JSONResponse
	 */
	public function run(callable $write, string $failure): \OCP\AppFramework\Http\JSONResponse {
		return $this->answer(write: $write, failure: $failure);
	}//end run()
}//end class
