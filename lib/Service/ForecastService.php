<?php

/**
 * Pipelinq ForecastService.
 *
 * Computes effective forecast roll-ups (applying manager overrides), accuracy
 * scores and trailing-four-quarter averages from immutable snapshots.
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-005, REQ-FRC-006, REQ-FRC-007
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ForecastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Forecast\CategoryOverride;
use OCA\Pipelinq\Service\Support\FindAllAsArrays;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Forecast computation engine.
 *
 * Reads immutable forecast_snapshot and forecast_override objects and exposes
 * the override-applied roll-up plus accuracy scoring. All math is
 * server-authoritative; callers never supply amounts.
 *
 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
 *   scenario to admin-settings, which never grew one
 */
class ForecastService implements ForecastServiceInterface {
	use PayloadToArray;
	use InjectedObjectService;
	use FindAllAsArrays;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param QuotaService $quotaService The quota service.
	 * @param ForecastRollupService $rollup The pure roll-up math service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private QuotaService $quotaService,
		private ForecastRollupService $rollup,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Compute the effective forecast for an owner/period/level after overrides.
	 *
	 * @param string $ownerId The owner identifier.
	 * @param string $periodId The fiscal period identifier.
	 * @param string $level The hierarchy level.
	 *
	 * @return array<string, mixed> The override-applied roll-up.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-03
	 */
	public function computeRollUp(string $ownerId, string $periodId, string $level): array {
		return $this->rollUpFor(scope: ['owner_id' => $ownerId, 'period_id' => $periodId, 'level' => $level]);
	}//end computeRollUp()

	/**
	 * Apply the scope's latest commit and best-case overrides to presented figures.
	 *
	 * The figures keep `original_commit` / `original_best_case`; the override id and
	 * reason are filled in only when an override exists.
	 *
	 * @param array<string, mixed> $figures The figures, with commit and best_case.
	 * @param array{owner_id: string, period_id: string, level: string} $scope The owner, fiscal period and hierarchy level.
	 *
	 * @return array<string, mixed> The figures with the overrides applied.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-02
	 */
	public function applyOverrides(array $figures, array $scope): array {
		return $this->withOverrides(rollUp: $figures, scope: $scope);
	}//end applyOverrides()

	/**
	 * The override-applied roll-up of one owner, period and level.
	 *
	 * @param array{owner_id: string, period_id: string, level: string} $scope The owner, fiscal period and hierarchy level.
	 *
	 * @return array<string, mixed>
	 */
	private function rollUpFor(array $scope): array {
		$snapshot = $this->latestSnapshot(scope: $scope);

		$result = $scope + $this->snapshotFigures(snapshot: $snapshot) + [
			'quota' => $this->quotaService->getQuotaAmount(ownerId: $scope['owner_id'], periodId: $scope['period_id'], level: $scope['level']),
			'deal_snapshot_ids' => ($snapshot['deal_snapshot_ids'] ?? []),
			'partial' => (bool)($snapshot['partial'] ?? false),
		];

		return $this->withOverrides(rollUp: $result, scope: $scope);
	}//end rollUpFor()

	/**
	 * The roll-up with the latest commit and best-case overrides applied.
	 *
	 * @param array<string, mixed> $rollUp The roll-up before overrides.
	 * @param array{owner_id: string, period_id: string, level: string} $scope The owner, fiscal period and hierarchy level.
	 *
	 * @return array<string, mixed> The override-applied roll-up.
	 */
	private function withOverrides(array $rollUp, array $scope): array {
		$result = $rollUp;
		foreach (['commit', 'best_case'] as $category) {
			$result = $this->withOverride(
				rollUp: $result,
				override: new CategoryOverride(
					category: $category,
					row: $this->latestOverride(scope: $scope, category: $category)
				)
			);
		}

		return $result;
	}//end withOverrides()

