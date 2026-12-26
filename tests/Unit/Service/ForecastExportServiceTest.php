<?php

/**
 * Unit tests for ForecastExportService::exportSnapshots query pushdown.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\ForecastExportService;
use OCA\Pipelinq\Service\ForecastService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\ReportingService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ForecastExportService::exportSnapshots.
 *
 * @spec openspec/changes/pipelinq-query-pushdown-batch-1/tasks.md#task-8
 */
class ForecastExportServiceTest extends TestCase {

	/**
	 * The app config mock.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Set up the test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);

		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default): string {
				return match ($key) {
					'register' => 'pipelinq',
					'forecastSnapshot_schema' => 'forecastSnapshot',
					default => $default,
				};
			}
		);
	}//end setUp()

	/**
	 * Build a fake OR ObjectService whose findAll honours sort/limit/offset and
	 * whose count returns the full matching total (ignoring paging).
	 *
	 * Extends OpenRegister's ObjectService so the double satisfies the
	 * `ObjectServiceInterface` type-hint the service now declares; the overrides
	 * repeat the parent signatures EXACTLY, because PHP checks compatibility at
	 * class-load time.
	 *
	 * @param array<int, array<string, mixed>> $rows Snapshot rows.
	 *
	 * @return ObjectServiceInterface The fake ObjectService.
	 */
	private function fakeObjectService(array $rows): ObjectServiceInterface {
		return new class($rows) extends ObjectService {
			/**
			 * @param array<int, array<string, mixed>> $rows Rows.
			 */
			public function __construct(
				private array $rows,
			) {
			}//end __construct()

			/**
			 * @param array<string, mixed> $config        Config with filters/sort/limit/offset.
			 * @param bool                 $_rbac         Whether to enforce RBAC checks.
			 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>> Page of matching rows.
			 */
			public function findAll(
				array $config = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				$out = $this->match(($config['filters'] ?? []));

				$sort = ($config['sort'] ?? []);
				foreach ($sort as $field => $direction) {
					usort($out,
						static function (array $a, array $b) use ($field, $direction): int {
							$cmp = strcmp((string)($a[$field] ?? ''), (string)($b[$field] ?? ''));
							return (strtoupper((string)$direction) === 'DESC') ? -$cmp : $cmp;
						}
					);
				}

				$offset = (int)($config['offset'] ?? 0);
				$limit = $config['limit'] ?? null;
				if ($offset > 0 || $limit !== null) {
					$out = array_slice($out, $offset, $limit);
				}

				return $out;
			}//end findAll()

			/**
			 * @param array<string, mixed> $config Config with `filters`.
			 *
			 * @return int Full matching count.
			 */
			public function count(array $config = []): int {
				return count($this->match(($config['filters'] ?? [])));
			}//end count()

			/**
			 * @param array<string, mixed> $filters Filter map.
			 *
			 * @return array<int, array<string, mixed>> Matching rows.
			 */
			private function match(array $filters): array {
				unset($filters['register'], $filters['schema']);
				$out = [];
				foreach ($this->rows as $row) {
					foreach ($filters as $k => $v) {
						if (($row[$k] ?? null) !== $v) {
							continue 2;
						}
					}

					$out[] = $row;
				}

				return $out;
			}//end match()
		};
	}//end fakeObjectService()

