<?php

/**
 * Pipelinq ForecastRollupService.
 *
 * Pure forecast aggregation math: bucket deals by forecast category and sum
 * child snapshots into a parent level. No persistence; fully unit-testable.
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004, REQ-FRC-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Stateless forecast aggregation engine.
 *
 * A "totals" array always has the shape:
 *   commit_amount, best_case_amount, pipeline_amount, closed_won_amount (floats).
 * The {@see self::EMPTY_TOTALS} constant provides the zeroed baseline.
 *
 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
 *   scenario to admin-settings, which never grew one
 */
class ForecastRollupService {
	/**
	 * The four roll-up amount keys.
	 *
	 * @var array<int, string>
	 */
	public const AMOUNT_KEYS = ['commit_amount', 'best_case_amount', 'pipeline_amount', 'closed_won_amount'];

	/**
	 * Constructor.
	 *
	 * @param ExchangeRateService $exchangeRate The currency normalization service.
	 */
	public function __construct(
		private ExchangeRateService $exchangeRate,
	) {
	}//end __construct()

	/**
	 * Bucket a rep's deals into the four forecast amounts.
	 *
	 * Commit/best_case/pipeline sum only their matching open category. Closed_won
	 * deals feed closed_won_amount only. Omitted, closed_lost and any other
	 * category contribute nothing. All values are normalized to the reporting
	 * currency. The contributing deal ids are returned for the audit trail, and
	 * the rate used for each foreign currency with its source and date.
	 *
	 * @param array<int, array<string, mixed>> $deals The rep's deal objects.
	 *
	 * @return array{totals: array<string, float>, deal_ids: array<int, string>, currency: string, rates: array<string, array<string, mixed>>}
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-02, REQ-FRC-004-03
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 */
	public function bucketDeals(array $deals): array {
		$totals = $this->emptyTotals();
		$dealIds = [];
		$rates = [];
		$currency = $this->exchangeRate->getReportingCurrency();

		foreach ($deals as $deal) {
			$category = (string)($deal['forecast_category'] ?? '');
			$key = $this->categoryToAmountKey(category: $category);
			if ($key === null) {
				continue;
			}

			$converted = $this->exchangeRate->convert(
				amount: (float)($deal['value'] ?? 0),
				currency: ($deal['currency'] ?? null)
			);
			if ($converted['currency'] !== $currency) {
				$rates[$converted['currency']] = $this->rateMetadata(converted: $converted);
			}

			$totals[$key] += $converted['amount'];
			$dealIds[] = $this->dealId(deal: $deal);
		}

		return self::rollup(counted: ['totals' => $totals, 'dealIds' => $dealIds], reporting: ['currency' => $currency, 'rates' => $rates]);
	}//end bucketDeals()

	/**
	 * The bucketed result: rounded totals, the ids of the deals counted, and the currency with the rates used.
	 *
	 * @param array{totals: array<string, float>, dealIds: array<int, string>} $counted   The summed amounts and the ids of
	 *                                                                                   the deals counted ('' for a deal
	 *                                                                                   without one).
	 * @param array<string, mixed>                                              $reporting The reporting `currency` and the `rates` used.
	 *
	 * @return array<string, mixed> The result.
	 */
	private static function rollup(array $counted, array $reporting): array {
		return [
			'totals' => self::rounded(totals: $counted['totals']),
			'deal_ids' => array_values(array_filter($counted['dealIds'], static fn (string $id): bool => $id !== '')),
			'currency' => $reporting['currency'],
			'rates' => $reporting['rates'],
		];
	}//end rollup()

	/**
	 * The four amounts rounded to cents.
	 *
	 * @param array<string, float> $totals The summed amounts.
	 *
	 * @return array<string, float>
	 */
	private static function rounded(array $totals): array {
		foreach (self::AMOUNT_KEYS as $amountKey) {
			$totals[$amountKey] = round($totals[$amountKey], 2);
		}

		return $totals;
	}//end rounded()

	/**
	 * The rate part of a conversion: rate, source, origin, date, stale flag.
	 *
	 * @param array<string, mixed> $converted A result of ExchangeRateService::convert().
	 *
	 * @return array<string, mixed> The metadata without the amount.
	 */
	private function rateMetadata(array $converted): array {
		return [
			'rate' => $converted['rate'],
			'source' => $converted['source'],
			'origin' => $converted['origin'],
			'rateDate' => $converted['rateDate'],
			'stale' => $converted['stale'],
		];
	}//end rateMetadata()

	/**
	 * Sum a set of child totals into a parent total.
	 *
	 * Each child contributes its four amounts. The same rule applies at every
	 * level (rep->team->division->company).
	 *
	 * @param array<int, array<string, float>> $childTotals The child amount arrays.
	 *
	 * @return array<string, float> The summed parent totals.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-005-01, REQ-FRC-005-02, REQ-FRC-005-03
	 */
	public function sumChildTotals(array $childTotals): array {
		$parent = $this->emptyTotals();
		foreach ($childTotals as $child) {
			foreach (self::AMOUNT_KEYS as $amountKey) {
				$parent[$amountKey] += (float)($child[$amountKey] ?? 0);
			}
		}

		foreach (self::AMOUNT_KEYS as $amountKey) {
			$parent[$amountKey] = round($parent[$amountKey], 2);
		}

		return $parent;
	}//end sumChildTotals()

	/**
	 * Extract the four roll-up amounts from a snapshot record.
	 *
	 * @param array<string, mixed> $snapshot The snapshot data.
	 *
	 * @return array<string, float> The four amounts.
	 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
	 *   scenario to admin-settings, which never grew one
	 */
	public function totalsFromSnapshot(array $snapshot): array {
		$totals = $this->emptyTotals();
		foreach (self::AMOUNT_KEYS as $amountKey) {
			$totals[$amountKey] = (float)($snapshot[$amountKey] ?? 0);
		}

		return $totals;
	}//end totalsFromSnapshot()

	/**
	 * A zeroed totals baseline.
	 *
	 * @return array<string, float> The empty totals.
	 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
	 *   scenario to admin-settings, which never grew one
	 */
	public function emptyTotals(): array {
		return [
			'commit_amount' => 0.0,
			'best_case_amount' => 0.0,
			'pipeline_amount' => 0.0,
			'closed_won_amount' => 0.0,
		];
	}//end emptyTotals()

	/**
	 * Map a forecast category to its target amount key (or null when excluded).
	 *
	 * @param string $category The forecast category.
	 *
	 * @return string|null The amount key or null.
	 */
	private function categoryToAmountKey(string $category): ?string {
		return match ($category) {
			'commit' => 'commit_amount',
			'best_case' => 'best_case_amount',
			'pipeline' => 'pipeline_amount',
			'closed_won' => 'closed_won_amount',
			default => null,
		};
	}//end categoryToAmountKey()

	/**
	 * Resolve a deal's identifier for the audit trail.
	 *
	 * @param array<string, mixed> $deal The deal data.
	 *
	 * @return string The deal id/uuid/slug, or empty string.
	 */
	private function dealId(array $deal): string {
		$self = $deal['@self'] ?? [];
		if (is_array($self) === true) {
			$candidate = $self['uuid'] ?? $self['id'] ?? $self['slug'] ?? null;
			if (is_string($candidate) === true && $candidate !== '') {
				return $candidate;
			}
		}

		$candidate = $deal['uuid'] ?? $deal['id'] ?? null;
		if (is_string($candidate) === true) {
			return $candidate;
		}

		return '';
	}//end dealId()
}//end class