	/**
	 * The snapshot's four amounts, with the commit and best-case originals and empty override slots.
	 *
	 * @param array<string, mixed> $snapshot The latest snapshot, or the empty totals.
	 *
	 * @return array<string, mixed>
	 */
	private function snapshotFigures(array $snapshot): array {
		$commit = (float)($snapshot['commit_amount'] ?? 0);
		$bestCase = (float)($snapshot['best_case_amount'] ?? 0);
		$pipeline = (float)($snapshot['pipeline_amount'] ?? 0);
		$closedWon = (float)($snapshot['closed_won_amount'] ?? 0);
		$originalCommit = $commit;
		$originalBest = $bestCase;

		return [
			'commit' => $commit,
			'original_commit' => $originalCommit,
			'commit_override_id' => null,
			'commit_override_reason' => null,
			'best_case' => $bestCase,
			'original_best_case' => $originalBest,
			'best_case_override_id' => null,
			'best_case_override_reason' => null,
			'pipeline' => $pipeline,
			'closed_won' => $closedWon,
		];
	}//end snapshotFigures()

	/**
	 * Apply one category's latest override to the roll-up; without one the roll-up is returned as is.
	 *
	 * The amount falls back to the snapshot's own figure, the reason to an empty string.
	 *
	 * @param array<string, mixed> $rollUp   The roll-up so far.
	 * @param CategoryOverride     $override The category and its latest override.
	 *
	 * @return array<string, mixed> The roll-up with the override applied.
	 */
	private function withOverride(array $rollUp, CategoryOverride $override): array {
		if ($override->row === null) {
			return $rollUp;
		}

		$key = $override->category;
		$rollUp[$key] = (float)($override->row['override_amount'] ?? $rollUp[$key]);
		$rollUp[$key.'_override_id'] = $this->objectId(object: $override->row);
		$rollUp[$key.'_override_reason'] = (string)($override->row['reason'] ?? '');
		return $rollUp;
	}//end withOverride()

	/**
	 * Compute the forecast accuracy score for a closed period.
	 *
	 * Accuracy = 1 - abs(commit - actual) / actual. Returns null when the period
	 * is not closed or there is no actual closed_won to compare against.
	 *
	 * @param float|null $weekOneCommit The week-1 commit snapshot (null when missing).
	 * @param float|null $actualClosedWon The actual closed_won total (null/0 when missing).
	 * @param bool $periodClosed Whether the period has closed.
	 *
	 * @return float|null The accuracy score (0.0+), or null.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-007-01, REQ-FRC-007-02
	 */
	public function computeAccuracyScore(?float $weekOneCommit, ?float $actualClosedWon, bool $periodClosed): ?float {
		if ($periodClosed === false || $this->isScorable(weekOneCommit: $weekOneCommit, actualClosedWon: $actualClosedWon) === false) {
			return null;
		}

		$score = 1.0 - (abs($weekOneCommit - $actualClosedWon) / $actualClosedWon);
		return round($score, 4);
	}//end computeAccuracyScore()

	/**
	 * Whether both inputs exist and the actual total is non-zero.
	 *
	 * @param float|null $weekOneCommit   The week-1 commit snapshot.
	 * @param float|null $actualClosedWon The actual closed_won total.
	 *
	 * @return bool True when an accuracy score can be computed.
	 */
	private function isScorable(?float $weekOneCommit, ?float $actualClosedWon): bool {
		return ($weekOneCommit !== null && $actualClosedWon !== null && $actualClosedWon !== 0.0);
	}//end isScorable()

	/**
	 * Average a set of accuracy scores (e.g. team = average of rep accuracies).
	 *
	 * @param array<int, float> $scores The accuracy scores.
	 *
	 * @return float|null The average, or null when no scores.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-007-04
	 */
	public function averageAccuracy(array $scores): ?float {
		$values = array_values(array_filter($scores, static fn ($value): bool => is_numeric($value)));
		if ($values === []) {
			return null;
		}

		return round(array_sum($values) / count($values), 4);
	}//end averageAccuracy()

	/**
	 * Compute the trailing-four-quarters accuracy average.
	 *
	 * Uses the most recent four scores (newest first). Returns 0.0 when fewer
	 * than four quarters of data exist.
	 *
	 * @param array<int, float> $orderedScores Accuracy scores, newest first.
	 *
	 * @return float The trailing-4Q average (0.0 when insufficient data).
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-007-05
	 */
	public function computeTrailingQuartersAccuracy(array $orderedScores): float {
		$values = array_values(array_filter($orderedScores, static fn ($value): bool => is_numeric($value)));
		if (count($values) < 4) {
			return 0.0;
		}

		$window = array_slice($values, 0, 4);
		return round(array_sum($window) / 4, 4);
	}//end computeTrailingQuartersAccuracy()

