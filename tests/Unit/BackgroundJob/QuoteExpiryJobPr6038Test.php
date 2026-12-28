<?php

/**
 * Behavioural tests for the QuoteExpiryJob timed job.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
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

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\QuoteExpiryJob;
use OCA\Pipelinq\Service\Quote\QuoteExpiry;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The job runs every two minutes and hands each run to the quote expiry check.
 *
 * @covers \OCA\Pipelinq\BackgroundJob\QuoteExpiryJob
 */
class QuoteExpiryJobPr6038Test extends TestCase {

	/**
	 * A job that is exposed for the test: it shows its interval and runs on demand.
	 *
	 * @param QuoteExpiry $expiry The expiry check.
	 *
	 * @return object The job.
	 */
	private function job(QuoteExpiry $expiry): object {
		return new class($this->createMock(ITimeFactory::class), $expiry) extends QuoteExpiryJob {
			/**
			 * @param mixed $argument The argument.
			 *
			 * @return void
			 */
			public function go(mixed $argument = null): void {
				$this->run($argument);
			}

			/**
			 * @return int
			 */
			public function interval(): int {
				return $this->interval;
			}
		};
	}//end job()

	/**
	 * The job is due every 120 seconds.
	 *
	 * @return void
	 */
	public function testTheJobRunsEveryTwoMinutes(): void {
		$this->assertSame(120, $this->job($this->createMock(QuoteExpiry::class))->interval());
	}//end testTheJobRunsEveryTwoMinutes()

	/**
	 * One run asks the expiry check to run exactly once, whatever argument the scheduler passes.
	 *
	 * @return void
	 */
	public function testARunCallsTheExpiryCheckOnce(): void {
		$expiry = $this->createMock(QuoteExpiry::class);
		$expiry->expects($this->once())->method('run');

		$this->job($expiry)->go(['ignored' => true]);
	}//end testARunCallsTheExpiryCheckOnce()

	/**
	 * A failure of the expiry check is not swallowed by the job.
	 *
	 * @return void
	 */
	public function testAFailureOfTheCheckReachesTheScheduler(): void {
		$expiry = $this->createMock(QuoteExpiry::class);
		$expiry->method('run')->willThrowException(new RuntimeException('store down'));

		$this->expectException(RuntimeException::class);
		$this->job($expiry)->go();
	}//end testAFailureOfTheCheckReachesTheScheduler()
}//end class
