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
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A portal write answers its result with 200, each refusal with its own status,
 * counts only a missing record against the throttler, and answers 503 when the
 * write throws.
 *
 * @covers \OCA\Pipelinq\Controller\Support\AnswersPortalWrite
 * @uses   \OCA\Pipelinq\Controller\Support\RejectedTokenCount
 * @uses   \OCA\Pipelinq\Controller\Support\TrimmedRequestText
 */
class AnswersPortalWriteTest extends TestCase {

	/**
	 * A successful write is answered as it is, with 200 and nothing counted.
	 *
	 * @return void
	 */
	public function testASuccessfulWriteAnswersItsResultWith200(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$response = $this->host($throttler)->run(['status' => 'accepted', 'id' => 'q-1']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'accepted', 'id' => 'q-1'], $response->getData());
	}//end testASuccessfulWriteAnswersItsResultWith200()

	/**
	 * Each refusal maps to its HTTP status and answers only its name.
	 *
	 * @return void
	 */
	public function testEachRefusalAnswersItsStatus(): void {
		$cases = [
			'not_found'  => Http::STATUS_NOT_FOUND,
			'not_open'   => Http::STATUS_CONFLICT,
			'incomplete' => Http::STATUS_UNPROCESSABLE_ENTITY,
		];

		foreach ($cases as $refusal => $status) {
			$response = $this->host($this->createMock(IThrottler::class))->run(['status' => $refusal, 'secret' => 'x']);

			$this->assertSame($status, $response->getStatus(), $refusal);
			$this->assertSame(['error' => $refusal], $response->getData(), $refusal);
		}
	}//end testEachRefusalAnswersItsStatus()

	/**
	 * Only a record that is not found is counted by the brute-force throttler.
	 *
	 * @return void
	 */
	public function testOnlyANotFoundRecordIsCounted(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')->with('portal_write', '10.0.0.2');
		$host = $this->host($throttler);

		$host->run(['status' => 'not_found']);
		$host->run(['status' => 'not_open']);
		$host->run(['status' => 'incomplete']);
	}//end testOnlyANotFoundRecordIsCounted()

	/**
	 * A result without a status is a plain success.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStatusIsASuccess(): void {
		$response = $this->host($this->createMock(IThrottler::class))->run(['id' => 'q-2']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'q-2'], $response->getData());
	}//end testAResultWithoutAStatusIsASuccess()

	/**
	 * A write that throws is logged with the failure line and answers 503.
	 *
	 * @return void
	 */
	public function testAThrowingWriteIsLoggedAndAnswers503(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Quote write failed', ['reason' => 'store down']);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$host = new AnswersPortalWriteHost($throttler, $this->request(), $logger);
		$response = $host->runThrowing();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'unavailable'], $response->getData());
	}//end testAThrowingWriteIsLoggedAndAnswers503()

	/**
	 * A request answering a fixed address.
	 *
	 * @return IRequest
	 */
	private function request(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.2');

		return $request;
	}//end request()

	/**
	 * Build a host over the given throttler.
	 *
	 * @param IThrottler $throttler The throttler.
	 *
	 * @return AnswersPortalWriteHost
	 */
	private function host(IThrottler $throttler): AnswersPortalWriteHost {
		return new AnswersPortalWriteHost($throttler, $this->request(), $this->createMock(LoggerInterface::class));
	}//end host()
}//end class

/**
 * A host that exposes the trait's private answers.
 */
final class AnswersPortalWriteHost {
	use AnswersPortalWrite;

	private const THROTTLE_ACTION = 'portal_write';

	/**
	 * @param IThrottler      $throttler The throttler.
	 * @param IRequest        $request   The request.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private IThrottler $throttler,
		private IRequest $request,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Answer a write that returns the given result.
	 *
	 * @param array<string, mixed> $result The write's result.
	 *
	 * @return JSONResponse
	 */
	public function run(array $result): JSONResponse {
		return $this->answer(write: static fn (): array => $result, failure: 'Quote write failed');
	}

	/**
	 * Answer a write that throws.
	 *
	 * @return JSONResponse
	 */
	public function runThrowing(): JSONResponse {
		return $this->answer(
			write: static function (): array {
				throw new RuntimeException('store down');
			},
			failure: 'Quote write failed'
		);
	}
}//end class
