<?php

/**
 * Unit tests for Customer360SummaryService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/klantbeeld-360-activation/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ActivityTimelineService;
use OCA\Pipelinq\Service\Customer360SummaryService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the customer-360 consolidated summary aggregation.
 *
 * @spec openspec/specs/customer-360/spec.md#requirement-consolidated-customer-360-summary
 */
class Customer360SummaryServiceTest extends TestCase {
	/**
	 * The ticket resolver mock (unify-ticket-supertype).
	 *
	 * @var TicketService&MockObject
	 */
	private TicketService $ticketService;

	/**
	 * The activity timeline mock (last-activity lookup).
	 *
	 * @var ActivityTimelineService&MockObject
	 */
	private ActivityTimelineService $activityTimeline;

	/**
	 * The mocked OpenRegister ObjectService (leads).
	 *
	 * @var \OCA\OpenRegister\Service\ObjectServiceInterface&MockObject
	 */
	private \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService;

	/**
	 * Leads returned by the mocked ObjectService for `findAll(lead)`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $leads = [];

	/**
	 * Set up fixtures with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->ticketService = $this->createMock(TicketService::class);
		$this->activityTimeline = $this->createMock(ActivityTimelineService::class);
		$this->objectService = $this->createMock(\OCA\OpenRegister\Service\ObjectService::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService);

		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config): array {
				$schema = (string)($config['filters']['schema'] ?? '');
				if ($schema === 'lead') {
					return $this->leads;
				}
				return [];
			}
		);

		$registerResolver = $this->createMock(RegisterResolverService::class);
		$registerResolver->method('resolve')->willReturn('pipelinq');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				return match ($key) {
					'lead_schema' => 'lead',
					default => $default,
				};
			}
		);

		$this->activityTimeline->method('getTimeline')->willReturn(['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1]);

		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new Customer360SummaryService($registerResolver,
			$appConfig,
			$this->ticketService,
			$this->activityTimeline,
			$logger,
			objectService: $this->objectService,
		);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @var Customer360SummaryService
	 */
	private Customer360SummaryService $service;

	/**
	 * Configure `TicketService::findByType()` to return a fixed set of open
	 * tickets per ticketType, keyed by TicketService::TYPE_*.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byType Tickets per type.
	 *
	 * @return void
	 */
	private function stubTicketsByType(array $byType): void {
		$this->ticketService->method('findByType')->willReturnCallback(
			static function (string $ticketType) use ($byType): array {
				return $byType[$ticketType] ?? [];
			}
		);
	}//end stubTicketsByType()

