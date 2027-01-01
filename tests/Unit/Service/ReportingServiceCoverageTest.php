<?php

/**
 * Coverage tests for ReportingService — the failure fallbacks, the previous
 * window and trend guards, and the SLA helpers the KPI tests do not reach.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReportingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Coverage tests for ReportingService.
 */
#[CoversClass(\OCA\Pipelinq\Service\ReportingService::class)]
class ReportingServiceCoverageTest extends TestCase {

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The ticket service mock.
	 *
	 * @var TicketService&MockObject
	 */
	private TicketService&MockObject $tickets;

	/**
	 * Build the service; app config answers every default.
	 *
	 * @param array<string, string> $config App-config overrides.
	 *
	 * @return ReportingService
	 */
	private function service(array $config = []): ReportingService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->tickets = $this->createMock(TicketService::class);

		return new ReportingService($appConfig, $this->logger, $this->tickets);
	}//end service()

	/**
	 * Every KPI read falls back to its empty value, logged, when the tickets cannot be read.
	 *
	 * @return void
	 */
	public function testKpiReadsFallBackWhenTicketsFail(): void {
		$service = $this->service();
		$this->tickets->method('findByType')->willThrowException(new RuntimeException('down'));
		$messages = [];
		$this->logger->expects($this->exactly(5))->method('error')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->assertSame([], $service->getChannelDistribution('2026-01-01', '2026-01-31'));
		$this->assertSame([], $service->getChannelComparison('2026-01-01', '2026-01-31'));
		$this->assertSame([], $service->getChannelTrend('2026-01-01', '2026-01-31'));
		$this->assertSame([], $service->getAgentPerformance('2026-01-01', '2026-01-31'));
		$this->assertSame(0.0, $service->getSlaCompliance('telefoon', '2026-01-01', '2026-01-31'));
		$this->assertSame(
			[
				'ReportingService::getChannelDistribution failed',
				'ReportingService::getChannelComparison failed',
				'ReportingService::getChannelTrend failed',
				'ReportingService::getAgentPerformance failed',
				'ReportingService::getSlaCompliance failed',
			],
			$messages
		);
	}//end testKpiReadsFallBackWhenTicketsFail()

	/**
	 * Without bounds, or with an unparseable bound, there is no previous period.
	 *
	 * @return void
	 */
	public function testChannelComparisonWithoutPreviousWindow(): void {
		$service = $this->service();
		$this->tickets->expects($this->exactly(2))->method('findByType')->willReturn(
			[['channel' => 'telefoon', 'occurredAt' => '2026-01-05T10:00:00+00:00', 'outcome' => 'resolved']]
		);

		$open = $service->getChannelComparison('', '');
		$this->assertSame(1, $open['telefoon']['total']);
		$this->assertNull($open['telefoon']['previous']);

		$bad = $service->getChannelComparison('2026-01-01', '2026-99-99');
		$this->assertNull($bad['telefoon']['previous']);
	}//end testChannelComparisonWithoutPreviousWindow()

	/**
	 * A contact moment whose time cannot be parsed is left out of the trend.
	 *
	 * @return void
	 */
	public function testChannelTrendSkipsUnparseableTime(): void {
		$service = $this->service();
		$this->tickets->method('findByType')->willReturn(
			[
				['channel' => 'chat', 'occurredAt' => 'not-a-date'],
				['channel' => 'chat', 'occurredAt' => '2026-01-05T10:00:00+00:00'],
			]
		);

		$this->assertSame(['chat' => ['2026-01' => 1]], $service->getChannelTrend('', '', 'monthly'));
	}//end testChannelTrendSkipsUnparseableTime()

	/**
	 * Chat compliance counts the moments whose wait time is within 30 seconds.
	 *
	 * @return void
	 */
	public function testSlaComplianceForChat(): void {
		$service = $this->service();
		$this->tickets->method('findByType')->willReturn(
			[
				['channel' => 'chat', 'occurredAt' => '2026-01-05', 'channelMetadata' => ['waitTime' => 30]],
				['channel' => 'chat', 'occurredAt' => '2026-01-05', 'channelMetadata' => ['waitTime' => 31]],
				['channel' => 'chat', 'occurredAt' => '2026-01-05'],
				['channel' => 'email', 'occurredAt' => '2026-01-05'],
			]
		);

		$this->assertSame(33.3, $service->getSlaCompliance('chat', '2026-01-01', '2026-01-31'));
	}//end testSlaComplianceForChat()

	/**
	 * The targets are read per channel and metric, defaults included.
	 *
	 * @return void
	 */
	public function testGetSlaTargets(): void {
		$targets = $this->service(['sla_chat_response_seconds' => '45'])->getSlaTargets();

		$this->assertSame('45', $targets['chat']['response_seconds']);
		$this->assertSame('30', $targets['telefoon']['wait_seconds']);
	}//end testGetSlaTargets()

	/**
	 * No contacts is 0% and red; within five points under target is orange.
	 *
	 * @return void
	 */
	public function testCalculateSlaComplianceStatuses(): void {
		$service = $this->service();

		$this->assertSame(['compliance' => 0.0, 'target' => 90.0, 'status' => 'red'], $service->calculateSlaCompliance('telefoon', 0, 0));
		$this->assertSame(['compliance' => 87.0, 'target' => 90.0, 'status' => 'orange'], $service->calculateSlaCompliance('telefoon', 100, 87));
		$this->assertSame('red', $service->calculateSlaCompliance('telefoon', 100, 84)['status']);
		$this->assertSame('green', $service->calculateSlaCompliance('telefoon', 100, 90)['status']);
	}//end testCalculateSlaComplianceStatuses()
}//end class
