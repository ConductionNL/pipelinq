<?php

/**
 * Unit tests for the AnswersPortalWrite trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use Exception;
use OCA\Pipelinq\Controller\Support\AnswersPortalWrite;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A portal write answers with the result, a stated refusal or a 503, and counts a rejected token.
 */
class AnswersPortalWriteTest extends TestCase {

	/**
	 * Throttler double.
	 *
	 * @var IThrottler&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $throttler;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * A host object that uses the trait over the doubles.
	 *
	 * @return object
	 */
	private function host(): object {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.9');

		return new class($this->throttler, $this->logger, $request) {
			use AnswersPortalWrite;

			private const THROTTLE_ACTION = 'portal-token';

			/**
			 * Hold the collaborators the trait reads.
			 *
			 * @param IThrottler      $throttler The throttler.
			 * @param LoggerInterface $logger    The logger.
			 * @param IRequest        $request   The request.
			 */
			public function __construct(
				private readonly IThrottler $throttler,
				private readonly LoggerInterface $logger,
				private readonly IRequest $request,
			) {
			}//end __construct()

			/**
			 * Run a write through the trait.
			 *
			 * @param callable $write The write.
			 *
			 * @return JSONResponse
			 */
			public function run(callable $write): JSONResponse {
				return $this->answer(write: $write, failure: 'write failed');
			}//end run()
		};
	}//end host()

	/**
	 * A successful write is answered 200 with its result.
	 *
	 * @return void
	 */
	public function testASuccessfulWriteIsAnswered200WithItsResult(): void {
		$response = $this->host()->run(write: static fn (): array => ['status' => 'accepted', 'id' => 'q-1']);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'accepted', 'id' => 'q-1'], actual: $response->getData());
	}//end testASuccessfulWriteIsAnswered200WithItsResult()

	/**
	 * A result without a status is a plain success.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStatusIsASuccess(): void {
		$response = $this->host()->run(write: static fn (): array => ['id' => 'q-2']);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'q-2'], actual: $response->getData());
	}//end testAResultWithoutAStatusIsASuccess()

	/**
	 * A result without a status is no refusal: it is answered 200 as it is and not counted.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStatusIsAnswered200(): void {
		$this->throttler->expects($this->never())->method('registerAttempt');

		$response = $this->host()->run(write: static fn (): array => []);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $response->getData());
	}//end testAResultWithoutAStatusIsAnswered200()

	/**
	 * Each stated refusal maps to its HTTP status and names itself in the body.
	 *
	 * @return void
	 */
	public function testStatedRefusalsMapToTheirHttpStatus(): void {
		$host = $this->host();

		$notOpen    = $host->run(write: static fn (): array => ['status' => 'not_open']);
		$incomplete = $host->run(write: static fn (): array => ['status' => 'incomplete']);

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $notOpen->getStatus());
		$this->assertSame(expected: ['error' => 'not_open'], actual: $notOpen->getData());
		$this->assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $incomplete->getStatus());
		$this->assertSame(expected: ['error' => 'incomplete'], actual: $incomplete->getData());
	}//end testStatedRefusalsMapToTheirHttpStatus()

	/**
	 * An unknown token is a 404 and counts as a rejected attempt from the caller's address.
	 *
	 * @return void
	 */
	public function testAnUnknownTokenIs404AndCountsAsARejectedAttempt(): void {
		$this->throttler->expects($this->once())->method('registerAttempt')->with('portal-token', '203.0.113.9');

		$response = $this->host()->run(write: static fn (): array => ['status' => 'not_found']);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testAnUnknownTokenIs404AndCountsAsARejectedAttempt()

	/**
	 * Only an unknown token counts; other refusals do not touch the throttler.
	 *
	 * @return void
	 */
	public function testOtherRefusalsDoNotCountAsRejectedAttempts(): void {
		$this->throttler->expects($this->never())->method('registerAttempt');

		$this->host()->run(write: static fn (): array => ['status' => 'not_open']);
	}//end testOtherRefusalsDoNotCountAsRejectedAttempts()

	/**
	 * A failing write is logged with its reason and answered 503 without leaking it.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsLoggedAndAnswered503(): void {
		$this->logger->expects($this->once())->method('warning')->with('write failed', ['reason' => 'db down']);

		$response = $this->host()->run(
			write: static function (): array {
				throw new Exception('db down');
			}
		);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unavailable'], actual: $response->getData());
	}//end testAFailingWriteIsLoggedAndAnswered503()
}//end class
