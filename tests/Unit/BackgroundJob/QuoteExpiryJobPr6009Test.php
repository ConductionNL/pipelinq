<?php

/**
 * Unit tests for QuoteExpiryJob: its schedule and that a run hands over to the expiry check.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\QuoteExpiryJob;
use OCA\Pipelinq\Service\Quote\QuoteExpiry;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests for QuoteExpiryJob.
 *
 * @covers \OCA\Pipelinq\BackgroundJob\QuoteExpiryJob
 */
class QuoteExpiryJobPr6009Test extends TestCase {

	/**
	 * The job runs every two minutes.
	 *
	 * @return void
	 */
	public function testTheJobRunsEveryTwoMinutes(): void {
		$time   = $this->createStub(originalClassName: ITimeFactory::class);
		$expiry = $this->createStub(originalClassName: QuoteExpiry::class);
		$job    = new QuoteExpiryJob(time: $time, expiry: $expiry);

		$this->assertSame(expected: 120, actual: $job->getInterval());
	}//end testTheJobRunsEveryTwoMinutes()

	/**
	 * One run asks the expiry check to run exactly once, with its own default day.
	 *
	 * @return void
	 */
	public function testARunHandsOverToTheExpiryCheckOnce(): void {
		$expiry = $this->createMock(originalClassName: QuoteExpiry::class);
		$expiry->expects($this->once())->method('run')->with()->willReturn(['expired' => 1, 'warned' => 0]);
		$job = new QuoteExpiryJob(time: $this->createStub(originalClassName: ITimeFactory::class), expiry: $expiry);

		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, 'ignored');
	}//end testARunHandsOverToTheExpiryCheckOnce()
}//end class
