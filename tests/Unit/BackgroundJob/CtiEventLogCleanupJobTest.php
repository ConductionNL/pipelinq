<?php

/**
 * Unit tests for CtiEventLogCleanupJob.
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

use OCA\Pipelinq\BackgroundJob\CtiEventLogCleanupJob;
use OCA\Pipelinq\Kernel\Contracts\CtiServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The daily purge of the CTI event log logs its count and survives a failing purge.
 */
class CtiEventLogCleanupJobTest extends TestCase
{

    /**
     * Run the job's protected run().
     *
     * @param CtiServiceInterface $service The CTI service.
     * @param LoggerInterface     $logger  The logger.
     *
     * @return CtiEventLogCleanupJob The job that ran.
     */
    private function runJob(CtiServiceInterface $service, LoggerInterface $logger): CtiEventLogCleanupJob
    {
        $job = new CtiEventLogCleanupJob($this->createMock(ITimeFactory::class), $service, $logger);
        (new ReflectionMethod($job, 'run'))->invoke($job, null);

        return $job;
    }//end runJob()

    /**
     * The job runs once a day.
     *
     * @return void
     */
    public function testRunsDaily(): void
    {
        $job = new CtiEventLogCleanupJob(
            $this->createMock(ITimeFactory::class),
            $this->createMock(CtiServiceInterface::class),
            $this->createMock(LoggerInterface::class)
        );

        $this->assertSame(86400, $job->getInterval());
    }//end testRunsDaily()

    /**
     * The number of purged entries is logged for audit.
     *
     * @return void
     */
    public function testLogsTheNumberOfPurgedEntries(): void
    {
        $service = $this->createMock(CtiServiceInterface::class);
        $service->expects($this->once())->method('purgeOldEventLog')->willReturn(42);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')
            ->with('CTI event log cleanup completed', ['deleted' => 42]);
        $logger->expects($this->never())->method('error');

        $this->runJob($service, $logger);
    }//end testLogsTheNumberOfPurgedEntries()

    /**
     * A failing purge is logged as an error and not thrown.
     *
     * @return void
     */
    public function testFailingPurgeIsLoggedNotThrown(): void
    {
        $service = $this->createMock(CtiServiceInterface::class);
        $service->method('purgeOldEventLog')->willThrowException(new RuntimeException('locked'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with('CTI event log cleanup failed', ['exception' => 'locked']);
        $logger->expects($this->never())->method('info');

        $this->runJob($service, $logger);
    }//end testFailingPurgeIsLoggedNotThrown()
}//end class