	/**
	 * exportSnapshots returns the full total (server-side count) and a sorted
	 * (as_of_date ASC) page window pushed down to OpenRegister.
	 *
	 * @return void
	 */
	public function testExportSnapshotsSortsAscAndPagesWithServerTotal(): void {
		$rows = [
			['owner_id' => 'r3', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-03-01'],
			['owner_id' => 'r1', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-01-01'],
			['owner_id' => 'r2', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-02-01'],
			['owner_id' => 'r4', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-04-01'],
			// Different level — excluded by the filter, must not inflate total.
			['owner_id' => 't1', 'level' => 'team', 'period_id' => 'p1', 'as_of_date' => '2026-01-15'],
		];

		$service = new ForecastExportService(
			appConfig: $this->appConfig,
			forecastService: $this->passThroughForecast(),
			reportingService: $this->createMock(ReportingService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->fakeObjectService($rows),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$result = $service->exportSnapshots(periodId: 'p1', level: 'rep', ownerId: null, limit: 2, offset: 1);

		// Total counts all 4 rep snapshots, not just the page.
		$this->assertSame(4, $result['total']);
		$this->assertSame(2, $result['limit']);
		$this->assertSame(1, $result['offset']);

		// Sorted as_of_date ASC = r1, r2, r3, r4; page (offset 1, limit 2) = r2, r3.
		$this->assertCount(2, $result['snapshots']);
		$this->assertSame('r2', $result['snapshots'][0]['owner_id']);
		$this->assertSame('r3', $result['snapshots'][1]['owner_id']);
		$this->assertSame('2026-02-01', $result['snapshots'][0]['as_of_date']);
	}//end testExportSnapshotsSortsAscAndPagesWithServerTotal()

	/**
	 * Asking for one owner returns that owner's snapshots only, and the total counts only them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010-04
	 */
	public function testAnOwnerFilterReturnsThatOwnersSnapshotsOnly(): void {
		$rows = [
			['owner_id' => 'john.doe', 'level' => 'rep', 'period_id' => 'Q2-2026', 'as_of_date' => '2026-04-06'],
			['owner_id' => 'jane.smith', 'level' => 'rep', 'period_id' => 'Q2-2026', 'as_of_date' => '2026-04-06'],
			['owner_id' => 'john.doe', 'level' => 'rep', 'period_id' => 'Q2-2026', 'as_of_date' => '2026-04-13'],
			['owner_id' => 'jane.smith', 'level' => 'rep', 'period_id' => 'Q2-2026', 'as_of_date' => '2026-04-13'],
		];

		$service = new ForecastExportService(
			appConfig: $this->appConfig,
			forecastService: $this->passThroughForecast(),
			reportingService: $this->createMock(originalClassName: ReportingService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $this->fakeObjectService(rows: $rows),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$result = $service->exportSnapshots(periodId: 'Q2-2026', level: 'rep', ownerId: 'john.doe', limit: 50, offset: 0);

		$this->assertSame(expected: 2, actual: $result['total']);
		$this->assertSame(expected: ['john.doe', 'john.doe'], actual: array_column(array: $result['snapshots'], column_key: 'owner_id'));
		$this->assertSame(expected: ['2026-04-06', '2026-04-13'], actual: array_column(array: $result['snapshots'], column_key: 'as_of_date'));

		$all = $service->exportSnapshots(periodId: 'Q2-2026', level: 'rep', ownerId: null, limit: 50, offset: 0);
		$this->assertSame(expected: 4, actual: $all['total']);

	}//end testAnOwnerFilterReturnsThatOwnersSnapshotsOnly()

	/**
	 * A snapshot's stored rates reach the forecast view; one without rates gives an empty map.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 */
	public function testExchangeRatesPassThrough(): void {
		$usd = ['rate' => 0.9132, 'source' => 'shillinq', 'origin' => 'ecb', 'rateDate' => '2026-10-06', 'stale' => false];
		$rows = [
			['owner_id' => 'r1', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-10-05', 'exchange_rates' => ['USD' => $usd]],
			['owner_id' => 'r2', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-10-06'],
		];

		$service = new ForecastExportService(
			appConfig: $this->appConfig,
			forecastService: $this->passThroughForecast(),
			reportingService: $this->createMock(ReportingService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->fakeObjectService($rows),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$snapshots = $service->exportSnapshots(periodId: 'p1', level: 'rep', ownerId: null, limit: 10, offset: 0)['snapshots'];
		$this->assertSame(['USD' => $usd], $snapshots[0]['exchange_rates']);
		$this->assertSame([], $snapshots[1]['exchange_rates']);
	}//end testExchangeRatesPassThrough()

	/**
	 * Only the newest snapshot of each owner carries the manager's override; older weeks stay as taken.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-02
	 */
	public function testTheNewestSnapshotPerOwnerCarriesTheOverride(): void {
		$rows = [
			['owner_id' => 'r1', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-10-05', 'commit_amount' => 50000],
			['owner_id' => 'r1', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-10-12', 'commit_amount' => 75000],
			['owner_id' => 'r2', 'level' => 'rep', 'period_id' => 'p1', 'as_of_date' => '2026-10-12', 'commit_amount' => 10000],
		];

		$forecast = $this->createMock(ForecastService::class);
		$forecast->expects($this->exactly(2))->method('applyOverrides')->willReturnCallback(
			static function (array $figures, array $scope): array {
				if ($scope === ['owner_id' => 'r1', 'period_id' => 'p1', 'level' => 'rep']) {
					$figures['commit'] = 60000.0;
					$figures['commit_override_id'] = 'o1';
					$figures['commit_override_reason'] = 'Execution risk';
				}

				return $figures;
			}
		);

		$service = new ForecastExportService(
			appConfig: $this->appConfig,
			forecastService: $forecast,
			reportingService: $this->createMock(ReportingService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->fakeObjectService($rows),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$snapshots = $service->exportSnapshots(periodId: 'p1', level: 'rep', ownerId: null, limit: 10, offset: 0)['snapshots'];
		$this->assertSame(50000.0, $snapshots[0]['commit']);
		$this->assertNull($snapshots[0]['commit_override_reason']);
		$this->assertSame(60000.0, $snapshots[1]['commit']);
		$this->assertSame(75000.0, $snapshots[1]['original_commit']);
		$this->assertSame('Execution risk', $snapshots[1]['commit_override_reason']);
		$this->assertSame(10000.0, $snapshots[2]['commit']);
		$this->assertSame(10000.0, $snapshots[2]['original_commit']);
		$this->assertNull($snapshots[2]['commit_override_id']);
	}//end testTheNewestSnapshotPerOwnerCarriesTheOverride()

	/**
	 * A forecast service whose override step changes nothing.
	 *
	 * @return ForecastService
	 */
	private function passThroughForecast(): ForecastService {
		$forecast = $this->createMock(ForecastService::class);
		$forecast->method('applyOverrides')->willReturnArgument(0);
		return $forecast;
	}//end passThroughForecast()
}//end class
