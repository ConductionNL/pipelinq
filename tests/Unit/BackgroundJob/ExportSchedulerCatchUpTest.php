<?php

/**
 * Tests for the minutes ExportSchedulerJob covers on each tick.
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
 *
 * @spec openspec/changes/bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-004-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\ExportSchedulerJob;
use OCA\Pipelinq\Service\Export\CronExpressionHelper;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Export\ExportRunService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A tick enqueues a job whose schedule fired in any minute since the
 * previous tick, once, and never for minutes the previous tick already
 * covered; without a previous tick only the current minute counts.
 *
 *
 * @spec openspec/changes/bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-004-01
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ExportSchedulerJob::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\CronExpressionHelper::class)]
#[UsesClass(\OCA\Pipelinq\Service\SystemServiceAccount::class)]
class ExportSchedulerCatchUpTest extends TestCase {
	/**
	 * The ticks: previous tick, this tick (UTC), the schedule, and how many runs are enqueued.
	 *
	 * @return array<string, array{0: string|null, 1: string, 2: string, 3: int}>
	 */
	public static function ticks(): array {
		return [
			'minute between two ticks'         => ['2026-11-03 12:03:20', '2026-11-03 12:07:10', '5 * * * *', 1],
			'several minutes between ticks'    => ['2026-11-03 12:03:20', '2026-11-03 12:17:10', '*/5 * * * *', 1],
			'nothing due between ticks'        => ['2026-11-03 12:06:20', '2026-11-03 12:07:10', '5 * * * *', 0],
			'current minute'                   => ['2026-11-03 12:04:50', '2026-11-03 12:05:10', '5 * * * *', 1],
			'minute the previous tick covered' => ['2026-11-03 12:05:05', '2026-11-03 12:05:50', '5 * * * *', 0],
			'next minute not yet'              => ['2026-11-03 12:05:05', '2026-11-03 12:05:50', '6 * * * *', 0],
			'first tick, due now'              => [null, '2026-11-03 12:05:30', '5 * * * *', 1],
			'first tick, due earlier'          => [null, '2026-11-03 12:05:30', '4 * * * *', 0],
			'long gap, daily schedule'         => ['2026-10-30 12:00:00', '2026-11-03 12:07:00', '0 2 * * *', 1],
			'long gap, older than a day only'  => ['2026-10-30 12:00:00', '2026-11-03 12:07:00', '0 12 31 10 *', 0],
			'invalid schedule'                 => ['2026-11-03 12:03:20', '2026-11-03 12:07:10', 'nonsense', 0],
		];
	}//end ticks()

	/**
	 * One tick enqueues as many runs as expected.
	 *
	 * @param string|null $previous The previous tick, or null for none.
	 * @param string      $now      This tick.
	 * @param string      $cron     The job's schedule.
	 * @param int         $runs     The expected number of enqueued runs.
	 *
	 * @return void
	 */
	#[DataProvider('ticks')]
	public function testTickEnqueuesMissedMinutesOnce(?string $previous, string $now, string $cron, int $runs): void {
		$zone = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$enqueued = $this->tick(previous: $previous, now: $now, jobs: [['id' => 'j1', 'enabled' => true, 'scheduleCron' => $cron]]);
		} finally {
			date_default_timezone_set($zone);
		}

		$this->assertSame(expected: $runs, actual: $enqueued);
	}//end testTickEnqueuesMissedMinutesOnce()

	/**
	 * A disabled job is never enqueued, a missed minute or not.
	 *
	 * @return void
	 */
	public function testDisabledJobIsNotEnqueued(): void {
		$jobs = [['id' => 'j1', 'enabled' => false, 'scheduleCron' => '5 * * * *']];
		$enqueued = $this->tick(previous: '2026-11-03 12:03:20', now: '2026-11-03 12:07:10', jobs: $jobs);

		$this->assertSame(expected: 0, actual: $enqueued);
	}//end testDisabledJobIsNotEnqueued()

	/**
	 * A job switched off yesterday after repeated failures gets no run on tonight's tick.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/export-failure-switch-off/spec.md#requirement-administrators-are-told-once-when-a-job-is-switched-off-req-efs-002
	 */
	public function testAJobSwitchedOffYesterdayIsNotEnqueuedTonight(): void {
		$jobs = [[
			'id'                  => 'j-nightly',
			'enabled'             => false,
			'scheduleCron'        => '0 2 * * *',
			'consecutiveFailures' => 3,
			'pausedReason'        => 'Switched off after 3 failed runs in a row',
			'pausedAt'            => '2026-11-02T02:00:40+00:00',
		],
		];
		$enqueued = $this->tick(previous: '2026-11-03 01:55:00', now: '2026-11-03 02:00:10', jobs: $jobs);

		$this->assertSame(expected: 0, actual: $enqueued);
	}//end testAJobSwitchedOffYesterdayIsNotEnqueuedTonight()

	/**
	 * Run one tick and count the enqueued runs.
	 *
	 * @param string|null                      $previous The previous tick, or null for none.
	 * @param string                           $now      This tick.
	 * @param array<int, array<string, mixed>> $jobs     The export jobs.
	 *
	 * @return int
	 */
	private function tick(?string $previous, string $now, array $jobs): int {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn((int)strtotime($now . ' UTC'));

		$jobService = $this->createMock(originalClassName: ExportJobService::class);
		$jobService->method('listJobs')->willReturn($jobs);

		$enqueued = 0;
		$runs = $this->createMock(originalClassName: ExportRunService::class);
		$runs->method('createPendingRun')->willReturnCallback(
			static function () use (&$enqueued): array {
				$enqueued++;
				return [];
			}
		);

		$job = new ExportSchedulerJob(
			time: $time,
			jobs: $jobService,
			runs: $runs,
			cron: new CronExpressionHelper(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			systemAccount: $this->signedInAccount(),
		);
		if ($previous !== null) {
			$job->setLastRun((int)strtotime($previous . ' UTC'));
		}

		(new ReflectionMethod($job, 'run'))->invoke($job, null);
		return $enqueued;
	}//end tick()

	/**
	 * A system account whose session already has a user, so jobs run as that user.
	 *
	 * @return SystemServiceAccount The account.
	 */
	private function signedInAccount(): SystemServiceAccount {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));

		return new SystemServiceAccount(
			userManager: $this->createMock(originalClassName: IUserManager::class),
			userSession: $session,
			random: $this->createMock(originalClassName: ISecureRandom::class)
		);
	}//end signedInAccount()
}//end class
