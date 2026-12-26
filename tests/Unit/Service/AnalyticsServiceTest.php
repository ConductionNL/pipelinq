<?php

/**
 * Unit tests for the Klantbeeld 360 AnalyticsService.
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
 * @spec openspec/changes/klantbeeld-360/tasks.md#task-1.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\AnalyticsService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests AnalyticsService overview / trends / funnels aggregation and
 * error-path semantics (never leaks the underlying exception text).
 */
class AnalyticsServiceTest extends TestCase {
	/**
	 * Build a service with deterministic config and a fake ObjectService.
	 *
	 * Ticket subtypes (request / complaint / contactmoment) all live on the one
	 * `ticket` schema, so their fixtures are keyed `ticket_schema:<ticketType>`
	 * — the fake mirrors the `ticketType` discriminator the service filters on.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-collection fixture rows.
	 * @param bool $registerMissing Force the app-config `register` empty.
	 * @param bool $throwFromObjectService Force the fake to throw on findAll.
	 *
	 * @return AnalyticsService
	 */
	private function buildService(
		array $byCollection = [],
		bool $registerMissing = false,
		bool $throwFromObjectService = false,
	): AnalyticsService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = '') use ($registerMissing): string {
				if ($key === 'register') {
					return $registerMissing === true ? '' : 'register-1';
				}
				return $key;
			}
		);

		$objectService = $this->createFakeObjectService(
			byCollection: $byCollection,
			throwAlways: $throwFromObjectService
		);

		$logger = $this->createMock(LoggerInterface::class);

		return new AnalyticsService(
			appConfig: $appConfig,
			logger: $logger,
			ticketService: $this->createTicketService(
				byCollection: $byCollection,
				registerMissing: $registerMissing
			),
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}

	/**
	 * A fixture-backed ObjectService satisfying the ADR-084 contract.
	 *
	 * Extends OpenRegister's ObjectService so the double satisfies the
	 * `ObjectServiceInterface` type-hint the service now declares; `findAll()`
	 * is overridden with the parent signature EXACTLY, because PHP checks
	 * compatibility at class-load time.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-collection fixture rows.
	 * @param bool $throwAlways Force the fake to throw on findAll.
	 *
	 * @return ObjectServiceInterface
	 */
	private function createFakeObjectService(array $byCollection, bool $throwAlways): ObjectServiceInterface {
		return new class($byCollection, $throwAlways) extends ObjectService {
			/**
			 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-collection fixture rows.
			 * @param bool $throwAlways Force the fake to throw on findAll.
			 */
			public function __construct(
				private array $byCollection,
				private bool $throwAlways,
			) {
			}

			/**
			 * @param array<string, mixed> $config        The query configuration.
			 * @param bool                 $_rbac         Whether to enforce RBAC checks.
			 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(
				array $config = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				if ($this->throwAlways === true) {
					throw new \RuntimeException('boom');
				}
				$filters = ($config['filters'] ?? []);
				$key = (string)($filters['schema'] ?? '');
				if (isset($filters['ticketType']) === true) {
					$key .= ':' . (string)$filters['ticketType'];
				}
				return $this->byCollection[$key] ?? [];
			}
		};
	}

	/**
	 * A TicketService stub serving the `ticket_schema:<ticketType>` fixtures.
	 *
	 * Mirrors the real resolver's fail-soft contract: an unconfigured register
	 * yields an empty row set rather than an exception.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-collection fixture rows.
	 * @param bool $registerMissing Force the ticket surface unconfigured.
	 *
	 * @return TicketService&MockObject
	 */
	private function createTicketService(array $byCollection, bool $registerMissing): TicketService {
		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('getRegisterId')->willReturn($registerMissing === true ? '' : 'register-1');
		$ticketService->method('getSchemaId')->willReturn('ticket_schema');
		$ticketService->method('isConfigured')->willReturn($registerMissing === false);
		$ticketService->method('findByType')->willReturnCallback(
			static function (string $ticketType) use ($byCollection, $registerMissing): array {
				if ($registerMissing === true) {
					return [];
				}
				return $byCollection['ticket_schema:' . $ticketType] ?? [];
			}
		);

		return $ticketService;
	}

	/**
	 * getOverview returns conversion-rate, contact volume, satisfaction
	 * score plus a previousPeriod block of the same shape.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetOverviewReturnsAllKpiFields(): void {
		$recent = (new \DateTimeImmutable('-3 days'))->format(\DateTimeInterface::ATOM);
		$earlier = (new \DateTimeImmutable('-40 days'))->format(\DateTimeInterface::ATOM);

		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				['status' => 'won',  'createdAt' => $recent,  'value' => 100],
				['status' => 'lost', 'createdAt' => $recent,  'value' => 0],
				['status' => 'open', 'createdAt' => $recent,  'value' => 0],
				['status' => 'won',  'createdAt' => $earlier, 'value' => 0],
			],
			// request.requestedAt -> ticket.occurredAt, completion -> resolvedAt.
			'ticket_schema:request' => [
				['occurredAt' => $recent, 'resolvedAt' => $recent, 'status' => 'completed'],
			],
			// contactmoment.contactedAt -> ticket.occurredAt.
			'ticket_schema:interaction' => [
				['occurredAt' => $recent],
				['occurredAt' => $recent],
				['occurredAt' => $earlier],
			],
		]);

		$overview = $service->getOverview(period: 'month');

		$this->assertSame(33.3, $overview['leadConversionRate']);
		$this->assertSame(0.0, $overview['avgRequestResolutionTime']);
		$this->assertSame(2, $overview['contactMomentVolume']);
		// CSAT is sourced from the OpenRegister forms leaf (NC Forms) and is
		// null until that leaf exposes a query helper; see
		// openspec/changes/migrate-forms-to-forms-leaf.
		$this->assertNull($overview['customerSatisfactionScore']);
		$this->assertSame('month', $overview['period']);
		$this->assertArrayHasKey('previousPeriod', $overview);
		$this->assertArrayHasKey('leadConversionRate', $overview['previousPeriod']);
		$this->assertSame(
			['leadConversionRate', 'avgRequestResolutionTime', 'contactMomentVolume', 'customerSatisfactionScore', 'period', 'previousPeriod'],
			array_keys($overview)
		);
	}

	/**
	 * The previous window has the same length as the current one and ends
	 * where it starts: a contact moment just inside each edge counts in the
	 * window it is in, one just past the far edge of the previous window
	 * counts in neither. Times are relative to now, an hour from each edge.
	 *
	 * @param string $period The period.
	 * @param int    $days   Its length in days.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-periods-and-delivery/spec.md#REQ-RPD-001
	 */
	#[DataProvider('overviewPeriods')]
	public function testThePreviousWindowHasTheSameLengthAndEndsWhereTheCurrentStarts(string $period, int $days): void {
		$ago = static fn (int $hours): string => (new \DateTimeImmutable(sprintf('-%d hours', $hours)))->format(\DateTimeInterface::ATOM);
		$length = ($days * 24);

		$service = $this->buildService(byCollection: [
			'ticket_schema:interaction' => [
				['occurredAt' => $ago(1)],
				['occurredAt' => $ago($length - 1)],
				['occurredAt' => $ago($length + 1)],
				['occurredAt' => $ago(2 * $length - 1)],
				['occurredAt' => $ago(2 * $length + 1)],
			],
		]);

		$overview = $service->getOverview(period: $period);

		$this->assertSame(2, $overview['contactMomentVolume']);
		$this->assertSame(2, $overview['previousPeriod']['contactMomentVolume']);
		$this->assertSame($period, $overview['period']);
	}

	/**
	 * The overview periods and their lengths in days.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function overviewPeriods(): array {
		return [
			'week' => ['week', 7],
			'month' => ['month', 30],
			'quarter' => ['quarter', 90],
			'year' => ['year', 365],
		];
	}

	/**
	 * Empty survey responses yield a null customerSatisfactionScore.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetOverviewReturnsNullScoreWhenNoSurveyResponses(): void {
		$service = $this->buildService(byCollection: []);
		$overview = $service->getOverview(period: 'month');
		$this->assertNull($overview['customerSatisfactionScore']);
		$this->assertNull($overview['leadConversionRate']);
		$this->assertNull($overview['avgRequestResolutionTime']);
		$this->assertSame(0, $overview['contactMomentVolume']);
	}

	/**
	 * getTrends throws InvalidArgumentException for an unsupported metric.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetTrendsRejectsUnsupportedMetric(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unsupported metric');

		$service = $this->buildService();
		$service->getTrends(metric: 'meaning-of-life', period: 'month');
	}

	/**
	 * getTrends returns an empty series array when the dataset is empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetTrendsReturnsEmptySeriesForNoData(): void {
		$service = $this->buildService(byCollection: ['lead_schema' => []]);

		$payload = $service->getTrends(metric: 'leads', period: 'month');
		$this->assertSame('leads', $payload['metric']);
		$this->assertSame('month', $payload['period']);
		$this->assertSame([], $payload['series']);
	}

	/**
	 * getTrends groups requests by category, excluding zero-count buckets.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetTrendsRequestsByCategoryBuildsBars(): void {
		$recent = (new \DateTimeImmutable('-2 days'))->format(\DateTimeInterface::ATOM);

		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [
				['occurredAt' => $recent, 'category' => 'belastingen'],
				['occurredAt' => $recent, 'category' => 'belastingen'],
				['occurredAt' => $recent, 'category' => 'vergunningen'],
				['occurredAt' => $recent, 'category' => ''],
			],
		]);

		$payload = $service->getTrends(metric: 'requests-by-category', period: 'month');
		$this->assertSame('requests-by-category', $payload['metric']);
		$this->assertCount(2, $payload['series']);
		$this->assertSame('belastingen', $payload['series'][0]['date']);
		$this->assertSame(2, $payload['series'][0]['value']);
	}

	/**
	 * getFunnels returns conversion + resolution rates plus per-status counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetFunnelsAggregatesRates(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				['status' => 'open'],
				['status' => 'won'],
				['status' => 'won'],
				['status' => 'lost'],
			],
			'ticket_schema:request' => [
				['status' => 'new'],
				['status' => 'completed'],
				['status' => 'completed'],
				['status' => 'rejected'],
			],
		]);

		$funnels = $service->getFunnels();
		$this->assertSame(50.0, $funnels['leadFunnel']['conversionRate']);
		$this->assertSame(50.0, $funnels['requestFunnel']['resolutionRate']);
		$this->assertSame(2, $funnels['leadFunnel']['won']);
		$this->assertSame(2, $funnels['requestFunnel']['completed']);
	}

	/**
	 * Empty datasets in getFunnels yield null rates (avoids divide-by-zero).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard/tasks.md#task-2.3
	 */
	public function testGetFunnelsNullRatesWhenEmpty(): void {
		$service = $this->buildService();
		$funnels = $service->getFunnels();
		$this->assertNull($funnels['leadFunnel']['conversionRate']);
		$this->assertNull($funnels['requestFunnel']['resolutionRate']);
	}
}
