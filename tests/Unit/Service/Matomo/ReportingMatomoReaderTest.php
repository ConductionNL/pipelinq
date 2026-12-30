<?php

/**
 * Unit tests for ReportingMatomoReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Matomo;

use OCA\Pipelinq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Pipelinq\Service\Matomo\MatomoReportService;
use OCA\Pipelinq\Service\Matomo\ReportingMatomoReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\Matomo\ReportingMatomoReader::class)]
class ReportingMatomoReaderTest extends TestCase {

	/**
	 * The page gets the reports, and the connection row gets how the read went, once.
	 *
	 * @return void
	 */
	public function testThePageGetsTheReportsAndTheRowGetsTheOutcome(): void {
		$report  = [
			'connected' => true,
			'reason' => '',
			'from' => '2026-08-01',
			'to' => '2026-08-31',
			'campaigns' => [],
			'referrerTypes' => [],
			'goals' => [],
		];
		$outcome = ['connected' => false, 'failure' => 'refused', 'reason' => 'Matomo refused the read. Token is invalid.'];

		$reader = $this->createMock(originalClassName: MatomoReportService::class);
		$reader->expects($this->once())->method('read')
			->with('2026-08-01', '2026-08-31')
			->willReturn(['report' => $report, 'outcome' => $outcome]);

		$connections = $this->createMock(originalClassName: ConnectionReportServiceInterface::class);
		$connections->expects($this->once())->method('reportMatomoRead')->with($outcome)->willReturn(true);

		$answer = (new ReportingMatomoReader(reader: $reader, connections: $connections))
			->report(from: '2026-08-01', to: '2026-08-31');

		$this->assertSame(expected: $report, actual: $answer);
	}//end testThePageGetsTheReportsAndTheRowGetsTheOutcome()

	/**
	 * The page's answer stands when the row's report could not be sent.
	 *
	 * @return void
	 */
	public function testThePageAnswerStandsWhenTheRowReportIsNotSent(): void {
		$report = ['connected' => false, 'reason' => 'No Matomo source is configured under matomo.source_id.'];

		$reader = $this->createMock(originalClassName: MatomoReportService::class);
		$reader->method('read')->willReturn(['report' => $report, 'outcome' => $report]);

		$connections = $this->createMock(originalClassName: ConnectionReportServiceInterface::class);
		$connections->method('reportMatomoRead')->willReturn(false);

		$answer = (new ReportingMatomoReader(reader: $reader, connections: $connections))
			->report(from: '2026-08-01', to: '2026-08-31');

		$this->assertSame(expected: $report, actual: $answer);
	}//end testThePageAnswerStandsWhenTheRowReportIsNotSent()

	/**
	 * The visits go to the page, and how their read went goes to the row.
	 *
	 * @return void
	 */
	public function testTheVisitsReadIsReportedToTheRowToo(): void {
		$report  = ['connected' => true, 'reason' => '', 'from' => '2026-08-01', 'to' => '2026-08-31', 'visits' => 12];
		$outcome = ['connected' => true, 'failure' => '', 'reason' => ''];

		$reader = $this->createMock(originalClassName: MatomoReportService::class);
		$reader->expects($this->once())->method('readVisits')
			->with('2026-08-01', '2026-08-31')
			->willReturn(['report' => $report, 'outcome' => $outcome]);

		$connections = $this->createMock(originalClassName: ConnectionReportServiceInterface::class);
		$connections->expects($this->once())->method('reportMatomoRead')->with($outcome)->willReturn(true);

		$answer = (new ReportingMatomoReader(reader: $reader, connections: $connections))
			->visits(from: '2026-08-01', to: '2026-08-31');

		$this->assertSame(expected: $report, actual: $answer);
	}//end testTheVisitsReadIsReportedToTheRowToo()
}//end class
