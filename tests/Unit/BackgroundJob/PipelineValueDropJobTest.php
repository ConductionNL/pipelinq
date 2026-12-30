<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Pipelinq\BackgroundJob\PipelineValueDropJob;
use OCA\Pipelinq\Service\Alert\PipelineValueDropAlert;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The job evaluates hourly and hands the current time to the drop check.
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\PipelineValueDropJob::class)]
class PipelineValueDropJobTest extends TestCase {

	/**
	 * The run passes the time factory's now to the check.
	 *
	 * @return void
	 */
	public function testTheRunChecksWithTheCurrentTime(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1796630400);
		$alert = $this->createMock(originalClassName: PipelineValueDropAlert::class);
		$alert->expects($this->once())->method('check')->with(
			$this->callback(callback: static fn (DateTimeImmutable $today): bool => $today->getTimestamp() === 1796630400)
		)->willReturn(false);

		$job = new PipelineValueDropJob(time: $time, alert: $alert);
		$this->assertSame(expected: 3600, actual: $job->getInterval());

		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testTheRunChecksWithTheCurrentTime()
}//end class
