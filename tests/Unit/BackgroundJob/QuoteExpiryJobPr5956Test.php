<?php

/**
 * Unit tests for QuoteExpiryJob.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
class QuoteExpiryJobPr5956Test extends TestCase {

	/**
	 * The job runs the expiry check exactly once per run.
	 *
	 * @return void
	 */
	public function testRunCallsTheExpiryCheckOnce(): void {
		$expiry = $this->createMock(QuoteExpiry::class);
		$expiry->expects($this->once())->method('run')->willReturn([]);

		$job = new QuoteExpiryJob($this->createMock(ITimeFactory::class), $expiry);

		$run = new ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testRunCallsTheExpiryCheckOnce()

	/**
	 * The job is scheduled every two minutes.
	 *
	 * @return void
	 */
	public function testIntervalIsTwoMinutes(): void {
		$job = new QuoteExpiryJob(
			$this->createMock(ITimeFactory::class),
			$this->createMock(QuoteExpiry::class),
		);

		$this->assertSame(120, $job->getInterval());
	}//end testIntervalIsTwoMinutes()
}//end class
