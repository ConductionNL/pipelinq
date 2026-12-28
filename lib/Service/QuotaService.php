<?php

/**
 * Pipelinq QuotaService.
 *
 * Quota lookup, attainment calculation and advisory hierarchy validation for
 * the forecast feature.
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\QuotaServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\FindAllAsArrays;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Sales quota lookup and attainment math.
 *
 * Quotas are sales_quota objects in the pipelinq register. The hierarchy check
 * (sum of rep quotas vs team quota) is advisory only — it never blocks a save.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
class QuotaService implements QuotaServiceInterface {
	use PayloadToArray;
	use InjectedObjectService;
	use FindAllAsArrays;

	/**
	 * Best-case weighting used in the projected-attainment formula.
	 *
	 * @var float
	 */
	public const BEST_CASE_WEIGHT = 0.5;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Fetch the quota row for an owner/period/level.
	 *
	 * @param string $ownerId The owner identifier.
	 * @param string $periodId The fiscal period identifier.
	 * @param string $level The hierarchy level.
	 *
	 * @return array<string, mixed>|null The quota data, or null when unset.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-008-01
	 */
	public function getQuota(string $ownerId, string $periodId, string $level): ?array {
		return self::firstRow(
			rows: $this->findObjects(schemaKey: 'salesQuota_schema', filters: ['owner_id' => $ownerId, 'period_id' => $periodId, 'level' => $level])
		);
	}//end getQuota()

	/**
	 * The first row, or null when there is none.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function firstRow(array $rows): ?array {
		if ($rows === []) {
			return null;
		}

		return $rows[0];
	}//end firstRow()

	/**
	 * Resolve the quota amount for an owner/period/level.
	 *
	 * @param string $ownerId The owner identifier.
	 * @param string $periodId The fiscal period identifier.
	 * @param string $level The hierarchy level.
	 *
	 * @return float|null The quota amount, or null when unset.
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function getQuotaAmount(string $ownerId, string $periodId, string $level): ?float {
		return self::amountOf(quota: $this->getQuota(ownerId: $ownerId, periodId: $periodId, level: $level));
	}//end getQuotaAmount()

	/**
	 * The amount of a quota row, or null when it is unset.
	 *
	 * @param array<string, mixed>|null $quota The quota row, or null.
	 *
	 * @return float|null
	 */
	private static function amountOf(?array $quota): ?float {
		if ($quota === null || isset($quota['quota_amount']) === false) {
			return null;
		}

		return (float)$quota['quota_amount'];
	}//end amountOf()

	/**
	 * Compute projected attainment: closed_won + commit + 0.5 * best_case.
	 *
	 * @param float $closedWon The closed-won amount.
	 * @param float $commit The (override-applied) commit amount.
	 * @param float $bestCase The best-case amount.
	 *
	 * @return float The projected attainment.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-008-03
	 */
	public function projectedAttainment(float $closedWon, float $commit, float $bestCase): float {
		return round($closedWon + $commit + (self::BEST_CASE_WEIGHT * $bestCase), 2);
	}//end projectedAttainment()

	/**
	 * Whether a forecast is at risk for its quota.
	 *
	 * At risk when projected attainment is below the configured percent of quota
	 * AND fewer than the configured number of days remain. No warning when the
	 * quota is unset or zero.
	 *
	 * @param float $projected The projected attainment.
	 * @param float $quota The quota amount.
	 * @param int $daysRemaining Days remaining in the period.
	 *
	 * @return bool True when the forecast is at risk.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-008-04, REQ-FRC-008-05, REQ-FRC-008-06
	 */
	public function isAtRisk(float $projected, float $quota, int $daysRemaining): bool {
		if ($quota <= 0) {
			return false;
		}

		return $this->belowThresholds(attainmentPercent: (((float)$projected / (float)$quota) * 100.0), daysRemaining: $daysRemaining);
	}//end isAtRisk()

	/**
	 * Whether attainment is below the configured percent and fewer than the configured days remain.
	 *
	 * @param float $attainmentPercent Projected attainment as a percent of quota.
	 * @param int   $daysRemaining     Days remaining in the period.
	 *
	 * @return bool
	 */
	private function belowThresholds(float $attainmentPercent, int $daysRemaining): bool {
		$thresholdPercent = $this->getAtRiskPercent();
		$thresholdDays = $this->getAtRiskDays();

		return $attainmentPercent < $thresholdPercent && $daysRemaining < $thresholdDays;
	}//end belowThresholds()

	/**
	 * Build an advisory quota-hierarchy report for a period.
	 *
	 * For each team, compares the team quota to the sum of its member reps'
	 * quotas. Membership is resolved by the caller-supplied map of team =>
	 * [repIds].
	 *
	 * @param string $periodId The fiscal period identifier.
	 * @param array<string, array<int,string>> $teamMembers Map of team id => rep ids.
	 *
	 * @return array<int, array<string, mixed>> The advisory variance report rows.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-008
	 */
	public function validateQuotaHierarchy(string $periodId, array $teamMembers): array {
		$report = [];
		foreach ($teamMembers as $teamId => $repIds) {
			$teamQuota = $this->getQuotaAmount(ownerId: (string)$teamId, periodId: $periodId, level: 'team') ?? 0.0;
			$repSum = 0.0;
			foreach ($repIds as $repId) {
				$repSum += $this->getQuotaAmount(ownerId: $repId, periodId: $periodId, level: 'rep') ?? 0.0;
			}

			$variance = 0.0;
			if ($teamQuota > 0) {
				$variance = round((((float)$repSum - (float)$teamQuota) / (float)$teamQuota) * 100.0, 1);
			}

			$report[] = [
				'team_id' => (string)$teamId,
				'team_quota' => $teamQuota,
				'rep_quotas_sum' => round($repSum, 2),
				'variance_percent' => $variance,
			];
		}

		return $report;
	}//end validateQuotaHierarchy()

	/**
	 * Resolve the at-risk attainment threshold (percent).
	 *
	 * @return int The percent threshold.
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function getAtRiskPercent(): int {
		$value = $this->appConfig->getValueInt(AppIdentity::APP_ID, self::AT_RISK_PERCENT_KEY, self::AT_RISK_PERCENT_DEFAULT);
		if ($value > 0) {
			return $value;
		}

		return self::AT_RISK_PERCENT_DEFAULT;
	}//end getAtRiskPercent()

	/**
	 * Resolve the at-risk days-remaining threshold.
	 *
	 * @return int The days threshold.
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function getAtRiskDays(): int {
		$value = $this->appConfig->getValueInt(AppIdentity::APP_ID, self::AT_RISK_DAYS_KEY, self::AT_RISK_DAYS_DEFAULT);
		if ($value > 0) {
			return $value;
		}

		return self::AT_RISK_DAYS_DEFAULT;
	}//end getAtRiskDays()

	/**
	 * Query objects of a configured schema with equality filters.
	 *
	 * @param string $schemaKey The app-config schema key.
	 * @param array<string, mixed> $filters Additional equality filters.
	 *
	 * @return array<int, array<string, mixed>> The matching objects as arrays.
	 */
	private function findObjects(string $schemaKey, array $filters): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			return [];
		}

		$allFilters = array_merge(['register' => $register, 'schema' => $schema], $filters);

		return $this->findAllAsArrays(config: ['filters' => $allFilters], failure: 'Pipelinq: quota query failed');
	}//end findObjects()
}//end class