	/**
	 * Open tickets are counted across all four ticketTypes, spanning statuses
	 * the equality-only declarative primitives cannot express as one filter.
	 *
	 * @return void
	 */
	public function testOpenTicketCountSpansAllTicketTypes(): void {
		$this->stubTicketsByType(
			[
				TicketService::TYPE_REQUEST => [['title' => 'R1']],
				TicketService::TYPE_COMPLAINT => [['title' => 'C1']],
				TicketService::TYPE_MELDING => [['title' => 'ML1']],
				TicketService::TYPE_CONTACTMOMENT => [['title' => 'M1'], ['title' => 'M2']],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(expected: 5, actual: $summary['openTicketCount']);
		$this->assertSame(
			expected: ['request' => 1, 'complaint' => 1, 'melding' => 1, 'interaction' => 2],
			actual: $summary['openTicketsByType']
		);
	}//end testOpenTicketCountSpansAllTicketTypes()

	/**
	 * A `slaDeadline` already in the past counts as breached.
	 *
	 * @return void
	 */
	public function testSlaBreachedForPastDeadline(): void {
		$past = (new DateTimeImmutable('-2 days'))->format('c');
		$this->stubTicketsByType(
			[
				TicketService::TYPE_COMPLAINT => [['title' => 'Overdue', 'slaDeadline' => $past]],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(1, $summary['sla']['breached']);
		$this->assertSame(0, $summary['sla']['atRisk']);
	}//end testSlaBreachedForPastDeadline()

	/**
	 * A `slaDeadline` within the 24h lookahead window (but not yet past)
	 * counts as at-risk, not breached.
	 *
	 * @return void
	 */
	public function testSlaAtRiskForNearFutureDeadline(): void {
		$soon = (new DateTimeImmutable('+2 hours'))->format('c');
		$this->stubTicketsByType(
			[
				TicketService::TYPE_REQUEST => [['title' => 'Imminent', 'slaDeadline' => $soon]],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(0, $summary['sla']['breached']);
		$this->assertSame(1, $summary['sla']['atRisk']);
	}//end testSlaAtRiskForNearFutureDeadline()

	/**
	 * A `slaDeadline` well beyond the at-risk window is neither breached nor
	 * at-risk.
	 *
	 * @return void
	 */
	public function testSlaOnTrackForFarFutureDeadline(): void {
		$far = (new DateTimeImmutable('+10 days'))->format('c');
		$this->stubTicketsByType(
			[
				TicketService::TYPE_REQUEST => [['title' => 'Plenty of time', 'slaDeadline' => $far]],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(0, $summary['sla']['breached']);
		$this->assertSame(0, $summary['sla']['atRisk']);
	}//end testSlaOnTrackForFarFutureDeadline()

	/**
	 * The summary payload carries no queue plane: the concept is retired, so a
	 * consumer that still reads `queues` / `queueCount` fails loudly here rather
	 * than rendering a silent zero.
	 *
	 * @return void
	 */
	public function testSummaryCarriesNoQueuePlane(): void {
		$this->stubTicketsByType(
			[
				TicketService::TYPE_REQUEST => [
					['title' => 'R1'],
					['title' => 'R2'],
				],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertArrayNotHasKey('queues', $summary);
		$this->assertArrayNotHasKey('queueCount', $summary);
		$this->assertSame(2, $summary['openTicketCount']);
	}//end testSummaryCarriesNoQueuePlane()

	/**
	 * Open-lead count and summed value are read via the shared ObjectService,
	 * scoped to the client + status=open.
	 *
	 * @return void
	 */
	public function testOpenLeadCountAndValue(): void {
		$this->stubTicketsByType([]);
		$this->leads = [
			['title' => 'Lead 1', 'value' => 1000],
			['title' => 'Lead 2', 'value' => 2500],
		];

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(2, $summary['openLeadCount']);
		$this->assertSame(3500.0, $summary['openLeadValue']);
	}//end testOpenLeadCountAndValue()

	/**
	 * RBAC scoping: an object the caller may not read never reaches this
	 * service (OpenRegister's ObjectService/TicketService already filter it
	 * out), so the summary only ever reflects what was actually returned —
	 * simulated here by a "hidden" ticket simply being absent from the mocked
	 * findByType() result set.
	 *
	 * @return void
	 */
	public function testRbacHiddenTicketsDoNotContribute(): void {
		// Only ONE of two tickets is "visible" — the hidden one is never
		// returned by findByType(), mirroring RBAC-filtered OR reads.
		$this->stubTicketsByType(
			[
				TicketService::TYPE_REQUEST => [['title' => 'Visible to caller']],
			]
		);
		// A hidden lead is likewise simply absent from findAll()'s result.
		$this->leads = [['title' => 'Visible lead', 'value' => 500]];

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(1, $summary['openTicketCount']);
		$this->assertSame(1, $summary['openLeadCount']);
		$this->assertSame(500.0, $summary['openLeadValue']);
	}//end testRbacHiddenTicketsDoNotContribute()

	/**
	 * A missing/unparsable `slaDeadline` is silently skipped, never thrown.
	 *
	 * @return void
	 */
	public function testMissingSlaDeadlineIsSkippedNotThrown(): void {
		$this->stubTicketsByType(
			[
				TicketService::TYPE_CONTACTMOMENT => [['title' => 'No deadline'], ['title' => 'Bad', 'slaDeadline' => 'not-a-date']],
			]
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(2, $summary['openTicketCount']);
		$this->assertSame(0, $summary['sla']['breached']);
		$this->assertSame(0, $summary['sla']['atRisk']);
	}//end testMissingSlaDeadlineIsSkippedNotThrown()

	/**
	 * The tickets waiting for the client are its requests, complaints and
	 * meldingen in status `awaiting_customer`, each asked with the client and
	 * the status; contact moments are never asked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
	 */
	public function testAwaitingCustomerCountsTheClientsWaitingTickets(): void {
		$asked = [];
		$this->ticketService->method('findByType')->willReturnCallback(
			static function (string $ticketType, array $extraFilters = []) use (&$asked): array {
				if (($extraFilters['status'] ?? null) !== 'awaiting_customer') {
					return [];
				}

				$asked[] = [$ticketType, $extraFilters];
				return match ($ticketType) {
					TicketService::TYPE_REQUEST => [
						['client' => 'client-1', 'status' => 'awaiting_customer'],
						['client' => 'client-1', 'status' => 'awaiting_customer'],
					],
					TicketService::TYPE_COMPLAINT => [['client' => 'client-1', 'status' => 'awaiting_customer']],
					TicketService::TYPE_CONTACTMOMENT => [['client' => 'client-1', 'status' => 'awaiting_customer']],
					default => [],
				};
			}
		);

		$summary = $this->service->getSummary('client-1');

		$this->assertSame(expected: 3, actual: $summary['awaitingCustomerCount']);
		$this->assertSame(
			expected: [
				[TicketService::TYPE_REQUEST, ['client' => 'client-1', 'status' => 'awaiting_customer']],
				[TicketService::TYPE_COMPLAINT, ['client' => 'client-1', 'status' => 'awaiting_customer']],
				[TicketService::TYPE_MELDING, ['client' => 'client-1', 'status' => 'awaiting_customer']],
			],
			actual: $asked
		);
	}//end testAwaitingCustomerCountsTheClientsWaitingTickets()

	/**
	 * A row of another client, or one that is not waiting, is not counted even
	 * when the store hands it back for the filter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
	 */
	public function testAwaitingCustomerRechecksEveryRow(): void {
		$this->ticketService->method('findByType')->willReturnCallback(
			static function (string $ticketType, array $extraFilters = []): array {
				if (($extraFilters['status'] ?? null) !== 'awaiting_customer' || $ticketType !== TicketService::TYPE_REQUEST) {
					return [];
				}

				return [
					['client' => 'client-1', 'status' => 'awaiting_customer'],
					['client' => 'client-2', 'status' => 'awaiting_customer'],
					['client' => 'client-1', 'status' => 'in_progress'],
					['status' => 'awaiting_customer'],
				];
			}
		);

		$this->assertSame(expected: 1, actual: $this->service->getSummary('client-1')['awaitingCustomerCount']);
	}//end testAwaitingCustomerRechecksEveryRow()
}//end class