	/**
	 * Resolve the colour band for an accuracy score.
	 *
	 * @param float $score The accuracy score.
	 *
	 * @return string One of green, amber, red.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-007-04
	 */
	public function accuracyBand(float $score): string {
		$green = $this->appConfig->getValueString(AppIdentity::APP_ID, self::ACCURACY_GREEN_KEY, (string)self::ACCURACY_GREEN_DEFAULT);
		$amber = $this->appConfig->getValueString(AppIdentity::APP_ID, self::ACCURACY_AMBER_KEY, (string)self::ACCURACY_AMBER_DEFAULT);

		$greenThreshold = self::ACCURACY_GREEN_DEFAULT;
		if ($green !== '') {
			$greenThreshold = (float)$green;
		}

		$amberThreshold = self::ACCURACY_AMBER_DEFAULT;
		if ($amber !== '') {
			$amberThreshold = (float)$amber;
		}

		if ($score > $greenThreshold) {
			return 'green';
		}

		if ($score >= $amberThreshold) {
			return 'amber';
		}

		return 'red';
	}//end accuracyBand()

	/**
	 * Fetch the most recent snapshot for an owner/period/level.
	 *
	 * @param array{owner_id: string, period_id: string, level: string} $scope The owner, fiscal period and hierarchy level.
	 *
	 * @return array<string, mixed> The latest snapshot, or an empty totals array.
	 */
	private function latestSnapshot(array $scope): array {
		// Push the "most recent" selection down into OpenRegister: sort by
		// as_of_date descending and take the first row, instead of fetching
		// every matching snapshot and sorting in PHP.
		$rows = $this->findObjects(
			schemaKey: 'forecastSnapshot_schema',
			query: ['filters' => $scope, 'sort' => ['as_of_date' => 'DESC'], 'limit' => 1]
		);

		if ($rows === []) {
			return $this->rollup->emptyTotals();
		}

		return $rows[0];
	}//end latestSnapshot()

	/**
	 * Fetch the most recent override for an owner/period/level/category.
	 *
	 * @param array{owner_id: string, period_id: string, level: string} $scope The override_owner_id being overridden, fiscal period and level.
	 * @param string $category The overridden category.
	 *
	 * @return array<string, mixed>|null The latest override, or null.
	 */
	private function latestOverride(array $scope, string $category): ?array {
		// Push the "most recent" selection down into OpenRegister: sort by
		// created_at descending and take the first row.
		$filters = [
			'override_owner_id' => $scope['owner_id'],
			'period_id' => $scope['period_id'],
			'level' => $scope['level'],
			'category' => $category,
		];
		$rows = $this->findObjects(
			schemaKey: 'forecastOverride_schema',
			query: ['filters' => $filters, 'sort' => ['created_at' => 'DESC'], 'limit' => 1]
		);

		if ($rows === []) {
			return null;
		}

		return $rows[0];
	}//end latestOverride()

	/**
	 * Query objects of a configured schema with equality filters, a sort and a limit pushed to OR.
	 *
	 * @param string $schemaKey The app-config schema key.
	 * @param array{filters: array<string, mixed>, sort: array<string, string>, limit: int} $query The equality filters, sort map and row limit.
	 *
	 * @return array<int, array<string, mixed>> The matching objects as arrays.
	 */
	private function findObjects(string $schemaKey, array $query): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			return [];
		}

		$config = ['filters' => array_merge(['register' => $register, 'schema' => $schema], $query['filters'])] + $query;

		return $this->readObjects(config: $config);
	}//end findObjects()

	/**
	 * Run the query and return the rows as arrays; none (logged) when it fails.
	 *
	 * @param array<string, mixed> $config The findAll config.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 */
	private function readObjects(array $config): array {
		return $this->findAllAsArrays(config: $config, failure: 'Pipelinq: forecast query failed');
	}//end readObjects()

	/**
	 * Resolve an object's identifier.
	 *
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return string|null The id/uuid, or null.
	 */
	private function objectId(array $object): ?string {
		$self = $object['@self'] ?? [];
		if (is_array($self) === true) {
			$candidate = $self['uuid'] ?? $self['id'] ?? null;
			if (is_string($candidate) === true && $candidate !== '') {
				return $candidate;
			}
		}

		$candidate = $object['uuid'] ?? $object['id'] ?? null;
		if (is_string($candidate) === true) {
			return $candidate;
		}

		return null;
	}//end objectId()
}//end class
