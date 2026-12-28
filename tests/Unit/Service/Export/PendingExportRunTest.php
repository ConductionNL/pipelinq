<?php

/**
 * Unit tests for PendingExportRun.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\PendingExportRun;
use PHPUnit\Framework\TestCase;

/**
 * A pending export run read from its stored row.
 */
class PendingExportRunTest extends TestCase {

	/**
	 * The id prefers `id`, then `uuid`, and is empty when neither is set.
	 *
	 * @return void
	 */
	public function testTheRunIdPrefersIdThenUuid(): void {
		$this->assertSame(expected: 'r-1', actual: (new PendingExportRun(run: ['id' => 'r-1', 'uuid' => 'u-1']))->runId());
		$this->assertSame(expected: 'u-1', actual: (new PendingExportRun(run: ['uuid' => 'u-1']))->runId());
		$this->assertSame(expected: '', actual: (new PendingExportRun(run: []))->runId());
	}//end testTheRunIdPrefersIdThenUuid()

	/**
	 * The job id is read from the run, empty when absent.
	 *
	 * @return void
	 */
	public function testTheJobIdIsReadFromTheRun(): void {
		$this->assertSame(expected: 'job-4', actual: (new PendingExportRun(run: ['jobId' => 'job-4']))->jobId());
		$this->assertSame(expected: '', actual: (new PendingExportRun(run: []))->jobId());
	}//end testTheJobIdIsReadFromTheRun()

	/**
	 * The watermark is the stored value, or null when it is missing or empty.
	 *
	 * @return void
	 */
	public function testTheWatermarkIsNullWhenMissingOrEmpty(): void {
		$stored = new PendingExportRun(run: ['watermarkFrom' => '2026-12-01T00:00:00+00:00']);
		$this->assertSame(expected: '2026-12-01T00:00:00+00:00', actual: $stored->watermarkFrom());
		$this->assertNull(actual: (new PendingExportRun(run: ['watermarkFrom' => '']))->watermarkFrom());
		$this->assertNull(actual: (new PendingExportRun(run: []))->watermarkFrom());
	}//end testTheWatermarkIsNullWhenMissingOrEmpty()
}//end class
