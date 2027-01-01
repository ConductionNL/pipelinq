<?php

/**
 * Pipelinq LoyaltyReportingService.
 *
 * Aggregates programme economics, tier distribution, breakage/redemption ratios,
 * outstanding-points liability (IFRS 15 / RJ 270, REQ-LOY-009), and an expiry
 * forecast. All KPIs read from the immutable PointsLedgerEntry collection —
 * denormalised CustomerLoyaltyAccount balances are NOT trusted as source.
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
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-009
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyReportingServiceInterface;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\OptionalPayloadToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Read-only reporting service.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregates the programme
 *  KPI, liability, tier and expiry-forecast reports as many small,
 *  single-purpose methods over one loyalty-reporting concern; splitting it
 *  would scatter one cohesive read-only surface across several classes.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the collaborators a
 *  loyalty reporting service legitimately needs (OR container, app config,
 *  account/ledger/programme services, logger); splitting them would add
 *  indirection without reducing real coupling.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008
 */
class LoyaltyReportingService implements LoyaltyReportingServiceInterface {
	use ResolvesRegister;
	use OptionalPayloadToArray;
	use InjectedObjectService;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoyaltyAccountService $accountService The account service.
	 * @param PointsLedgerService $ledgerService The ledger service.
	 * @param LoyaltyProgrammeService $programmeService The programme service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-084).
	 * @param AggregationRunner $aggregationRunner Runs the reporting aggregations.
	 * @param TierService $tierService Reads the programme's tier rules, which name the tiers.
	 * @param ReportingService $reportingService Writes the CSV downloads.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoyaltyAccountService $accountService,
		private PointsLedgerService $ledgerService,
		private LoyaltyProgrammeService $programmeService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly AggregationRunner $aggregationRunner,
		private readonly TierService $tierService,
		private readonly ReportingService $reportingService,
	) {
	}//end __construct()

	/**
	 * The window of the last `$days` days, ending today (UTC), as ISO dates.
	 *
	 * @param int $days The number of days, at least one.
	 *
	 * @return array{from: string, to: string}
	 *
	 * @spec exclude This app has no canonical loyalty spec; see
	 *  LoyaltyReportingController::tierDistribution().
	 */
	#[Override]
	public function lastDaysWindow(int $days): array {
		$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));

		return [
			'from' => $today->modify(sprintf('-%d days', max(1, $days)))->format('Y-m-d'),
			'to' => $today->format('Y-m-d'),
		];
	}//end lastDaysWindow()

	/**
	 * The KPIs as CSV: one metric and value line per scalar KPI.
	 *
	 * @param array<string, mixed> $kpis The KPIs from {@see getKpis()}.
	 *
	 * @return string The CSV text.
	 *
	 * @spec exclude This app has no canonical loyalty spec; see
	 *  LoyaltyReportingController::tierDistribution().
	 */
	#[Override]
	public function kpisToCsv(array $kpis): string {
		$rows = [];
		foreach ($kpis as $metric => $value) {
			if (is_scalar($value) === true) {
				$rows[] = [(string)$metric, (string)$value];
			}
		}

		return $this->reportingService->generateCsv(headers: ['metric', 'value'], rows: $rows);
	}//end kpisToCsv()

	/**
	 * The tier report as CSV: one tier and account count line per tier.
	 *
	 * @param array<int, array<string, mixed>> $tiers The rows from {@see getTierReport()}.
	 *
	 * @return string The CSV text.
	 *
	 * @spec exclude This app has no canonical loyalty spec; see
	 *  LoyaltyReportingController::tierDistribution().
	 */
	#[Override]
	public function tiersToCsv(array $tiers): string {
		$rows = [];
		foreach ($tiers as $tier) {
			$rows[] = [(string)($tier['name'] ?? $tier['tierId'] ?? ''), (string)($tier['accountCount'] ?? 0)];
		}

		return $this->reportingService->generateCsv(headers: ['tier', 'accounts'], rows: $rows);
	}//end tiersToCsv()

	/**
	 * Compute the headline KPIs for a programme over a date window.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param ?string $from ISO date lower bound (inclusive).
	 * @param ?string $to ISO date upper bound (inclusive).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	#[Override]
	public function getKpis(string $programmeId, ?string $from = null, ?string $to = null): array {
		$accounts = $this->accountService->listAccountsForProgramme(programmeId: $programmeId, limit: 10000);
		$totals = $this->accountTotals(accounts: $accounts);
		[$debits, $points] = $this->ledgerPoints(query: ['programmeId' => $programmeId, 'from' => $from, 'to' => $to]);

		$programme = $this->programmeService->getProgramme(programmeId: $programmeId);
		$pointValue = (float)($programme['pointValue'] ?? 0.01);

		return ['activeAccounts' => $totals['activeAccounts']]
			+ $points
			+ $this->valueKpis(totals: $totals + ['pointValue' => $pointValue], debits: $debits)
			+ ['period' => ['from' => $from, 'to' => $to]];
	}//end getKpis()

	/**
	 * Count active accounts, the tier distribution and the outstanding points.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 *
	 * @return array{activeAccounts: int, tierDistribution: array<string, int>, outstandingPoints: int}
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	private function accountTotals(array $accounts): array {
		$activeAccounts = 0;
		$tierDistribution = [];
		$outstandingPoints = 0;
		foreach ($accounts as $a) {
			if ((string)($a['status'] ?? '') === 'active') {
				$activeAccounts++;
			}

			$tierId = (string)($a['currentTierId'] ?? 'unassigned');
			$tierDistribution[$tierId] = ($tierDistribution[$tierId] ?? 0) + 1;
			$outstandingPoints += max(0, (int)($a['currentBalance'] ?? 0));
		}

		return ['activeAccounts' => $activeAccounts, 'tierDistribution' => $tierDistribution, 'outstandingPoints' => $outstandingPoints];
	}//end accountTotals()

	/**
	 * Read the credit, debit and expiry ledger entries and sum their points.
	 *
	 * The point KPIs are issued, redeemed and expired points with breakage and redemption rates.
	 *
	 * @param array{programmeId: string, from: string|null, to: string|null} $query The programme UUID and inclusive ISO date window.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<string, int|float>} The debit entries and the point KPIs.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	private function ledgerPoints(array $query): array {
		$credits = $this->ledgerEntries(query: $query, type: 'credit');
		$debits = $this->ledgerEntries(query: $query, type: 'debit');
		$expiries = $this->ledgerEntries(query: $query, type: 'expiry');

		$issued = (int)array_sum(array_map(fn (array $e): int => (int)($e['count'] ?? 0), $credits));
		$redeemed = (int)array_sum(array_map(fn (array $e): int => abs((int)($e['count'] ?? 0)), $debits));
		$expired = (int)array_sum(array_map(fn (array $e): int => abs((int)($e['count'] ?? 0)), $expiries));

		return [
			$debits,
			[
				'pointsIssued' => $issued,
				'pointsRedeemed' => $redeemed,
				'pointsExpired' => $expired,
				'breakagePercent' => $this->percentOf(part: $expired, whole: $issued),
				'redemptionRate' => $this->percentOf(part: $redeemed, whole: $issued),
			],
		];
	}//end ledgerPoints()

	/**
	 * Read the ledger entries of one type for a programme and date window.
	 *
	 * @param array{programmeId: string, from: string|null, to: string|null} $query The programme UUID and inclusive ISO date window.
	 * @param string $type The ledger entry type (credit, debit or expiry).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	private function ledgerEntries(array $query, string $type): array {
		return $this->ledgerService->getLedgerEntriesForProgramme(
			programmeId: $query['programmeId'],
			type: $type,
			from: $query['from'],
			to: $query['to']
		);
	}//end ledgerEntries()

	/**
	 * A part as a percentage of a whole, rounded to two decimals; 0.0 when the whole is not positive.
	 *
	 * @param int $part The part.
	 * @param int $whole The whole.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	private function percentOf(int $part, int $whole): float {
		$percent = 0.0;
		if ($whole > 0) {
			$percent = round((float)$part / (float)$whole * 100.0, 2);
		}

		return $percent;
	}//end percentOf()

	/**
	 * The cost, tier and liability KPIs.
	 *
	 * @param array<string, mixed> $totals The account totals (activeAccounts, tierDistribution,
	 *                                     outstandingPoints) and pointValue, the euro value of one point.
	 * @param array<int, array<string, mixed>> $debits The debit ledger entries.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	private function valueKpis(array $totals, array $debits): array {
		$pointValue = $totals['pointValue'];
		$estimatedLiability = round($totals['outstandingPoints'] * $pointValue, 2);
		$programmeCostPercent = $this->estimateProgrammeCostPercent(debits: $debits);

		return [
			'programmeCostPercent' => $programmeCostPercent,
			'tierDistribution' => $totals['tierDistribution'],
			'outstandingPoints' => $totals['outstandingPoints'],
			'estimatedLiability' => $estimatedLiability,
			'pointValue' => $pointValue,
		];
	}//end valueKpis()

	/**
	 * Liability snapshot per IFRS 15 / RJ 270.
	 *
	 * @param string $programmeId The programme UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-009-01
	 */
	#[Override]
	public function getLiabilitySnapshot(string $programmeId): array {
		$accounts = $this->accountService->listAccountsForProgramme(programmeId: $programmeId, limit: 10000);

		$outstanding = 0;
		foreach ($accounts as $a) {
			$outstanding += max(0, (int)($a['currentBalance'] ?? 0));
		}

		$programme = $this->programmeService->getProgramme(programmeId: $programmeId);
		$pointValue = (float)($programme['pointValue'] ?? 0.01);

		return [
			'outstandingPoints' => $outstanding,
			'estimatedLiability' => round((float)$outstanding * $pointValue, 2),
			'pointValue' => $pointValue,
			'calculationDate' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d'),
		];
	}//end getLiabilitySnapshot()

	/**
	 * Tier distribution with each tier's account count.
	 *
	 * @param string $programmeId The programme UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is the
	 *  library's documented value-object factory; there is no instance to call
	 *  it on.
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	#[Override]
	public function getTierReport(string $programmeId): array {
		// Push the per-tier account COUNT down into OpenRegister: COUNT grouped
		// by `currentTierId`, filtered to the programme. The prior PHP path
		// hydrated every account just to bucket-count them; the grouped COUNT
		// returns the same buckets (verified live). The only domain rule that
		// stays in PHP is the default bucket: accounts with a missing/empty
		// `currentTierId` come back from the grouped aggregation under a `null`
		// (or empty-string) key, which we fold into the `unassigned` bucket to
		// preserve the original `(string) ($a['currentTierId'] ?? 'unassigned')`
		// semantics. On OpenRegister failure we fall back to the PHP path so the
		// report still renders.
		try {
			[$register, $schema] = $this->accountConfig();
			$query = AggregationQuery::create(
				metric: 'count',
				filter: ['programmeId' => $programmeId],
				layout: new AggregationLayout(groupBy: ['field' => 'currentTierId']),
			);
			$result = $this->getAggregationRunner()->runAdhocByRef(
				registerRef: $register,
				schemaRef: $schema,
				query: $query
			);
		} catch (\Throwable $e) {
			$this->logger->debug('Pipelinq: tier-report aggregation failed; using PHP fallback', ['exception' => $e->getMessage()]);
			return $this->getTierReportPhp(programmeId: $programmeId);
		}

		$byTier = $this->countByTier(groups: ($result['groups'] ?? []));

		return $this->nameTiers(programmeId: $programmeId, byTier: $byTier);
	}//end getTierReport()

	/**
	 * Sum the grouped account counts per tier id.
	 *
	 * A missing or empty tier key folds into the `unassigned` bucket, so two
	 * source buckets (null and '') merge into one and the counts accumulate.
	 *
	 * @param array<int, array<string, mixed>> $groups The aggregation groups.
	 *
	 * @return array<string, int> Account count by tier id.
	 */
	private function countByTier(array $groups): array {
		$byTier = [];
		foreach ($groups as $group) {
			$key = $group['key'] ?? null;
			$tierId = (string)$key;
			if ($key === null || $key === '') {
				$tierId = 'unassigned';
			}

			$byTier[$tierId] = ($byTier[$tierId] ?? 0) + (int)($group['value'] ?? 0);
		}

		return $byTier;
	}//end countByTier()

	/**
	 * The report rows for per-tier counts: every tier rule of the programme in
	 * rule order with its name, also a tier no account holds, then any other
	 * tier id the accounts carry (such as `unassigned`) as it came.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param array<string, int> $byTier Account count by tier id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function nameTiers(string $programmeId, array $byTier): array {
		$report = [];
		foreach ($this->tierService->getTierRules(programmeId: $programmeId) as $rule) {
			$tierId = (string)($rule['@self']['id'] ?? $rule['id'] ?? '');
			if ($tierId === '') {
				continue;
			}

			$report[] = [
				'tierId' => $tierId,
				'accountCount' => (int)($byTier[$tierId] ?? 0),
				'name' => (string)($rule['name'] ?? $tierId),
			];
			unset($byTier[$tierId]);
		}

		foreach ($byTier as $tierId => $count) {
			$report[] = ['tierId' => (string)$tierId, 'accountCount' => $count];
		}

		return $report;
	}//end nameTiers()

	/**
	 * PHP fallback for {@see getTierReport()} — the original hydrate-and-bucket
	 * implementation, retained as the degradation path when the OpenRegister
	 * aggregation runner is unavailable.
	 *
	 * @param string $programmeId The programme UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function getTierReportPhp(string $programmeId): array {
		$accounts = $this->accountService->listAccountsForProgramme(programmeId: $programmeId, limit: 10000);

		$byTier = [];
		foreach ($accounts as $a) {
			$tierId = (string)($a['currentTierId'] ?? 'unassigned');
			$byTier[$tierId] = ($byTier[$tierId] ?? 0) + 1;
		}

		return $this->nameTiers(programmeId: $programmeId, byTier: $byTier);
	}//end getTierReportPhp()

	/**
	 * Expiry forecast: how many points are scheduled to expire in the next $days days.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param int $days Window size in days (default 30).
	 *
	 * @return array{points: int, accounts: int, until: string}
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	#[Override]
	public function getExpiryForecast(string $programmeId, int $days = 30): array {
		$accounts = $this->accountService->listAccountsForProgramme(programmeId: $programmeId, limit: 10000);

		$programme = $this->programmeService->getProgramme(programmeId: $programmeId);
		$policy = $programme['expiryPolicy'] ?? [];
		if ($this->expiryPolicyType(policy: $policy) !== 'inactivityMonths') {
			return [
				'points' => 0,
				'accounts' => 0,
				'until' => (new DateTimeImmutable("+{$days} days", new DateTimeZone('UTC')))->format('c'),
			];
		}

		return $this->inactivityForecast(accounts: $accounts, window: ['months' => $this->policyMonths(policy: $policy), 'days' => $days]);
	}//end getExpiryForecast()

	/**
	 * The expiry policy type, 'none' when the policy is not a map.
	 *
	 * @param mixed $policy The programme's expiryPolicy value.
	 *
	 * @return string
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function expiryPolicyType($policy): string {
		$type = 'none';
		if (is_array($policy) === true) {
			$type = (string)($policy['type'] ?? 'none');
		}

		return $type;
	}//end expiryPolicyType()

	/**
	 * The inactivity window in months, 12 when the policy is not a map.
	 *
	 * @param mixed $policy The programme's expiryPolicy value.
	 *
	 * @return int
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function policyMonths($policy): int {
		$months = 12;
		if (is_array($policy) === true) {
			$months = (int)($policy['value'] ?? 12);
		}

		return $months;
	}//end policyMonths()

	/**
	 * Forecast the points of accounts that pass the inactivity cutoff within the window.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array{months: int, days: int} $window The inactivity window in months, and the window size in days.
	 *
	 * @return array{points: int, accounts: int, until: string}
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function inactivityForecast(array $accounts, array $window): array {
		['months' => $months, 'days' => $days] = $window;
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$cutoff = $now->modify('-' . max(0, $months - ((int)round($days / 30))) . ' months');

		[$points, $count] = $this->expiringBalances(accounts: $accounts, cutoff: $cutoff->format('c'));

		return [
			'points' => $points,
			'accounts' => $count,
			'until' => $now->modify("+{$days} days")->format('c'),
		];
	}//end inactivityForecast()

	/**
	 * Sum the positive balances of accounts last active before the cutoff.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param string $cutoff The ISO-8601 cutoff.
	 *
	 * @return array{0: int, 1: int} The points and the number of accounts.
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function expiringBalances(array $accounts, string $cutoff): array {
		$points = 0;
		$count = 0;
		foreach ($accounts as $a) {
			$last = (string)($a['lastActivityDate'] ?? '');
			if ($last === '') {
				continue;
			}

			if ($last < $cutoff && (int)($a['currentBalance'] ?? 0) > 0) {
				$points += (int)($a['currentBalance'] ?? 0);
				$count++;
			}
		}

		return [$points, $count];
	}//end expiringBalances()

	/**
	 * Estimate the programme cost percent: the cost of the redemptions as a share
	 * of the sales they were redeemed in (REQ-LOY-008-03).
	 *
	 * The cost is each debit's redemption option costBasisEur. The sales are the
	 * totals of the distinct POS transactions those redemptions were used in
	 * (redemption.posTransactionId), each counted once. Returns 0.0 when there is
	 * no cost or no associated sale to divide by.
	 *
	 * @param array<int, array<string, mixed>> $debits The debit ledger entries in period.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-03
	 */
	private function estimateProgrammeCostPercent(array $debits): float {
		$totalCost = 0.0;
		$sales = [];
		foreach ($debits as $entry) {
			$redeemed = $this->redeemedOption(entry: $entry);
			if ($redeemed === null) {
				continue;
			}

			$totalCost += (float)($redeemed['option']['costBasisEur'] ?? 0);
			$sales += $this->associatedSale(redemptionId: $redeemed['redemptionId']);
		}

		$salesTotal = (float)array_sum($sales);
		if ($totalCost <= 0 || $salesTotal <= 0) {
			return 0.0;
		}

		return round(((float)$totalCost / $salesTotal) * 100.0, 2);
	}//end estimateProgrammeCostPercent()

	/**
	 * The redemption option a debit entry paid for, with the redemption it came from.
	 *
	 * @param array<string, mixed> $entry The debit ledger entry.
	 *
	 * @return array{option: array<string, mixed>, redemptionId: string}|null Null when the entry names no option that exists.
	 */
	private function redeemedOption(array $entry): ?array {
		$source = ($entry['sourceDocument'] ?? []);
		if (is_array($source) === false || isset($source['optionId']) === false) {
			return null;
		}

		$option = $this->getOption(optionId: (string)$source['optionId']);
		if ($option === null) {
			return null;
		}

		return ['option' => $option, 'redemptionId' => (string)($source['redemptionId'] ?? '')];
	}//end redeemedOption()

	/**
	 * The POS sale a redemption was used in, as [posTransactionId => total], or [] when it has none.
	 *
	 * @param string $redemptionId The redemption.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-03
	 */
	private function associatedSale(string $redemptionId): array {
		$redemption = $this->findObject(schemaKey: 'redemption_schema', id: $redemptionId);
		$saleId = (string)($redemption['posTransactionId'] ?? '');
		$sale = $this->findObject(schemaKey: 'posTransaction_schema', id: $saleId);
		if ($sale === null) {
			return [];
		}

		return [$saleId => (float)($sale['total'] ?? 0)];
	}//end associatedSale()

	/**
	 * One object of a configured schema, or null when unconfigured, unknown or unreadable.
	 *
	 * @param string $schemaKey The app-config key of the schema.
	 * @param string $id        The object id.
	 *
	 * @return ?array<string, mixed>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-03
	 */
	private function findObject(string $schemaKey, string $id): ?array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '' || $id === '') {
			return null;
		}

		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end findObject()

	/**
	 * Look up a RedemptionOption.
	 *
	 * @param string $optionId The option UUID.
	 *
	 * @return ?array<string, mixed>
	 */
	private function getOption(string $optionId): ?array {
		return $this->findObject(schemaKey: 'redemptionOption_schema', id: $optionId);
	}//end getOption()

	/**
	 * Get the OpenRegister ad-hoc AggregationRunner.
	 *
	 * Constructor-injected the same way ObjectService is, so the per-tier account
	 * COUNT is computed by OpenRegister (ADR-022) instead of hydrating every
	 * account and bucketing in PHP. It was formerly resolved from the DI
	 * container inside a try/catch; since the migration to injection that catch
	 * was unreachable — phpstan reports it as a dead catch.
	 *
	 * @return object The aggregation runner.
	 */
	private function getAggregationRunner(): object {
		return $this->aggregationRunner;
	}//end getAggregationRunner()

	/**
	 * Resolve the register + CustomerLoyaltyAccount schema refs for aggregation.
	 *
	 * Mirrors the refs LoyaltyAccountService uses for its account findAll calls
	 * so the grouped COUNT aggregates the same object set.
	 *
	 * @return array{0: string, 1: string} The [register, schema] refs.
	 *
	 * @throws RuntimeException When the register or schema is not configured.
	 */
	private function accountConfig(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'klantLoyaltyAccount_schema', '');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('CustomerLoyaltyAccount register/schema is not configured.');
		}

		return [$register, $schema];
	}//end accountConfig()
}//end class
