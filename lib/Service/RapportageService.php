<?php

/**
 * Pipelinq RapportageService.
 *
 * Server-side analytics aggregation for the lead-management Rapportage
 * dashboard. Computes pipeline funnel, source performance, lead aging
 * and win/loss summaries from OpenRegister `lead` objects.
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
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/lead-management/spec.md
 * @spec openspec/specs/lead-management/spec.md
 * @spec openspec/specs/lead-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RapportageServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Service\Support\WinChanceWeightedValue;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Pipeline analytics aggregation service.
 *
 * Read-only — every public method returns a JSON-serialisable array. The
 * controller layer is responsible for HTTP concerns (auth, validation,
 * error mapping). Static error strings keep the response surface stable
 * for the frontend (no $e->getMessage() leakage into JSON).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Aggregation reads several schemas.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) four independent read-only
 *  analytics endpoints (stage values / source performance / aging / win-loss)
 *  each broken into small single-purpose methods; the sum is high but each
 *  method is individually under threshold.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
class RapportageService implements RapportageServiceInterface {
	use PayloadToArray;
	use InjectedObjectService;
	use WinChanceWeightedValue;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config (register/schema slugs).
	 * @param LoggerInterface $logger Logger for fallback paths.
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
	 * Pipeline value per stage (count, total value, weighted by win chance).
	 *
	 * @param string|null $pipelineId Optional pipeline filter (matches lead.pipeline).
	 *
	 * @return array<int, array{stage: string, count: int, totalValue: float, weightedValue: float}>
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	#[Override]
	public function getStageValues(?string $pipelineId = null): array {
		$leads = $this->fetchLeads();
		$chances = $this->stageChances(pipelines: $this->fetchLeads(schemaKey: 'pipeline_schema'));
		$buckets = [];

		foreach ($leads as $lead) {
			$stage = (string)($lead['stage'] ?? '');
			if ($stage === '' || self::inPipeline(lead: $lead, pipelineId: $pipelineId) === false) {
				continue;
			}

			$buckets[$stage] = $this->withLead(
				bucket: ($buckets[$stage] ?? ['stage' => $stage, 'count' => 0, 'totalValue' => 0.0, 'weightedValue' => 0.0]),
				lead: $lead,
				chances: $chances
			);
		}

		return array_values($buckets);
	}//end getStageValues()

	/**
	 * Whether a lead belongs to the pipeline asked for; no pipeline asked for keeps every lead.
	 *
	 * @param array<string, mixed> $lead       The lead.
	 * @param string|null          $pipelineId The pipeline id, or null or '' for all.
	 *
	 * @return bool
	 */
	private static function inPipeline(array $lead, ?string $pipelineId): bool {
		if ($pipelineId === null || $pipelineId === '') {
			return true;
		}

		return (string)($lead['pipeline'] ?? '') === $pipelineId;
	}//end inPipeline()

	/**
	 * A stage bucket with one more lead counted: its value and its win-chance weighted value added.
	 *
	 * @param array{stage: string, count: int, totalValue: float, weightedValue: float} $bucket  The stage's bucket so far.
	 * @param array<string, mixed>                                                     $lead    The lead in that stage.
	 * @param array<string, array<string, float>>                                      $chances The chances from stageChances().
	 *
	 * @return array{stage: string, count: int, totalValue: float, weightedValue: float} The bucket.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	private function withLead(array $bucket, array $lead, array $chances): array {
		$bucket['count']++;
		$bucket['totalValue'] += (float)($lead['value'] ?? 0);
		$bucket['weightedValue'] += $this->winChanceWeightedValue(
			lead: $lead,
			stageChance: $this->stageChanceOf(lead: $lead, chances: $chances)
		);

		return $bucket;
	}//end withLead()

	/**
	 * Source performance: total / won / conversion / avg-won-value per source.
	 *
	 * @param string|null $dateFrom Optional ISO 8601 lower bound (lead created date).
	 * @param string|null $dateTo Optional ISO 8601 upper bound (lead created date).
	 *
	 * @return array<int, array{source: string, total: int, won: int, conversionRate: float, avgWonValue: float}>
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	#[Override]
	public function getSourcePerformance(?string $dateFrom = null, ?string $dateTo = null): array {
		$leads = $this->fetchLeads();
		$byCreated = $this->filterByCreated(leads: $leads, period: ['from' => $dateFrom, 'to' => $dateTo]);

		$buckets = [];
		foreach ($byCreated as $lead) {
			$source = self::sourceOf(lead: $lead);
			$buckets[$source] = self::addToSource(
				bucket: ($buckets[$source] ?? ['source' => $source, 'total' => 0, 'won' => 0, 'wonValueSum' => 0.0]),
				lead: $lead
			);
		}

		return array_map(static fn (array $row): array => self::sourceRow(row: $row), array_values($buckets));
	}//end getSourcePerformance()

	/**
	 * The lead's source, 'unknown' when it has none.
	 *
	 * @param array<string, mixed> $lead The lead.
	 *
	 * @return string
	 */
	private static function sourceOf(array $lead): string {
		$source = (string)($lead['source'] ?? 'unknown');
		if ($source === '') {
			return 'unknown';
		}

		return $source;
	}//end sourceOf()

	/**
	 * Count one lead in its source bucket, with its value when it was won.
	 *
	 * @param array<string, mixed> $bucket The source bucket so far.
	 * @param array<string, mixed> $lead   The lead.
	 *
	 * @return array<string, mixed>
	 */
	private static function addToSource(array $bucket, array $lead): array {
		$bucket['total']++;
		$status = (string)($lead['status'] ?? 'open');
		if ($status === 'won') {
			$bucket['won']++;
			$bucket['wonValueSum'] += (float)($lead['value'] ?? 0);
		}

		return $bucket;
	}//end addToSource()

	/**
	 * One source's row: totals, conversion rate and average won value.
	 *
	 * @param array<string, mixed> $row The source bucket.
	 *
	 * @return array{source: string, total: int, won: int, conversionRate: float, avgWonValue: float}
	 */
	private static function sourceRow(array $row): array {
		$conversion = round(($row['won'] / $row['total']) * 100.0, 1);
		$avgWon = 0.0;

		if ($row['won'] > 0) {
			$avgWon = round($row['wonValueSum'] / $row['won'], 2);
		}

		return [
			'source' => $row['source'],
			'total' => $row['total'],
			'won' => $row['won'],
			'conversionRate' => $conversion,
			'avgWonValue' => $avgWon,
		];
	}//end sourceRow()

	/**
	 * Aging buckets — distributes open leads across the 4 fixed buckets.
	 *
	 * Buckets: 0-7d / 8-14d / 15-30d / >30d, keyed by `_dateModified`.
	 *
	 * @return array<int, array{bucket: string, count: int, totalValue: float}>
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	#[Override]
	public function getAgingBuckets(): array {
		$leads = $this->fetchLeads();
		$now = time();

		$buckets = [
			'0-7d' => ['bucket' => '0-7d',   'count' => 0, 'totalValue' => 0.0],
			'8-14d' => ['bucket' => '8-14d',  'count' => 0, 'totalValue' => 0.0],
			'15-30d' => ['bucket' => '15-30d', 'count' => 0, 'totalValue' => 0.0],
			'30d+' => ['bucket' => '30d+',   'count' => 0, 'totalValue' => 0.0],
		];

		foreach ($leads as $lead) {
			$key = $this->agingBucketOf(lead: $lead, now: $now);
			if ($key !== null) {
				$buckets[$key]['count']++;
				$buckets[$key]['totalValue'] += (float)($lead['value'] ?? 0);
			}
		}

		return array_values($buckets);
	}//end getAgingBuckets()

	/**
	 * The aging bucket of an open lead by its last modification; null for a
	 * closed lead or one without a modification date.
	 *
	 * @param array<string, mixed> $lead The lead.
	 * @param int                  $now  The current Unix time.
	 *
	 * @return string|null
	 */
	private function agingBucketOf(array $lead, int $now): ?string {
		$status = (string)($lead['status'] ?? 'open');
		if ($status === 'won' || $status === 'lost') {
			return null;
		}

		$modified = $this->extractTimestamp(lead: $lead, key: '_dateModified');
		if ($modified === null) {
			return null;
		}

		return self::bucketForDays(days: max(0, (int)floor(($now - $modified) / 86400)));
	}//end agingBucketOf()

	/**
	 * The aging bucket of an age in days.
	 *
	 * @param int $days The age in whole days.
	 *
	 * @return string
	 */
	private static function bucketForDays(int $days): string {
		if ($days > 30) {
			return '30d+';
		}

		if ($days > 14) {
			return '15-30d';
		}

		if ($days > 7) {
			return '8-14d';
		}

		return '0-7d';
	}//end bucketForDays()

	/**
	 * Win/loss summary for closed leads within the optional date range.
	 *
	 * @param string|null $dateFrom Optional ISO 8601 lower bound.
	 * @param string|null $dateTo Optional ISO 8601 upper bound.
	 *
	 * @return array{wonCount:int, lostCount:int, winRate:float, avgWonValue:float, avgLostValue:float, avgDaysToClose:float}
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	#[Override]
	public function getWinLossAnalysis(?string $dateFrom = null, ?string $dateTo = null): array {
		$leads = $this->fetchLeads();
		$closed = [];
		foreach ($leads as $lead) {
			$status = (string)($lead['status'] ?? '');
			if ($status === 'won' || $status === 'lost') {
				$closed[] = $lead;
			}
		}

		$closed = $this->filterByCreated(leads: $closed, period: ['from' => $dateFrom, 'to' => $dateTo]);
		$totals = $this->accumulateWinLossTotals(leads: $closed);

		return $this->buildWinLossSummary(totals: $totals);
	}//end getWinLossAnalysis()

	/**
	 * Accumulate won/lost counts, value sums, and close-duration stats for closed leads.
	 *
	 * @param array<int, array<string, mixed>> $leads The closed (won/lost) leads.
	 *
	 * @return array{wonCount:int, lostCount:int, wonValueSum:float, lostValueSum:float, daysSum:float, daysCount:int}
	 */
	private function accumulateWinLossTotals(array $leads): array {
		$totals = ['wonCount' => 0, 'lostCount' => 0, 'wonValueSum' => 0.0, 'lostValueSum' => 0.0, 'daysSum' => 0.0, 'daysCount' => 0];
		foreach ($leads as $lead) {
			$totals = self::addOutcome(totals: $totals, lead: $lead);

			$days = $this->daysToClose(lead: $lead);
			if ($days !== null) {
				$totals['daysSum'] += $days;
				$totals['daysCount']++;
			}
		}

		return $totals;
	}//end accumulateWinLossTotals()

	/**
	 * Count a closed lead as won or lost, with its value.
	 *
	 * @param array<string, mixed> $totals The totals so far.
	 * @param array<string, mixed> $lead   The closed lead.
	 *
	 * @return array<string, mixed>
	 */
	private static function addOutcome(array $totals, array $lead): array {
		$value = (float)($lead['value'] ?? 0);
		if ((string)($lead['status'] ?? '') === 'won') {
			$totals['wonCount']++;
			$totals['wonValueSum'] += $value;
			return $totals;
		}

		$totals['lostCount']++;
		$totals['lostValueSum'] += $value;
		return $totals;
	}//end addOutcome()

	/**
	 * Days from creation to the last modification; null when either is missing or out of order.
	 *
	 * @param array<string, mixed> $lead The lead.
	 *
	 * @return float|null
	 */
	private function daysToClose(array $lead): ?float {
		$created = $this->extractTimestamp(lead: $lead, key: '_dateCreated');
		$modified = $this->extractTimestamp(lead: $lead, key: '_dateModified');
		if ($created === null || $modified === null || $modified < $created) {
			return null;
		}

		return (($modified - $created) / 86400);
	}//end daysToClose()

	/**
	 * Turn accumulated win/loss totals into the public summary shape.
	 *
	 * @param array{wonCount:int, lostCount:int, wonValueSum:float, lostValueSum:float, daysSum:float, daysCount:int} $totals The accumulated totals.
	 *
	 * @return array{wonCount:int, lostCount:int, winRate:float, avgWonValue:float, avgLostValue:float, avgDaysToClose:float}
	 */
	private function buildWinLossSummary(array $totals): array {
		$wonCount = $totals['wonCount'];
		$lostCount = $totals['lostCount'];

		return [
			'wonCount' => $wonCount,
			'lostCount' => $lostCount,
			'winRate' => round($this->ratio(part: $wonCount, whole: ($wonCount + $lostCount)) * 100.0, 1),
			'avgWonValue' => round($this->ratio(part: $totals['wonValueSum'], whole: $wonCount), 2),
			'avgLostValue' => round($this->ratio(part: $totals['lostValueSum'], whole: $lostCount), 2),
			'avgDaysToClose' => round($this->ratio(part: $totals['daysSum'], whole: $totals['daysCount']), 1),
		];
	}//end buildWinLossSummary()

	/**
	 * Part divided by whole; 0.0 when the whole is not positive.
	 *
	 * @param float $part  The part.
	 * @param float $whole The whole.
	 *
	 * @return float
	 */
	private function ratio(float $part, float $whole): float {
		if ($whole <= 0) {
			return 0.0;
		}

		return ($part / $whole);
	}//end ratio()

	/**
	 * Filter leads by `_dateCreated` within the optional bounds.
	 *
	 * @param array<int, array<string, mixed>> $leads The leads.
	 * @param array{from: string|null, to: string|null} $period ISO 8601 lower and upper bounds (inclusive).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function filterByCreated(array $leads, array $period): array {
		$from = $period['from'];
		$to = $period['to'];
		if (self::isUnbounded(bound: $from) === true && self::isUnbounded(bound: $to) === true) {
			return $leads;
		}

		$bounds = ['fromTs' => $this->parseDateBound(value: $from), 'toTs' => $this->parseDateBound(value: $to)];

		$result = [];
		foreach ($leads as $lead) {
			if ($this->isWithinCreatedBounds(lead: $lead, bounds: $bounds) === true) {
				$result[] = $lead;
			}
		}

		return $result;
	}//end filterByCreated()

	/**
	 * Whether a period bound is not set.
	 *
	 * @param string|null $bound The bound.
	 *
	 * @return bool True when it is null or empty.
	 */
	private static function isUnbounded(?string $bound): bool {
		return $bound === null || $bound === '';
	}//end isUnbounded()

	/**
	 * Parse an optional ISO-8601 date bound into a unix timestamp.
	 *
	 * @param ?string $value The date string, or null/empty for "no bound".
	 *
	 * @return int|null The parsed timestamp, or null when absent/unparseable.
	 */
	private function parseDateBound(?string $value): ?int {
		if ($value === null || $value === '') {
			return null;
		}

		$parsed = strtotime($value);
		if ($parsed === false) {
			return null;
		}

		return $parsed;
	}//end parseDateBound()

	/**
	 * Whether a lead's `_dateCreated` falls within the optional [from, to] bounds.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 * @param array{fromTs: int|null, toTs: int|null} $bounds Lower and upper bounds (inclusive), each or null.
	 *
	 * @return bool
	 */
	private function isWithinCreatedBounds(array $lead, array $bounds): bool {
		$fromTs = $bounds['fromTs'];
		$toTs = $bounds['toTs'];
		$created = $this->extractTimestamp(lead: $lead, key: '_dateCreated');
		if ($created === null) {
			return false;
		}

		if ($fromTs !== null && $created < $fromTs) {
			return false;
		}

		if ($toTs !== null && $created > $toTs) {
			return false;
		}

		return true;
	}//end isWithinCreatedBounds()

	/**
	 * Extract a unix timestamp from `_dateModified` / `_dateCreated` /
	 * the OpenRegister `@self.updated` mirror.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 * @param string $key The preferred key.
	 *
	 * @return int|null
	 */
	private function extractTimestamp(array $lead, string $key): ?int {
		foreach ([($lead[$key] ?? null), $this->selfMirror(lead: $lead, key: $key)] as $candidate) {
			$timestamp = $this->timestampOf(candidate: $candidate);
			if ($timestamp !== null) {
				return $timestamp;
			}
		}

		return null;
	}//end extractTimestamp()

	/**
	 * The `@self` mirror of a modified/created key, or null.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 * @param string               $key  The preferred key.
	 *
	 * @return mixed
	 */
	private function selfMirror(array $lead, string $key): mixed {
		$self = ($lead['@self'] ?? null);
		if (is_array($self) === false) {
			return null;
		}

		return match ($key) {
			'_dateModified' => ($self['updated'] ?? null),
			'_dateCreated' => ($self['created'] ?? null),
			default => null,
		};
	}//end selfMirror()

	/**
	 * A unix timestamp from a date string or an int, or null.
	 *
	 * @param mixed $candidate The raw value.
	 *
	 * @return int|null
	 */
	private function timestampOf(mixed $candidate): int|null {
		if (is_int($candidate) === true) {
			return $candidate;
		}

		if (is_string($candidate) === true && $candidate !== '') {
			$timestamp = strtotime($candidate);
			if ($timestamp !== false) {
				return $timestamp;
			}
		}

		return null;
	}//end timestampOf()

	/**
	 * Fetch all lead objects (or the objects of another schema the app
	 * config names, such as the pipelines) via OpenRegister ObjectService.
	 * Returns an empty list when OpenRegister is unavailable (no exception
	 * leakage).
	 *
	 * @param string $schemaKey The app-config key holding the schema ID.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fetchLeads(string $schemaKey = 'lead_schema'): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$service = $this->getObjectService();
			$results = $service->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema]]);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: rapportage lead fetch failed', ['exception' => $e->getMessage()]);
			return [];
		}

		$leads = [];
		foreach (($results ?? []) as $result) {
			$leads[] = $this->toArray(value: $result);
		}

		return $leads;
	}//end fetchLeads()
}//end class
