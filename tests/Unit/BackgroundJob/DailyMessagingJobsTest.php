<?php

/**
 * Unit tests for the daily budget reset and cost reconciliation jobs.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\BudgetPeriodResetJob;
use OCA\Pipelinq\BackgroundJob\CostReconciliationJob;
use OCA\Pipelinq\Kernel\Contracts\BudgetServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CostReconciliationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * A daily job logs what its service did, and a failing service never breaks the job runner.
 */
class DailyMessagingJobsTest extends TestCase
{

    /**
     * Run a job through its protected run().
     *
     * @param object $job The job.
     *
     * @return void
     */
    private function run_(object $job): void
    {
        (new ReflectionMethod($job, 'run'))->invoke($job, null);
    }//end run_()

    /**
     * The budget reset job runs once a day.
     *
     * @return void
     */
    public function testBudgetResetRunsDaily(): void
    {
        $job = new BudgetPeriodResetJob(
            $this->createMock(ITimeFactory::class),
            $this->createMock(BudgetServiceInterface::class),
            $this->createMock(LoggerInterface::class)
        );

        $this->assertSame(86400, $job->getInterval());
    }//end testBudgetResetRunsDaily()

    /**
     * The count of reset rows is logged.
     *
     * @return void
     */
    public function testBudgetResetLogsTheRowsReset(): void
    {
        $service = $this->createMock(BudgetServiceInterface::class);
        $service->expects($this->once())->method('resetPeriods')->willReturn(7);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')
            ->with('BudgetPeriodResetJob complete', ['rowsReset' => 7]);
        $logger->expects($this->never())->method('error');

        $this->run_(new BudgetPeriodResetJob($this->createMock(ITimeFactory::class), $service, $logger));
    }//end testBudgetResetLogsTheRowsReset()

    /**
     * A failing reset is logged as an error and not thrown.
     *
     * @return void
     */
    public function testBudgetResetFailureIsLoggedNotThrown(): void
    {
        $service = $this->createMock(BudgetServiceInterface::class);
        $service->method('resetPeriods')->willThrowException(new RuntimeException('db down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with('BudgetPeriodResetJob failed', ['exception' => 'db down']);
        $logger->expects($this->never())->method('info');

        $this->run_(new BudgetPeriodResetJob($this->createMock(ITimeFactory::class), $service, $logger));
    }//end testBudgetResetFailureIsLoggedNotThrown()

    /**
     * The reconciliation job runs once a day.
     *
     * @return void
     */
    public function testReconciliationRunsDaily(): void
    {
        $job = new CostReconciliationJob(
            $this->createMock(ITimeFactory::class),
            $this->createMock(CostReconciliationServiceInterface::class),
            $this->createMock(LoggerInterface::class)
        );

        $this->assertSame(86400, $job->getInterval());
    }//end testReconciliationRunsDaily()

    /**
     * The reconciliation summary is the log context.
     *
     * @return void
     */
    public function testReconciliationLogsItsSummary(): void
    {
        $summary = ['checked' => 12, 'mismatched' => 1];
        $service = $this->createMock(CostReconciliationServiceInterface::class);
        $service->expects($this->once())->method('reconcile')->willReturn($summary);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('CostReconciliationJob complete', $summary);
        $logger->expects($this->never())->method('error');

        $this->run_(new CostReconciliationJob($this->createMock(ITimeFactory::class), $service, $logger));
    }//end testReconciliationLogsItsSummary()

    /**
     * A failing reconciliation is logged as an error and not thrown.
     *
     * @return void
     */
    public function testReconciliationFailureIsLoggedNotThrown(): void
    {
        $service = $this->createMock(CostReconciliationServiceInterface::class);
        $service->method('reconcile')->willThrowException(new RuntimeException('provider 500'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with('CostReconciliationJob failed', ['exception' => 'provider 500']);
        $logger->expects($this->never())->method('info');

        $this->run_(new CostReconciliationJob($this->createMock(ITimeFactory::class), $service, $logger));
    }//end testReconciliationFailureIsLoggedNotThrown()
}//end class
