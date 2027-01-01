<?php

/**
 * Pipelinq ForecastTrendMath.
 *
 * The figures of the forecast trend page, computed from a period's snapshot rows:
 * the weekly series, the week-on-week commit movements, the quarter before a
 * period and the forecast accuracy per seller. A port of the same functions in
 * src/services/forecastMath.js, so the numbers do not change when the page
 * reads them from one endpoint.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Forecast
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Forecast;

/**
 * Pure computations over forecast snapshot rows (owner_id, as_of_date, commit, best_case, pipeline, closed_won).
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
class ForecastTrendMath {

	/**
	 * Sum the snapshots of each date into one point, oldest date first.
	 *
	 * @param array<int, array<string, mixed>> $snapshots The period's rows
	 *
	 * @return array<int, array{date: string, commit: float, best_case: float, pipeline: float, closed_won: float}> One point per date
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function seriesByDate(array $snapshots): array {
		$byDate = [];
		foreach ($snapshots as $row) {
			$date = (string) ($row['as_of_date'] ?? '');
			$point = ($byDate[$date] ?? ['date' => $date, 'commit' => 0.0, 'best_case' => 0.0, 'pipeline' => 0.0, 'closed_won' => 0.0]);
			foreach (['commit', 'best_case', 'pipeline', 'closed_won'] as $field) {
				$point[$field] += (float) ($row[$field] ?? 0);
			}

			$byDate[$date] = $point;
		}

		ksort($byDate, SORT_STRING);

		return array_values($byDate);

	}//end seriesByDate()

	/**
	 * The sellers whose commit moved between the last two snapshot dates, largest move first.
	 *
	 * @param array<int, array<string, mixed>> $snapshots The period's rows
	 *
	 * @return array<int, array{owner_id: string, direction: string, amount: float}> One entry per seller whose commit changed
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function commitMovements(array $snapshots): array {
		$dated = array_map(static fn (array $row): string => (string) ($row['as_of_date'] ?? ''), $snapshots);
		$dates = array_values(array_unique(array_filter($dated)));
		sort($dates, SORT_STRING);
		if (count($dates) < 2) {
			return [];
		}

		$before = $this->commitByOwner(snapshots: $snapshots, date: $dates[(count($dates) - 2)]);
		$after = $this->commitByOwner(snapshots: $snapshots, date: $dates[(count($dates) - 1)]);
		$moves = [];
		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $owner) {
			$change = (($after[$owner] ?? 0.0) - ($before[$owner] ?? 0.0));
			if ($change !== 0.0) {
				$direction = 'out';
				if ($change > 0) {
					$direction = 'into';
				}

				$moves[] = ['owner_id' => (string) $owner, 'direction' => $direction, 'amount' => abs($change)];
			}
		}

		usort($moves, static fn (array $a, array $b): int => ($b['amount'] <=> $a['amount']));

		return $moves;

	}//end commitMovements()

	/**
	 * The quarter before a `Q<n>-<year>` period id ("Q1-2027" gives "Q4-2026").
	 *
	 * @param string $periodId The period id
	 *
	 * @return string The previous period id, or '' for an id it cannot read
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function previousPeriodId(string $periodId): string {
		if (preg_match('/^Q([1-4])-(\d{4})$/', $periodId, $match) !== 1) {
			return '';
		}

		$quarter = (int) $match[1];
		$year = (int) $match[2];

		if ($quarter === 1) {
			return 'Q4-'.($year - 1);
		}

		return 'Q'.($quarter - 1).'-'.$year;

	}//end previousPeriodId()

	/**
	 * Forecast accuracy per seller for a closed period: the commit of the seller's first snapshot against the
	 * closed-won amount of the last one. A seller with one snapshot, or no commit in the first, has no score.
	 *
	 * @param array<int, array<string, mixed>> $snapshots The closed period's rows
	 *
	 * @return array<int, array{owner_id: string, weekOneCommit: float, actual: float, score: float}> One row per seller
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function accuracyRows(array $snapshots): array {
		$byOwner = [];
		foreach ($snapshots as $row) {
			$owner = (string) ($row['owner_id'] ?? '');
			if ($owner !== '') {
				$byOwner[$owner][] = $row;
			}
		}

		$out = [];
		foreach ($byOwner as $owner => $rows) {
			if (count($rows) < 2) {
				continue;
			}

			usort($rows, static fn (array $a, array $b): int => strcmp((string) ($a['as_of_date'] ?? ''), (string) ($b['as_of_date'] ?? '')));
			$weekOne = (float) ($rows[0]['commit'] ?? 0);
			if ($weekOne > 0) {
				$actual = (float) ($rows[(count($rows) - 1)]['closed_won'] ?? 0);
				$out[] = ['owner_id' => (string) $owner, 'weekOneCommit' => $weekOne, 'actual' => $actual, 'score' => ($actual / $weekOne)];
			}
		}

		return $out;

	}//end accuracyRows()

	/**
	 * The commit of each seller on one date, summed over their rows.
	 *
	 * @param array<int, array<string, mixed>> $snapshots The period's rows
	 * @param string                           $date      The snapshot date
	 *
	 * @return array<string, float> Commit per seller
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	private function commitByOwner(array $snapshots, string $date): array {
		$byOwner = [];
		foreach ($snapshots as $row) {
			if ((string) ($row['as_of_date'] ?? '') === $date) {
				$owner = (string) ($row['owner_id'] ?? '');
				$byOwner[$owner] = (($byOwner[$owner] ?? 0.0) + (float) ($row['commit'] ?? 0));
			}
		}

		return $byOwner;

	}//end commitByOwner()
}//end class
