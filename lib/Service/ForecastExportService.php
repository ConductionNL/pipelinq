<?php

/**
 * Pipelinq ForecastExportService.
 *
 * Builds the paginated snapshot export payload (with per-snapshot calculation
 * audit) and the injection-safe CSV rendering for board reporting.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;
use OCA\Pipelinq\Service\Support\FindAllAsArrays;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Snapshot export builder.
 *
 * The calculation audit for a non-rep snapshot lists each child owner's
 * override-applied commit so a board reviewer can trace the roll-up. Child
 * resolution reuses {@see ForecastService::computeRollUp()} so override
 * application is consistent with the live view.
 *
 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
 *   scenario to admin-settings, which never grew one
 */
class ForecastExportService implements ForecastExportServiceInterface {
	use ResolvesRegister;
	use PayloadToArray;
	use InjectedObjectService;
	use FindAllAsArrays;

	/**
	 * The CSV header row.
	 *
	 * @var array<int, string>
	 */
	private const CSV_HEADER = ['as_of_date', 'owner_id', 'level', 'commit', 'best_case', 'pipeline', 'closed_won', 'quota'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ForecastService $forecastService The forecast computation service.
	 * @param ReportingService $reportingService The CSV rendering service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ForecastService $forecastService,
		private ReportingService $reportingService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Build the paginated snapshot export payload.
	 *
	 * @param array{periodId: string, level: string, ownerId: string|null} $scope The fiscal period id, the hierarchy level
	 *        and the optional owner filter.
	 * @param array{limit: int, offset: int} $window The page size and the page offset.
	 *
	 * @return array{snapshots: array<int, array<string, mixed>>, total: int, limit: int, offset: int}
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010-01, REQ-FRC-010-05
	 */
	#[Override]
	public function exportSnapshots(array $scope, array $window): array {
		$filters = ['period_id' => $scope['periodId'], 'level' => $scope['level']] + self::ownerFilter(ownerId: $scope['ownerId']);

		return $this->snapshotPage(filters: $filters, window: ['limit' => $window['limit'], 'offset' => $window['offset']]);
	}//end exportSnapshots()

	/**
	 * The owner filter, or none when no owner is given.
	 *
	 * @param string|null $ownerId Optional owner filter.
	 *
	 * @return array<string, string>
	 */
	private static function ownerFilter(?string $ownerId): array {
		if ($ownerId !== null && $ownerId !== '') {
			return ['owner_id' => $ownerId];
		}

		return [];
	}//end ownerFilter()

	/**
	 * One page of presented snapshots matching the filters, with the full count.
	 *
	 * @param array<string, string> $filters The period_id, level and optional owner_id filters.
	 * @param array{limit: int, offset: int} $window The page size and offset.
	 *
	 * @return array{snapshots: array<int, array<string, mixed>>, total: int, limit: int, offset: int}
	 */
	private function snapshotPage(array $filters, array $window): array {
		// Push the ascending sort and the page window down into OpenRegister,
		// and count the full matching set separately, instead of fetching every
		// snapshot and sorting/slicing in PHP.
		$total = $this->countObjects(schemaKey: 'forecastSnapshot_schema', filters: $filters);
		$page = $this->findObjects(
			schemaKey: 'forecastSnapshot_schema',
			query: ['filters' => $filters, 'sort' => ['as_of_date' => 'ASC']] + $window
		);

		$snapshots = [];
		foreach ($page as $row) {
			$snapshots[] = $this->presentSnapshot(row: $row, periodId: $filters['period_id']);
		}

		return ['snapshots' => $this->withLatestOverrides(snapshots: $snapshots, periodId: $filters['period_id']), 'total' => $total] + $window;
	}//end snapshotPage()

	/**
	 * Apply each owner's commit and best-case override to that owner's newest snapshot on the page.
	 *
	 * Older snapshots stay as they were taken, so the weekly trend is unchanged; the newest one
	 * carries the manager's figure next to the seller's original (REQ-FRC-006-02).
	 *
	 * @param array<int, array<string, mixed>> $snapshots The presented snapshots, oldest first.
	 * @param string $periodId The period id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withLatestOverrides(array $snapshots, string $periodId): array {
		$newest = [];
		foreach ($snapshots as $index => $snapshot) {
			$newest[$snapshot['owner_id'].'|'.$snapshot['level']] = $index;
		}

		foreach ($newest as $index) {
			$snapshot = $snapshots[$index];
			$scope = ['owner_id' => $snapshot['owner_id'], 'period_id' => $periodId, 'level' => $snapshot['level']];
			$snapshots[$index] = $this->forecastService->applyOverrides(figures: $snapshot, scope: $scope);
		}

		return $snapshots;
	}//end withLatestOverrides()

	/**
	 * Render snapshots as injection-safe CSV.
	 *
	 * @param array<int, array<string, mixed>> $snapshots The presented snapshots.
	 *
	 * @return string The CSV body.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010-02
	 */
	#[Override]
	public function toCsv(array $snapshots): string {
		$rows = [];
		foreach ($snapshots as $snapshot) {
			$rows[] = [
				(string)($snapshot['as_of_date'] ?? ''),
				(string)($snapshot['owner_id'] ?? ''),
				(string)($snapshot['level'] ?? ''),
				(string)($snapshot['commit'] ?? 0),
				(string)($snapshot['best_case'] ?? 0),
				(string)($snapshot['pipeline'] ?? 0),
				(string)($snapshot['closed_won'] ?? 0),
				(string)($snapshot['quota'] ?? ''),
			];
		}

		return $this->reportingService->generateCsv(headers: self::CSV_HEADER, rows: $rows);
	}//end toCsv()

	/**
	 * Present a raw snapshot with normalized fields and a calculation audit.
	 *
	 * @param array<string, mixed> $row The raw snapshot.
	 * @param string $periodId The period id.
	 *
	 * @return array<string, mixed> The presented snapshot.
	 */
	private function presentSnapshot(array $row, string $periodId): array {
		return array_merge(
			$this->snapshotIdentity(row: $row),
			$this->snapshotAmounts(row: $row),
			[
				'currency' => (string)($row['currency'] ?? 'EUR'),
				'partial' => (bool)($row['partial'] ?? false),
				'exchange_rates' => $this->exchangeRates(row: $row),
				'calculation_audit' => $this->buildAudit(periodId: $periodId, level: (string)($row['level'] ?? '')),
			]
		);
	}//end presentSnapshot()

	/**
	 * Which snapshot this is: its id, owner, date and level.
	 *
	 * @param array<string, mixed> $row The raw snapshot.
	 *
	 * @return array<string, mixed> The identifying fields.
	 */
	private function snapshotIdentity(array $row): array {
		$self = $row['@self'] ?? [];
		$id = null;
		if (is_array($self) === true) {
			$id = ($self['uuid'] ?? $self['id'] ?? null);
		}

		return [
			'id' => $id,
			'owner_id' => (string)($row['owner_id'] ?? ''),
			'as_of_date' => (string)($row['as_of_date'] ?? ''),
			'level' => (string)($row['level'] ?? ''),
		];
	}//end snapshotIdentity()

	/**
	 * The amounts of a snapshot, with the original values and the (still empty) override markers.
	 *
	 * @param array<string, mixed> $row The raw snapshot.
	 *
	 * @return array<string, mixed> The amounts.
	 */
	private function snapshotAmounts(array $row): array {
		$quota = null;
		if (isset($row['quota_amount']) === true) {
			$quota = (float)$row['quota_amount'];
		}

		return array_merge(
			$this->snapshotForecastAmounts(row: $row),
			[
				'pipeline' => (float)($row['pipeline_amount'] ?? 0),
				'closed_won' => (float)($row['closed_won_amount'] ?? 0),
				'quota' => $quota,
			]
		);
	}//end snapshotAmounts()

	/**
	 * The commit and best-case amounts, each with its original value and an empty override marker.
	 *
	 * @param array<string, mixed> $row The raw snapshot.
	 *
	 * @return array<string, mixed> The forecast amounts.
	 */
	private function snapshotForecastAmounts(array $row): array {
		return [
			'commit' => (float)($row['commit_amount'] ?? 0),
			'original_commit' => (float)($row['commit_amount'] ?? 0),
			'commit_override_id' => null,
			'commit_override_reason' => null,
			'best_case' => (float)($row['best_case_amount'] ?? 0),
			'original_best_case' => (float)($row['best_case_amount'] ?? 0),
			'best_case_override_id' => null,
			'best_case_override_reason' => null,
		];
	}//end snapshotForecastAmounts()

	/**
	 * The rates a snapshot converted at, as stored by the generation run.
	 *
	 * @param array<string, mixed> $row The raw snapshot.
	 *
	 * @return array<string, array<string, mixed>> Currency => rate metadata; empty when every deal was in the reporting currency.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 */
	private function exchangeRates(array $row): array {
		$rates = $row['exchange_rates'] ?? [];
		if (is_array($rates) === false) {
			return [];
		}

		return array_filter($rates, static fn (mixed $rate): bool => is_array($rate));
	}//end exchangeRates()

	/**
	 * Build the calculation audit (per-child override-applied commit).
	 *
	 * Only meaningful above rep level; a rep snapshot returns an empty audit
	 * (its contribution is the deal-level commit, traced via deal_snapshot_ids).
	 *
	 * @param string $periodId The period id.
	 * @param string $level The snapshot level.
	 *
	 * @return array<int, array<string, mixed>> The audit rows.
	 */
	private function buildAudit(string $periodId, string $level): array {
		$childLevel = $this->childLevel(level: $level);
		if ($childLevel === null) {
			return [];
		}

		$audit = [];
		$children = $this->childOwners(periodId: $periodId, childLevel: $childLevel);
		foreach ($children as $childId) {
			$rollUp = $this->forecastService->computeRollUp(ownerId: $childId, periodId: $periodId, level: $childLevel);
			$overrideAmount = null;
			if ($rollUp['commit_override_id'] !== null) {
				$overrideAmount = (float)($rollUp['commit'] ?? 0);
			}

			$audit[] = [
				'source_id' => $childId,
				'commit' => (float)($rollUp['commit'] ?? 0),
				'override_amount' => $overrideAmount,
				'override_reason' => $rollUp['commit_override_reason'],
			];
		}

		return $audit;
	}//end buildAudit()

	/**
	 * Resolve the immediate child level of a given level.
	 *
	 * @param string $level The parent level.
	 *
	 * @return string|null The child level, or null when none (rep).
	 */
	private function childLevel(string $level): ?string {
		return match ($level) {
			'company' => 'division',
			'division' => 'team',
			'team' => 'rep',
			default => null,
		};
	}//end childLevel()

	/**
	 * Resolve the child owner ids contributing to a snapshot.
	 *
	 * The child owners are read from sibling snapshots at the child level for
	 * the same period (the snapshot job already materialized them).
	 *
	 * @param string $periodId The period id.
	 * @param string $childLevel The child level.
	 *
	 * @return array<int, string> The child owner ids.
	 */
	private function childOwners(string $periodId, string $childLevel): array {
		$childRows = $this->findObjects(
			schemaKey: 'forecastSnapshot_schema',
			query: ['filters' => ['period_id' => $periodId, 'level' => $childLevel]]
		);

		$owners = [];
		foreach ($childRows as $childRow) {
			$owner = (string)($childRow['owner_id'] ?? '');
			if ($owner !== '') {
				$owners[$owner] = true;
			}
		}

		return array_keys($owners);
	}//end childOwners()

	/**
	 * Query objects of a configured schema with equality filters.
	 *
	 * @param string $schemaKey The app-config schema key.
	 * @param array<string, mixed> $query Additional equality `filters`, and an optional `sort` map
	 *                                    (field => ASC|DESC), `limit` and `offset`, all pushed to OR.
	 *
	 * @return array<int, array<string, mixed>> The matching objects as arrays.
	 */
	private function findObjects(string $schemaKey, array $query): array {
		$allFilters = $this->scopedFilters(schemaKey: $schemaKey, filters: $query['filters']);
		if ($allFilters === null) {
			return [];
		}

		$config = ['filters' => $allFilters];
		if (($query['sort'] ?? []) !== []) {
			$config['sort'] = $query['sort'];
		}

		$window = ['limit' => ($query['limit'] ?? null), 'offset' => ($query['offset'] ?? null)];
		$config += array_filter($window, static fn (?int $value): bool => $value !== null);

		return $this->findAllAsArrays(config: $config, failure: 'Pipelinq: forecast export query failed');
	}//end findObjects()

	/**
	 * Count objects of a configured schema with equality filters via OpenRegister.
	 *
	 * @param string $schemaKey The app-config schema key.
	 * @param array<string, mixed> $filters Additional equality filters.
	 *
	 * @return int The matching row count, or 0 when OR is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-query-pushdown-batch-1/tasks.md#task-8
	 */
	private function countObjects(string $schemaKey, array $filters): int {
		$allFilters = $this->scopedFilters(schemaKey: $schemaKey, filters: $filters);
		if ($allFilters === null) {
			return 0;
		}

		try {
			return $this->getObjectService()->count(config: ['filters' => $allFilters]);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: forecast export count failed', ['exception' => $e->getMessage()]);
			return 0;
		}
	}//end countObjects()

	/**
	 * The configured register and schema followed by the equality filters, or
	 * null when the register or the schema is not configured.
	 *
	 * @param string $schemaKey The app-config schema key.
	 * @param array<string, mixed> $filters Additional equality filters.
	 *
	 * @return array<string, mixed>|null
	 */
	private function scopedFilters(string $schemaKey, array $filters): ?array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return array_merge(['register' => $register, 'schema' => $schema], $filters);
	}//end scopedFilters()
}//end class
