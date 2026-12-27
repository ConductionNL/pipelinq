<?php

/**
 * Unit tests for QuoteExpiryJob: the two-minute job hands each run to the quote expiry check.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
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
 */
class QuoteExpiryJobTest extends TestCase {
	/**
	 * Build the job around an expiry mock.
	 *
	 * @param QuoteExpiry $expiry The expiry check.
	 *
	 * @return QuoteExpiryJob
	 */
	private function buildJob(QuoteExpiry $expiry): QuoteExpiryJob {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(time());

		return new QuoteExpiryJob(time: $time, expiry: $expiry);
	}//end buildJob()

	/**
	 * A run executes the expiry check exactly once, whatever argument the job list passes.
	 *
	 * @return void
	 */
	public function testRunExecutesTheExpiryCheckOnce(): void {
		$expiry = $this->createMock(originalClassName: QuoteExpiry::class);
		$expiry->expects($this->once())->method('run');

		$method = new ReflectionMethod(QuoteExpiryJob::class, 'run');
		$method->invoke($this->buildJob(expiry: $expiry), ['ignored' => true]);
	}//end testRunExecutesTheExpiryCheckOnce()

	/**
	 * The job runs every two minutes.
	 *
	 * @return void
	 */
	public function testJobRunsEveryTwoMinutes(): void {
		$job = $this->buildJob(expiry: $this->createMock(originalClassName: QuoteExpiry::class));

		$this->assertSame(expected: 120, actual: $job->getInterval());
	}//end testJobRunsEveryTwoMinutes()

	/**
	 * A failing expiry check is not swallowed by the job.
	 *
	 * @return void
	 */
	public function testAFailingExpiryCheckPropagates(): void {
		$expiry = $this->createMock(originalClassName: QuoteExpiry::class);
		$expiry->method('run')->willThrowException(new \RuntimeException('boom'));

		$method = new ReflectionMethod(QuoteExpiryJob::class, 'run');
		$this->expectException(exception: \RuntimeException::class);
		$method->invoke($this->buildJob(expiry: $expiry), null);
	}//end testAFailingExpiryCheckPropagates()
}//end class
