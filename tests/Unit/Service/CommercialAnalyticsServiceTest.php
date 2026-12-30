<?php

/**
 * Unit tests for the commercial-dashboard analytics on AnalyticsService.
 *
 * Covers getCommercialOverview (revenue / won value / win rate / avg deal
 * size / weighted forecast / open pipeline value) plus the four commercial
 * trend builders (revenue, pipeline-by-stage, revenue-by-product-category,
 * top-customers).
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
 * @spec openspec/changes/commercial-dashboard/specs/commercial-dashboard/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\AnalyticsService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the commercial KPI overview and the commercial trend builders.
 *
 * @spec openspec/changes/commercial-dashboard/specs/commercial-dashboard/spec.md
 */
class CommercialAnalyticsServiceTest extends TestCase {
	/**
	 * Build a service with a fake ObjectService keyed by schema id.
	 *
	 * The IAppConfig mock returns the schema KEY as the schema id, so the
	 * fake ObjectService can resolve fixtures keyed by `lead_schema`,
	 * `posTransaction_schema`, etc.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection   Per-schema fixture rows.
	 * @param int                                              $pipelineTarget The configured pipeline target, 0 for none.
	 *
	 * @return AnalyticsService
	 */
	private function buildService(array $byCollection, int $pipelineTarget = 0): AnalyticsService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = ''): string {
				return $key === 'register' ? 'register-1' : $key;
			}
		);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $appId, string $key, int $default = 0) use ($pipelineTarget): int {
				if ($key === 'pipeline_target') {
					return $pipelineTarget;
				}

				return $default;
			}
		);

		$objectService = $this->createFakeObjectService(byCollection: $byCollection);

		$logger = $this->createMock(LoggerInterface::class);

		// Commercial KPIs read leads + POS only, so the ticket resolver is a
		// stub that never yields rows.
		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('isConfigured')->willReturn(true);
		$ticketService->method('getRegisterId')->willReturn('register-1');
		$ticketService->method('getSchemaId')->willReturn('ticket_schema');
		$ticketService->method('findByType')->willReturn([]);

		return new AnalyticsService(
			appConfig: $appConfig,
			logger: $logger,
			ticketService: $ticketService,
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}

	/**
	 * A fixture-backed ObjectService satisfying the ADR-084 contract.
	 *
	 * Extends OpenRegister's ObjectService so the double satisfies the
	 * `ObjectServiceInterface` type-hint; `findAll()` repeats the parent
	 * signature EXACTLY, because PHP checks compatibility at class-load time.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-schema fixture rows.
	 *
	 * @return ObjectServiceInterface
	 */
	private function createFakeObjectService(array $byCollection): ObjectServiceInterface {
		return new class($byCollection) extends ObjectService {
			/**
			 * @param array<string, array<int, array<string, mixed>>> $byCollection Fixtures.
			 */
			public function __construct(
				private array $byCollection,
			) {
			}

			/**
			 * @param array<string, mixed> $config        Query config.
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
				$schema = (string)($config['filters']['schema'] ?? '');
				return $this->byCollection[$schema] ?? [];
			}
		};
	}

	/**
	 * ISO timestamp $days in the past.
	 *
	 * @param int $days Days ago.
	 *
	 * @return string
	 */
	private function daysAgo(int $days): string {
		return (new DateTimeImmutable(sprintf('-%d days', $days)))->format(DateTimeInterface::ATOM);
	}

	/**
	 * A representative commercial fixture set within the last 30 days.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function fixture(): array {
		return [
			'lead_schema' => [
				['id' => 'A', 'status' => 'won',  'value' => 1000, 'client' => 'c1', 'stageEnteredAt' => $this->daysAgo(5)],
				['id' => 'B', 'status' => 'won',  'value' => 3000, 'client' => 'c2', 'stageEnteredAt' => $this->daysAgo(10)],
				['id' => 'C', 'status' => 'lost', 'value' => 500,  'client' => 'c1', 'stageEnteredAt' => $this->daysAgo(7)],
				['id' => 'D', 'status' => 'open', 'value' => 2000, 'client' => 'c1', 'qualificationScore' => 50, 'stage' => 'Qualification', 'stageOrder' => 2],
				['id' => 'E', 'status' => 'open', 'value' => 4000, 'client' => 'c2', 'qualificationScore' => 25, 'stage' => 'Proposal',      'stageOrder' => 3],
				['id' => 'F', 'status' => 'open', 'value' => 1000, 'client' => 'c1', 'qualificationScore' => 75, 'stage' => 'Qualification', 'stageOrder' => 2],
			],
			'posTransaction_schema' => [
				['id' => 't1', 'status' => 'settled',   'total' => 250, 'client' => 'c2', 'settledAt' => $this->daysAgo(3)],
				['id' => 't2', 'status' => 'confirmed', 'total' => 150, 'client' => 'c1', 'confirmedAt' => $this->daysAgo(8)],
				['id' => 't3', 'status' => 'draft',     'total' => 999, 'client' => 'c1', 'settledAt' => $this->daysAgo(2)],
			],
			'posTransactionLine_schema' => [
				['transaction' => 't1', 'product' => 'p1', 'lineTotal' => 250],
				['transaction' => 't2', 'product' => 'p2', 'lineTotal' => 100],
				['transaction' => 't2', 'product' => '',   'lineTotal' => 50],
				['transaction' => 'tX', 'product' => 'p1', 'lineTotal' => 999],
			],
			'product_schema' => [
				['id' => 'p1', 'category' => 'Drinks'],
				['id' => 'p2', 'category' => 'Food'],
			],
			'client_schema' => [
				['id' => 'c1', 'name' => 'Acme'],
				['id' => 'c2', 'name' => 'Globex'],
			],
		];
	}

	/**
	 * pipeline-by-stage sums open-lead value per stage, ordered by stage order.
	 *
	 * @return void
	 */
	public function testPipelineByStageSumsOpenValueOrdered(): void {
		$result = $this->buildService($this->fixture())->getTrends(metric: 'pipeline-by-stage', period: 'quarter');

		$this->assertSame('pipeline-by-stage', $result['metric']);
		$this->assertSame(
			[
				['date' => 'Qualification', 'value' => 3000.0],
				['date' => 'Proposal', 'value' => 4000.0],
			],
			$result['series']
		);
	}

	/**
	 * revenue-by-product-category buckets unresolved lines under "Other".
	 *
	 * @return void
	 */
	public function testRevenueByCategoryBucketsOther(): void {
		$result = $this->buildService($this->fixture())->getTrends(metric: 'revenue-by-product-category', period: 'month');

		$map = [];
		foreach ($result['series'] as $entry) {
			$map[$entry['date']] = $entry['value'];
		}

		$this->assertSame(250.0, $map['Drinks']);
		$this->assertSame(100.0, $map['Food']);
		// The unlinked line on the eligible transaction t2 lands under Other;
		// the line on the non-eligible transaction tX is excluded entirely.
		$this->assertSame(50.0, $map['Other']);
	}

	/**
	 * top-customers groups won-deal + POS revenue by client, names resolved.
	 *
	 * @return void
	 */
	public function testTopCustomersGroupsRevenueByClient(): void {
		$result = $this->buildService($this->fixture())->getTrends(metric: 'top-customers', period: 'month');

		// c2 (Globex): won 3000 + POS 250 = 3250; c1 (Acme): won 1000 + POS 150 = 1150.
		$this->assertSame(
			[
				['date' => 'Globex', 'value' => 3250.0],
				['date' => 'Acme', 'value' => 1150.0],
			],
			$result['series']
		);
	}

	/**
	 * revenue trend buckets settled POS + won-deal value; totals reconcile.
	 *
	 * @return void
	 */
	public function testRevenueTrendTotalsReconcile(): void {
		$result = $this->buildService($this->fixture())->getTrends(metric: 'revenue', period: 'month');

		$this->assertSame('revenue', $result['metric']);
		$total = 0.0;
		foreach ($result['series'] as $entry) {
			$total += (float)$entry['value'];
		}
		// Same 4400 as the overview revenue figure.
		$this->assertSame(4400.0, round($total, 2));
	}

	/**
	 * Top customers keep the limit, skip the client-less total without
	 * spending a place on it, fall back to the id for an unknown client and
	 * to `customer` on a POS row, and leave out what closed outside the window.
	 *
	 * @return void
	 */
	public function testTopCustomersLimitAndFallbacks(): void {
		$leads = [
			['id' => 'L0', 'status' => 'won', 'value' => 99999, 'client' => '', 'stageEnteredAt' => $this->daysAgo(1)],
			['id' => 'Lx', 'status' => 'won', 'value' => 50000, 'client' => 'old', 'stageEnteredAt' => $this->daysAgo(60)],
			['id' => 'Ly', 'status' => 'lost', 'value' => 50000, 'client' => 'lost', 'stageEnteredAt' => $this->daysAgo(1)],
		];
		for ($i = 1; $i <= 9; $i++) {
			$leads[] = ['id' => 'L' . $i, 'status' => 'won', 'value' => 100 * $i, 'client' => 'k' . $i, 'stageEnteredAt' => $this->daysAgo(2)];
		}

		$data = [
			'lead_schema' => $leads,
			'posTransaction_schema' => [
				['id' => 't1', 'status' => 'settled', 'total' => 1000, 'customer' => 'k1', 'settledAt' => $this->daysAgo(3)],
				['id' => 't2', 'status' => 'settled', 'total' => 1000, 'client' => 'k2', 'settledAt' => $this->daysAgo(90)],
			],
			'client_schema' => [
				['id' => 'k1', 'name' => 'One'],
				['id' => 'k9'],
			],
		];

		$result = $this->buildService(byCollection: $data)->getTrends(metric: 'top-customers', period: 'month');

		$this->assertSame(
			[
				['date' => 'One', 'value' => 1100.0],
				['date' => 'k9', 'value' => 900.0],
				['date' => 'k8', 'value' => 800.0],
				['date' => 'k7', 'value' => 700.0],
				['date' => 'k6', 'value' => 600.0],
				['date' => 'k5', 'value' => 500.0],
				['date' => 'k4', 'value' => 400.0],
				['date' => 'k3', 'value' => 300.0],
			],
			$result['series']
		);
	}//end testTopCustomersLimitAndFallbacks()

	/**
	 * Category revenue resolves a category reference to its name, keeps a
	 * free-text category as written, sorts by value and leaves out lines of
	 * transactions settled outside the window or without an id.
	 *
	 * @return void
	 */
	public function testRevenueByCategoryResolvesNamesAndSorts(): void {
		$data = [
			'posTransaction_schema' => [
				['id' => 't1', 'status' => 'settled', 'total' => 1, 'settledAt' => $this->daysAgo(1)],
				['id' => 't2', 'status' => 'settled', 'total' => 1, 'settledAt' => $this->daysAgo(45)],
				['status' => 'settled', 'total' => 1, 'settledAt' => $this->daysAgo(1)],
			],
			'posTransactionLine_schema' => [
				['transaction' => 't1', 'product' => 'p1', 'lineTotal' => 10],
				['transaction' => 't1', 'product' => 'p2', 'lineTotal' => 30.333],
				['transaction' => 't1', 'product' => 'p1', 'lineTotal' => 5],
				['transaction' => 't2', 'product' => 'p1', 'lineTotal' => 500],
				['transaction' => '', 'product' => 'p1', 'lineTotal' => 700],
				['product' => 'p2', 'lineTotal' => 700],
			],
			'product_schema' => [
				['id' => 'p1', 'category' => 'cat-uuid'],
				['id' => 'p2', 'category' => 'Legacy text'],
			],
			'productCategory_schema' => [
				['id' => 'cat-uuid', 'name' => 'Coffee'],
			],
		];

		$result = $this->buildService(byCollection: $data)->getTrends(metric: 'revenue-by-product-category', period: 'month');

		$this->assertSame(
			[
				['date' => 'Legacy text', 'value' => 30.33],
				['date' => 'Coffee', 'value' => 15.0],
			],
			$result['series']
		);
		$this->assertSame('month', $result['period']);
	}//end testRevenueByCategoryResolvesNamesAndSorts()
}
