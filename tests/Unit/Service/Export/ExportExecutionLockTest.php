<?php

/**
 * Pipelinq ExportExecutionMailTest.
 *
 * A run whose destination is mail is delivered through ReportMailRun, not
 * uploaded, and its outcome is recorded on the run and its job.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/report-periods-and-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\Export\ExportDestinationService;
use OCA\Pipelinq\Service\Export\ExportExecutionService;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Export\ExportOwnerSession;
use OCA\Pipelinq\Service\Export\ExportRunService;
use OCA\Pipelinq\Service\Export\ExportUploadService;
use OCA\Pipelinq\Service\Export\SchemaEvolutionService;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The per-job lock of an export run on a cache without add-if-absent.
 */
#[CoversClass(\OCA\Pipelinq\Service\Export\ExportExecutionService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\PendingExportRun::class)]
class ExportExecutionLockTest extends TestCase {

	/**
	 * A run whose job lock is already held on a plain cache is skipped as an overlap.
	 *
	 * @return void
	 */
	public function testAHeldLockOnAPlainCacheSkipsTheRun(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('hasKey')->willReturn(true);
		$cache->expects($this->never())->method('set');
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$runs = $this->createMock(ExportRunService::class);
		$runs->expects($this->once())->method('markSkippedOverlap')->with('run-1', 'A run for this job is already executing.')
			->willReturn(['id' => 'run-1', 'status' => 'skipped_overlap']);

		$service = new ExportExecutionService(
			jobs: $this->createMock(ExportJobService::class),
			runs: $runs,
			data: $this->createMock(ExportDataService::class),
			uploads: $this->createMock(ExportUploadService::class),
			destinations: $this->createMock(ExportDestinationService::class),
			owner: $this->createMock(ExportOwnerSession::class),
			evolution: $this->createMock(SchemaEvolutionService::class),
			cacheFactory: $factory,
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertSame(['id' => 'run-1', 'status' => 'skipped_overlap'], $service->executeRun(run: ['id' => 'run-1', 'jobId' => 'job-1']));
	}//end testAHeldLockOnAPlainCacheSkipsTheRun()
}//end class
