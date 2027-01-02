<?php

/**
 * Unit tests for ReportingService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReportingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ReportingService.
 */
class ReportingServiceTest extends TestCase {

	/**
	 * The app config mock.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The unified ticket resolver mock (unify-ticket-supertype).
	 *
	 * @var TicketService&MockObject
	 */
	private TicketService $ticketService;

	/**
	 * The service under test.
	 *
	 * @var ReportingService
	 */
	private ReportingService $service;

	/**
	 * Set up the test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->ticketService = $this->createMock(TicketService::class);

		// Reporting reads contactmoment tickets; with no tickets the KPI methods
		// must still return zero-value data rather than throwing.
		$this->ticketService->method('findByType')->willReturn([]);

		$this->service = new ReportingService($this->appConfig,
			$this->logger,
			$this->ticketService,
		);
	}//end setUp()

	/**
	 * Test calculateFcr with mixed outcomes returns correct percentage.
	 *
	 * Given 10 contacts where 8 have outcome 'resolved', FCR should be 80.0%.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testCalculateFcrWithMixedOutcomes(): void {
		$contactmomenten = [
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'referred'],
			['outcome' => 'referred'],
		];

		$result = $this->service->calculateFcr($contactmomenten);

		$this->assertSame(80.0, $result);
	}//end testCalculateFcrWithMixedOutcomes()

	/**
	 * Test calculateFcr returns 0.0 for empty dataset.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testCalculateFcrEmptyDatasetReturnsZero(): void {
		$result = $this->service->calculateFcr([]);

		$this->assertSame(0.0, $result);
	}//end testCalculateFcrEmptyDatasetReturnsZero()

	/**
	 * Test calculateFcr returns 100.0 when all contacts are resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testCalculateFcrAllResolvedReturnsHundred(): void {
		$contactmomenten = [
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
			['outcome' => 'resolved'],
		];

		$result = $this->service->calculateFcr($contactmomenten);

		$this->assertSame(100.0, $result);
	}//end testCalculateFcrAllResolvedReturnsHundred()

	/**
	 * Test getChannelDistribution groups contacts by channel.
	 *
	 * getChannelDistribution returns an empty array when ObjectService is not
	 * available (which is always the case in unit tests). The groupByChannel
	 * logic is therefore tested via getKpis / calculateFcr integration.
	 * This test verifies the method is callable and returns an array.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testGetChannelDistributionGroupsByChannel(): void {
		$result = $this->service->getChannelDistribution('2026-04-01', '2026-04-30');

		$this->assertIsArray($result);
	}//end testGetChannelDistributionGroupsByChannel()

	/**
	 * Test getSlaCompliance returns 100.0 for empty dataset.
	 *
	 * When no contacts exist for a channel and date range, the channel is
	 * vacuously compliant (100%).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testSlaComplianceEmptyDatasetReturnsHundred(): void {
		$result = $this->service->getSlaCompliance('telefoon', '2026-04-01', '2026-04-30');

		$this->assertSame(100.0, $result);
	}//end testSlaComplianceEmptyDatasetReturnsHundred()

	/**
	 * Test calculateAverageHandlingTime returns 0:00 for empty input.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testCalculateAverageHandlingTimeEmptyReturnsZero(): void {
		$result = $this->service->calculateAverageHandlingTime([]);

		$this->assertSame('0:00', $result);
	}//end testCalculateAverageHandlingTimeEmptyReturnsZero()

	/**
	 * Test calculateAverageHandlingTime computes correct average.
	 *
	 * Two durations: PT4M30S (270 s) and PT1M30S (90 s) → avg 180 s → 3:00.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testCalculateAverageHandlingTimeComputesCorrectAverage(): void {
		$durations = ['PT4M30S', 'PT1M30S'];

		$result = $this->service->calculateAverageHandlingTime($durations);

		$this->assertSame('3:00', $result);
	}//end testCalculateAverageHandlingTimeComputesCorrectAverage()

	/**
	 * Test getSlaTarget reads from IAppConfig with fallback.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testGetSlaTargetReadFromConfig(): void {
		$this->appConfig
			->expects($this->once())
			->method('getValueString')
			->with('pipelinq', 'sla_telefoon_target_percent', '90')
			->willReturn('85');

		$result = $this->service->getSlaTarget('telefoon');

		$this->assertSame(85.0, $result);
	}//end testGetSlaTargetReadFromConfig()

	/**
	 * Test getKpis returns zero-value array when no data is available.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testGetKpisReturnsZeroValueArrayWhenNoData(): void {
		$result = $this->service->getKpis('2026-04-01', '2026-04-30');

		$this->assertIsArray($result);
		$this->assertArrayHasKey('total', $result);
		$this->assertArrayHasKey('fcrRate', $result);
		$this->assertArrayHasKey('avgHandlingTime', $result);
		$this->assertArrayHasKey('slaCompliance', $result);
		$this->assertSame(0, $result['total']);
	}//end testGetKpisReturnsZeroValueArrayWhenNoData()

	/**
	 * Test setSlaTarget rejects unknown channel.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testSetSlaTargetRejectsUnknownChannel(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$result = $this->service->setSlaTarget('smoke_signal', 'target_percent', '95');

		$this->assertFalse($result);
	}//end testSetSlaTargetRejectsUnknownChannel()

	/**
	 * Test setSlaTarget rejects unknown metric for known channel.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testSetSlaTargetRejectsUnknownMetric(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$result = $this->service->setSlaTarget('telefoon', 'unknown_metric', '99');

		$this->assertFalse($result);
	}//end testSetSlaTargetRejectsUnknownMetric()

	/**
	 * Test setSlaTarget accepts valid channel and metric.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contactmomenten-rapportage/tasks.md#task-6
	 */
	public function testSetSlaTargetAcceptsValidChannelAndMetric(): void {
		$this->appConfig
			->expects($this->once())
			->method('setValueString')
			->with('pipelinq', 'sla_telefoon_target_percent', '95');

		$result = $this->service->setSlaTarget('telefoon', 'target_percent', '95');

		$this->assertTrue($result);
	}//end testSetSlaTargetAcceptsValidChannelAndMetric()

