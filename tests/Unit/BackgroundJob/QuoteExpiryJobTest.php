<?php

/**
 * Tests for QuoteExpiryJob, from its registration to the expiry run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\QuoteExpiryJob;
use OCA\Pipelinq\Service\Quote\QuoteExpiry;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use PHPUnit\Framework\TestCase;

/**
 * The quote expiry job is registered where pipelinq registers jobs, runs every two minutes and runs the expiry.
 *
 * @covers \OCA\Pipelinq\BackgroundJob\QuoteExpiryJob
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-expiry-warning
 */
class QuoteExpiryJobTest extends TestCase {
	/**
	 * `appinfo/info.xml` lists the job, and the class it names is a timed job.
	 *
	 * Nextcloud adds exactly the classes of `<background-jobs>` to the job list on install and upgrade.
	 * A job missing there never runs.
	 *
	 * @return void
	 */
	public function testInfoXmlRegistersTheJob(): void {
		$xml = (string)file_get_contents(dirname(__DIR__, 3) . '/appinfo/info.xml');
		$this->assertSame(1, preg_match('#<background-jobs>(.*?)</background-jobs>#s', $xml, $block), 'info.xml has no background-jobs block.');
		preg_match_all('#<job>([^<]+)</job>#', $block[1], $jobs);

		$this->assertContains(QuoteExpiryJob::class, $jobs[1]);
		$this->assertTrue(is_subclass_of(QuoteExpiryJob::class, TimedJob::class));
		$this->assertNotContains('OCA\Pipelinq\BackgroundJob\NoSuchJob', $jobs[1], 'Control: an unregistered job is absent.');
	}//end testInfoXmlRegistersTheJob()

	/**
	 * The job asks to run every two minutes.
	 *
	 * @return void
	 */
	public function testTheJobRunsEveryTwoMinutes(): void {
		$job = new QuoteExpiryJob($this->createMock(ITimeFactory::class), $this->createMock(QuoteExpiry::class));

		$this->assertSame(120, $job->getInterval());
	}//end testTheJobRunsEveryTwoMinutes()

	/**
	 * A run hands over to the expiry check exactly once, whatever argument it got.
	 *
	 * @return void
	 */
	public function testARunRunsTheExpiryOnce(): void {
		$expiry = $this->createMock(QuoteExpiry::class);
		$expiry->expects($this->once())->method('run')->willReturn([]);

		$job = new QuoteExpiryJob($this->createMock(ITimeFactory::class), $expiry);
		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, ['ignored' => true]);
	}//end testARunRunsTheExpiryOnce()

	/**
	 * A failure of the expiry check is not swallowed by the job, so the scheduler sees it.
	 *
	 * @return void
	 */
	public function testAFailureOfTheCheckReachesTheScheduler(): void {
		$expiry = $this->createMock(QuoteExpiry::class);
		$expiry->method('run')->willThrowException(new \RuntimeException('store down'));

		$job = new QuoteExpiryJob($this->createMock(ITimeFactory::class), $expiry);
		$run = new \ReflectionMethod($job, 'run');

		$this->expectException(\RuntimeException::class);
		$run->invoke($job, null);
	}//end testAFailureOfTheCheckReachesTheScheduler()
}//end class
