<?php

/**
 * The last-run summary of an export job and the moment it runs next.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Export\CronExpressionHelper;
use OCA\Pipelinq\Service\Export\ExportRunSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What an export job shows about its last run and its next one.
 */
#[CoversClass(\OCA\Pipelinq\Service\Export\ExportRunSummary::class)]
class ExportRunSummaryPr6304Test extends TestCase {

	/**
	 * A finished run is summarised with its status, end time, counts and error.
	 *
	 * @return void
	 */
	public function testAFinishedRunIsSummarised(): void {
		$summary = (new ExportRunSummary(cron: $this->createMock(type: CronExpressionHelper::class)))->lastRunSummary(
			run: [
				'status' => 'partial',
				'startedAt' => '2026-12-27T08:00:00+00:00',
				'endedAt' => '2026-12-27T08:05:00+00:00',
				'rowCount' => '120',
				'fileCount' => 2,
				'fileCountExpected' => 3,
				'errorMessage' => 'One file was too large',
			]
		);

		$this->assertSame(
			expected: [
				'lastRunStatus' => 'partial',
				'lastRunAt' => '2026-12-27T08:05:00+00:00',
				'lastRunRows' => 120,
				'lastRunFiles' => 2,
				'lastRunFilesExpected' => 3,
				'lastRunError' => 'One file was too large',
			],
			actual: $summary
		);
	}//end testAFinishedRunIsSummarised()

	/**
	 * A run still going has no end time, so its start time stands in; an empty run reads as failed with zero counts and no error.
	 *
	 * @return void
	 */
	public function testARunWithoutAnEndFallsBackToItsStartAndDefaults(): void {
		$helper = new ExportRunSummary(cron: $this->createMock(type: CronExpressionHelper::class));

		$running = $helper->lastRunSummary(run: ['status' => 'running', 'startedAt' => '2026-12-27T08:00:00+00:00', 'errorMessage' => '']);
		$empty   = $helper->lastRunSummary(run: []);

		$this->assertSame(expected: '2026-12-27T08:00:00+00:00', actual: $running['lastRunAt']);
		$this->assertNull(actual: $running['lastRunError']);
		$this->assertSame(
			expected: [
				'lastRunStatus' => 'failed',
				'lastRunAt' => null,
				'lastRunRows' => 0,
				'lastRunFiles' => 0,
				'lastRunFilesExpected' => 0,
				'lastRunError' => null,
			],
			actual: $empty
		);
	}//end testARunWithoutAnEndFallsBackToItsStartAndDefaults()

	/**
	 * A disabled job has no next run and the schedule is not even read.
	 *
	 * @return void
	 */
	public function testADisabledJobHasNoNextRun(): void {
		$cron = $this->createMock(type: CronExpressionHelper::class);
		$cron->expects($this->never())->method('nextRunAfter');

		$job  = ['enabled' => false, 'scheduleCron' => '0 3 * * *'];
		$now  = new DateTimeImmutable('2026-12-28T01:00:00+00:00');
		$next = (new ExportRunSummary(cron: $cron))->nextRunAt(job: $job, now: $now);

		$this->assertNull(actual: $next);
	}//end testADisabledJobHasNoNextRun()

	/**
	 * An enabled job reads its schedule from the moment given and answers the next run in ATOM form, or null when the schedule gives none.
	 *
	 * @return void
	 */
	public function testAnEnabledJobAnswersTheNextRunOfItsSchedule(): void {
		$now  = new DateTimeImmutable('2026-12-28T01:00:00+00:00');
		$cron = $this->createMock(type: CronExpressionHelper::class);
		$cron->expects($this->exactly(count: 2))->method('nextRunAfter')
			->with('0 3 * * *', $now)
			->willReturnOnConsecutiveCalls(new DateTimeImmutable('2026-12-28T03:00:00+00:00'), null);
		$summary = new ExportRunSummary(cron: $cron);
		$job     = ['enabled' => true, 'scheduleCron' => '0 3 * * *'];

		$this->assertSame(expected: '2026-12-28T03:00:00+00:00', actual: $summary->nextRunAt(job: $job, now: $now));
		$this->assertNull(actual: $summary->nextRunAt(job: $job, now: $now));
	}//end testAnEnabledJobAnswersTheNextRunOfItsSchedule()
}//end class
