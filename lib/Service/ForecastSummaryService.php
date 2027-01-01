<?php

/**
 * Pipelinq ForecastSummaryService.
 *
 * The totals of one period and level: quota, closed won, commit, best case,
 * the projected attainment and the gap to quota.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;

/**
 * Sums each owner's newest snapshot of a period, over every page of the export.
 *
 * The server owns this sum, so a page does not add up rows in the browser and a
 * period with more than one page of owners is not cut short.
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
 */
class ForecastSummaryService {
	/**
	 * The page size read from the export, its largest.
	 */
	private const PAGE_SIZE = 200;

	/**
	 * The share of best case counted in the projected attainment.
	 */
	private const BEST_CASE_WEIGHT = 0.5;

	/**
	 * Constructor.
	 *
	 * @param ForecastExportServiceInterface $export The snapshot export.
	 * @param FiscalPeriodService $periods The fiscal periods.
	 */
	public function __construct(
		private readonly ForecastExportServiceInterface $export,
		private readonly FiscalPeriodService $periods,
	) {
	}//end __construct()

	/**
	 * The query for the request values, with the current fiscal period when none was given.
	 *
	 * @param array{periodId: string, level: string, ownerId: ?string, format: string, limit: int, offset: int} $values The request values.
	 *
	 * @return ForecastSnapshotQuery
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
	 */
	public function queryFor(array $values): ForecastSnapshotQuery {
		if ($values['periodId'] === '') {
			$values['periodId'] = $this->periods->currentPeriodId();
		}

		return new ForecastSnapshotQuery(values: $values);
	}//end queryFor()

	/**
	 * The totals of the query's period and level, from each owner's newest snapshot.
	 *
	 * @param ForecastSnapshotQuery $query The permitted query.
	 *
	 * @return array{periodId: string, level: string, owners: int, quota: float, closedWon: float,
	 *   commit: float, bestCase: float, projected: float, gap: float}
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
	 */
	public function summarise(ForecastSnapshotQuery $query): array {
		$totals = ['quota' => 0.0, 'closedWon' => 0.0, 'commit' => 0.0, 'bestCase' => 0.0];
		$latest = $this->latestPerOwner(query: $query);
		foreach ($latest as $row) {
			$totals['quota'] += (float)($row['quota'] ?? 0);
			$totals['closedWon'] += (float)($row['closed_won'] ?? 0);
			$totals['commit'] += (float)($row['commit'] ?? 0);
			$totals['bestCase'] += (float)($row['best_case'] ?? 0);
		}

		$projected = ($totals['closedWon'] + $totals['commit'] + (self::BEST_CASE_WEIGHT * $totals['bestCase']));

		return [
			'periodId' => $query->periodId(),
			'level' => $query->level(),
			'owners' => count($latest),
		] + $totals + [
			'projected' => $projected,
			'gap' => max(0.0, ($totals['quota'] - $projected)),
		];
	}//end summarise()

	/**
	 * Each owner's newest snapshot, read over every page.
	 *
	 * @param ForecastSnapshotQuery $query The permitted query.
	 *
	 * @return array<string, array<string, mixed>> The newest row per owner id.
	 */
	private function latestPerOwner(ForecastSnapshotQuery $query): array {
		$latest = [];
		$offset = 0;
		do {
			$page = $this->export->exportSnapshots(
				periodId: $query->periodId(),
				level: $query->level(),
				ownerId: $query->ownerId(),
				limit: self::PAGE_SIZE,
				offset: $offset
			);
			foreach ($page['snapshots'] as $row) {
				$owner = (string)($row['owner_id'] ?? '');
				if (isset($latest[$owner]) === false || (string)($row['as_of_date'] ?? '') > (string)($latest[$owner]['as_of_date'] ?? '')) {
					$latest[$owner] = $row;
				}
			}

			$offset += self::PAGE_SIZE;
		} while ($offset < $page['total'] && $page['snapshots'] !== []);

		return $latest;
	}//end latestPerOwner()
}//end class
