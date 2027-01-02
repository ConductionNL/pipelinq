<?php

/**
 * BsnErasureRequestListener unit tests (REQ-BSN-008-02).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\DataSubjectErasedEvent;
use OCA\Pipelinq\Listener\BsnErasureRequestListener;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\DataDeletionService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A carried-out erasure of a BSN reaches the BSN erasure steps.
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(\OCA\Pipelinq\Listener\BsnErasureRequestListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnValidationService::class)]
class BsnErasureRequestListenerTest extends TestCase {

	/**
	 * The BSN erasure.
	 *
	 * @var DataDeletionService&MockObject
	 */
	private DataDeletionService&MockObject $deletion;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The listener under test.
	 *
	 * @var BsnErasureRequestListener
	 */
	private BsnErasureRequestListener $listener;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->deletion = $this->createMock(type: DataDeletionService::class);
		$this->logger   = $this->createMock(type: LoggerInterface::class);
		$this->listener = new BsnErasureRequestListener(deletion: $this->deletion, validation: new BsnValidationService(), logger: $this->logger);
	}//end setUp()

	/**
	 * A valid BSN as the erased subject runs the BSN erasure for that BSN.
	 *
	 * @return void
	 */
	public function testAnErasedBsnRunsTheBsnErasure(): void {
		$this->deletion->expects($this->once())->method('eraseBsnData')->with(rawBsn: '111222333');

		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333'));
	}//end testAnErasedBsnRunsTheBsnErasure()

	/**
	 * A subject that is not a valid BSN, or another event, runs nothing.
	 *
	 * @return void
	 */
	public function testAnotherSubjectOrEventRunsNothing(): void {
		$this->deletion->expects($this->never())->method('eraseBsnData');

		$this->listener->handle(new DataSubjectErasedEvent(subjectId: 'jan@example.com'));
		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222334'));
		$this->listener->handle(new Event());
	}//end testAnotherSubjectOrEventRunsNothing()

	/**
	 * A summary with held, withheld or failed objects, or one that says the erasure
	 * is not complete, keeps the BSN rows, and the log names counts, never the BSN.
	 *
	 * @return void
	 */
	public function testKeptBackDataKeepsTheBsnRows(): void {
		$this->deletion->expects($this->never())->method('eraseBsnData');
		$logged = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = $message . json_encode($context);
			}
		);

		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333', summary: ['held' => ['a', 'b']]));
		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333', summary: ['withheld' => ['a']]));
		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333', summary: ['failed' => ['a']]));
		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333', summary: ['complete' => false]));

		$this->assertCount(expectedCount: 4, haystack: $logged);
		$this->assertStringContainsString(needle: '{"kept":{"held":2}}', haystack: $logged[0]);
		$this->assertStringContainsString(needle: '{"kept":{"incomplete":1}}', haystack: $logged[3]);
		foreach ($logged as $line) {
			$this->assertStringNotContainsString(needle: '111222333', haystack: $line);
		}
	}//end testKeptBackDataKeepsTheBsnRows()

	/**
	 * A complete summary, with empty buckets, still runs the BSN erasure.
	 *
	 * @return void
	 */
	public function testACompleteSummaryRunsTheBsnErasure(): void {
		$this->deletion->expects($this->once())->method('eraseBsnData')->with(rawBsn: '111222333');

		$this->listener->handle(
			new DataSubjectErasedEvent(
				subjectId: '111222333',
				summary: ['erased' => ['a'], 'held' => [], 'withheld' => [], 'failed' => [], 'complete' => true]
			)
		);
	}//end testACompleteSummaryRunsTheBsnErasure()

	/**
	 * A failed delete is not swallowed: the failure reaches the dispatcher.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsNotSwallowed(): void {
		$this->deletion->method('eraseBsnData')->willThrowException(new RuntimeException('delete failed'));

		$this->expectException(exception: RuntimeException::class);
		$this->listener->handle(new DataSubjectErasedEvent(subjectId: '111222333'));
	}//end testAFailedDeleteIsNotSwallowed()
}//end class
