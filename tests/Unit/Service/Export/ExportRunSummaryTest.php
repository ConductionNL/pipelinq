<?php

/**
 * ExportRunSummary tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Export\CronExpressionHelper;
use OCA\Pipelinq\Service\Export\ExportRunSummary;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What an export job shows about its last run and its next one.
 *
 * @covers \OCA\Pipelinq\Service\Export\ExportRunSummary
 * @uses \OCA\Pipelinq\Service\Export\CronExpressionHelper
 */
#[UsesClass(\OCA\Pipelinq\Service\Export\CronExpressionHelper::class)]
class ExportRunSummaryTest extends TestCase {

	/**
	 * A finished run shows its status, end time, counts and no error.
	 *
	 * @return void
	 */
	public function testAFinishedRunIsSummarised(): void {
		$summary = (new ExportRunSummary(cron: new CronExpressionHelper()))->lastRunSummary(
			run: [
				'status'            => 'completed',
				'startedAt'         => '2026-12-01T10:00:00+00:00',
				'endedAt'           => '2026-12-01T10:05:00+00:00',
				'rowCount'          => '120',
				'fileCount'         => 2,
				'fileCountExpected' => 3,
			]
		);

		$this->assertSame(
			expected: [
				'lastRunStatus'        => 'completed',
				'lastRunAt'            => '2026-12-01T10:05:00+00:00',
				'lastRunRows'          => 120,
				'lastRunFiles'         => 2,
				'lastRunFilesExpected' => 3,
				'lastRunError'         => null,
			],
			actual: $summary
		);
	}//end testAFinishedRunIsSummarised()

	/**
	 * A run that never ended falls back to its start time, and an empty run reads as failed with zero counts.
	 *
	 * @return void
	 */
	public function testAMissingEndFallsBackToTheStartAndAnEmptyRunReadsAsFailed(): void {
		$helper = new ExportRunSummary(cron: new CronExpressionHelper());

		$started = $helper->lastRunSummary(run: ['status' => 'running', 'startedAt' => '2026-12-01T10:00:00+00:00']);
		$this->assertSame(expected: '2026-12-01T10:00:00+00:00', actual: $started['lastRunAt']);

		$empty = $helper->lastRunSummary(run: []);
		$this->assertSame(expected: 'failed', actual: $empty['lastRunStatus']);
		$this->assertNull(actual: $empty['lastRunAt']);
		$this->assertSame(expected: 0, actual: $empty['lastRunRows']);
		$this->assertSame(expected: 0, actual: $empty['lastRunFiles']);
		$this->assertSame(expected: 0, actual: $empty['lastRunFilesExpected']);
	}//end testAMissingEndFallsBackToTheStartAndAnEmptyRunReadsAsFailed()

	/**
	 * A blank end time and error message come back as null, a real message is kept.
	 *
	 * @return void
	 */
	public function testBlankValuesBecomeNullAndAnErrorMessageIsKept(): void {
		$helper = new ExportRunSummary(cron: new CronExpressionHelper());

		$blank = $helper->lastRunSummary(run: ['status' => 'failed', 'endedAt' => '', 'errorMessage' => '']);
		$this->assertNull(actual: $blank['lastRunAt']);
		$this->assertNull(actual: $blank['lastRunError']);

		$failed = $helper->lastRunSummary(run: ['status' => 'failed', 'errorMessage' => 'Disk full']);
		$this->assertSame(expected: 'Disk full', actual: $failed['lastRunError']);
	}//end testBlankValuesBecomeNullAndAnErrorMessageIsKept()

	/**
	 * A disabled job has no next run, and an enabled one gets the next firing of its schedule.
	 *
	 * @return void
	 */
	public function testTheNextRunIsOnlyGivenForAnEnabledJob(): void {
		$helper = new ExportRunSummary(cron: new CronExpressionHelper());
		$now    = new DateTimeImmutable('2026-12-28 01:00:00+00:00');

		$this->assertNull(actual: $helper->nextRunAt(job: ['enabled' => false, 'scheduleCron' => '0 2 * * *'], now: $now));
		$this->assertNull(actual: $helper->nextRunAt(job: ['scheduleCron' => '0 2 * * *'], now: $now));

		$next = $helper->nextRunAt(job: ['enabled' => true, 'scheduleCron' => '0 2 * * *'], now: $now);
		$this->assertSame(expected: '2026-12-28T02:00:00+00:00', actual: $next);
	}//end testTheNextRunIsOnlyGivenForAnEnabledJob()
}//end class