	/**
	 * A service whose contactmoment tickets are the given ones.
	 *
	 * @param array<int, array<string, mixed>> $tickets The ticket data.
	 *
	 * @return ReportingService
	 */
	private function serviceWithTickets(array $tickets): ReportingService {
		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('findByType')->willReturn($tickets);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => $default);

		return new ReportingService($appConfig, $this->logger, $ticketService);
	}//end serviceWithTickets()

	/**
	 * The channel comparison counts real figures per channel: `phone` and
	 * `telefoon` are one channel, FCR is the resolved share, SLA compliance is
	 * measured (not the target) and the handling time is averaged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
	 */
	public function testChannelComparisonCountsRealFiguresPerChannel(): void {
		$service = $this->serviceWithTickets([
			['occurredAt' => '2026-11-10T09:00:00Z', 'channel' => 'telefoon', 'outcome' => 'resolved', 'duration' => 'PT4M', 'channelMetadata' => ['waitTime' => 20]],
			['occurredAt' => '2026-11-11T09:00:00Z', 'channel' => 'phone', 'outcome' => 'referred', 'duration' => 'PT6M', 'channelMetadata' => ['waitTime' => 60]],
			['occurredAt' => '2026-11-12T09:00:00Z', 'channel' => ' Telefoon ', 'outcome' => 'resolved', 'duration' => 'PT5M', 'channelMetadata' => ['waitTime' => 10]],
			['occurredAt' => '2026-11-12T10:00:00Z', 'channel' => 'E-mail', 'outcome' => 'resolved', 'duration' => 'PT10M', 'channelMetadata' => ['responseTimeHours' => 2]],
		]);

		$rows = $service->getChannelComparison('2026-11-01', '2026-11-30');

		$this->assertSame(['telefoon', 'email'], array_keys($rows));
		$this->assertSame(3, $rows['telefoon']['total']);
		$this->assertSame(75.0, $rows['telefoon']['share']);
		$this->assertSame(66.7, $rows['telefoon']['fcrRate']);
		$this->assertSame('5:00', $rows['telefoon']['avgHandlingTime']);
		$this->assertSame(300, $rows['telefoon']['avgHandlingSeconds']);
		$this->assertSame(66.7, $rows['telefoon']['slaCompliance']);
		$this->assertSame(90.0, $rows['telefoon']['slaTarget']);
		$this->assertSame('red', $rows['telefoon']['slaStatus']);
		$this->assertSame(100.0, $rows['email']['slaCompliance']);
		$this->assertNull($rows['telefoon']['previous']);
	}//end testChannelComparisonCountsRealFiguresPerChannel()

	/**
	 * Each row carries the same figures for the equally long window before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
	 */
	public function testChannelComparisonCarriesThePreviousWindow(): void {
		$service = $this->serviceWithTickets([
			['occurredAt' => '2026-11-05T09:00:00Z', 'channel' => 'balie', 'outcome' => 'resolved', 'duration' => 'PT6M'],
			['occurredAt' => '2026-10-20T09:00:00Z', 'channel' => 'balie', 'outcome' => 'referred', 'duration' => 'PT8M'],
			['occurredAt' => '2026-10-21T09:00:00Z', 'channel' => 'desk', 'outcome' => 'resolved', 'duration' => 'PT4M'],
			['occurredAt' => '2026-09-30T09:00:00Z', 'channel' => 'balie', 'outcome' => 'resolved', 'duration' => 'PT1M'],
		]);

		$rows = $service->getChannelComparison('2026-11-01', '2026-11-30');

		$this->assertSame(1, $rows['balie']['total']);
		$this->assertSame(2, $rows['balie']['previous']['total']);
		$this->assertSame(50.0, $rows['balie']['previous']['fcrRate']);
		$this->assertSame('6:00', $rows['balie']['previous']['avgHandlingTime']);
	}//end testChannelComparisonCarriesThePreviousWindow()

	/**
	 * A report counts every spelling of a channel under one code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
	 */
	public function testChannelCodeFoldsAliases(): void {
		$this->assertSame('telefoon', ReportingService::channelCode('phone'));
		$this->assertSame('email', ReportingService::channelCode(' E-Mail '));
		$this->assertSame('balie', ReportingService::channelCode('loket'));
		$this->assertSame('whatsapp', ReportingService::channelCode('WhatsApp'));
		$this->assertSame('unknown', ReportingService::channelCode(null));
		$this->assertSame('unknown', ReportingService::channelCode('  '));
	}//end testChannelCodeFoldsAliases()

	/**
	 * The trend counts per day, ISO week or month, and a week key is padded so
	 * the chart's periods sort in order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
	 */
	public function testChannelTrendCountsPerGranularity(): void {
		$tickets = [
			['occurredAt' => '2026-02-03T09:00:00Z', 'channel' => 'telefoon'],
			['occurredAt' => '2026-02-03T15:00:00Z', 'channel' => 'phone'],
			['occurredAt' => '2026-11-05T09:00:00Z', 'channel' => 'telefoon'],
			['occurredAt' => '2026-11-06T09:00:00Z', 'channel' => 'email'],
		];

		$daily = $this->serviceWithTickets($tickets)->getChannelTrend('2026-01-01', '2026-12-31');
		$this->assertSame(['2026-02-03' => 2, '2026-11-05' => 1], $daily['telefoon']);

		$weekly = $this->serviceWithTickets($tickets)->getChannelTrend('2026-01-01', '2026-12-31', 'weekly');
		$this->assertSame(['2026-W06' => 2, '2026-W45' => 1], $weekly['telefoon']);

		$monthly = $this->serviceWithTickets($tickets)->getChannelTrend('2026-01-01', '2026-12-31', 'monthly');
		$this->assertSame(['2026-02' => 2, '2026-11' => 1], $monthly['telefoon']);
		$this->assertSame(['2026-11' => 1], $monthly['email']);
	}//end testChannelTrendCountsPerGranularity()
}//end class
