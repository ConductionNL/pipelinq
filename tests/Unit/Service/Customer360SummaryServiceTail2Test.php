<?php

/**
 * Tail coverage for Customer360SummaryService: failing timeline / lead
 * reads, an unconfigured lead schema and a present last-activity date.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\ActivityTimelineService;
use OCA\Pipelinq\Service\Customer360SummaryService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tail tests for Customer360SummaryService.
 */
#[CoversClass(\OCA\Pipelinq\Service\Customer360SummaryService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class Customer360SummaryServiceTail2Test extends TestCase {
	/**
	 * @var ActivityTimelineService&MockObject
	 */
	private ActivityTimelineService $timeline;

	/**
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service.
	 *
	 * @param string $leadSchema The configured lead schema ('' = unconfigured).
	 *
	 * @return Customer360SummaryService
	 */
	private function build(string $leadSchema = 'lead'): Customer360SummaryService {
		$this->timeline = $this->createMock(ActivityTimelineService::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('findByType')->willReturn([]);

		$registerResolver = $this->createMock(RegisterResolverService::class);
		$registerResolver->method('resolve')->willReturn('pipelinq');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'lead_schema' ? $leadSchema : $default
		);

		return new Customer360SummaryService(
			registerResolver: $registerResolver,
			appConfig: $appConfig,
			ticketService: $ticketService,
			activityTimeline: $this->timeline,
			logger: $this->logger,
			objectService: $this->objectService,
		);
	}

	/**
	 * The newest timeline item's date becomes lastActivityAt.
	 *
	 * @return void
	 */
	public function testLastActivityIsTheNewestTimelineDate(): void {
		$service = $this->build();
		$this->timeline->expects($this->once())->method('getTimeline')
			->with('client', 'c-1', ['_page' => 1, '_limit' => 1])
			->willReturn(['items' => [['date' => '2026-12-01T10:00:00+00:00']]]);
		$this->objectService->method('findAll')->willReturn([['value' => 250, 'status' => 'open']]);

		$summary = $service->getSummary(clientId: 'c-1');

		$this->assertSame('2026-12-01T10:00:00+00:00', $summary['lastActivityAt']);
		$this->assertSame(1, $summary['openLeadCount']);
		$this->assertSame(250.0, $summary['openLeadValue']);
	}

	/**
	 * A failing timeline lookup is logged and degrades to a null lastActivityAt.
	 *
	 * @return void
	 */
	public function testTimelineFailureDegradesToNullLastActivity(): void {
		$service = $this->build();
		$this->timeline->method('getTimeline')->willThrowException(new RuntimeException('timeline down'));
		$this->objectService->method('findAll')->willReturn([]);
		$this->logger->expects($this->once())->method('warning')->with(
			'Customer360SummaryService: last-activity lookup failed',
			['clientId' => 'c-1', 'exception' => 'timeline down']
		);

		$summary = $service->getSummary(clientId: 'c-1');

		$this->assertNull($summary['lastActivityAt']);
	}

	/**
	 * A failing lead read is logged and yields no open leads.
	 *
	 * @return void
	 */
	public function testLeadReadFailureYieldsNoLeads(): void {
		$service = $this->build();
		$this->timeline->method('getTimeline')->willReturn(['items' => []]);
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('or down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Customer360SummaryService: lead findAll failed',
			['error' => 'or down']
		);

		$summary = $service->getSummary(clientId: 'c-1');

		$this->assertSame(0, $summary['openLeadCount']);
		$this->assertSame(0.0, $summary['openLeadValue']);
		$this->assertNull($summary['lastActivityAt']);
	}

	/**
	 * Without a configured lead schema OpenRegister is not queried at all.
	 *
	 * @return void
	 */
	public function testUnconfiguredLeadSchemaSkipsTheQuery(): void {
		$service = $this->build(leadSchema: '');
		$this->timeline->method('getTimeline')->willReturn(['items' => []]);
		$this->objectService->expects($this->never())->method('findAll');

		$summary = $service->getSummary(clientId: 'c-1');

		$this->assertSame(0, $summary['openLeadCount']);
	}
}
