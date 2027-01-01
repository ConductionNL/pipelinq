<?php

/**
 * Pipelinq ForecastTrendService.
 *
 * The answer of the forecast trend page: the weekly series, the week-on-week
 * commit movements, the deals that slipped and last quarter's accuracy per seller, for the current
 * fiscal quarter, with the sellers' display names.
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

use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;
use OCA\Pipelinq\Service\FiscalPeriodService;
use OCP\IUserManager;

/**
 * Builds the forecast trend answer from the snapshot export.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
class ForecastTrendService {

	/**
	 * How many snapshot rows one read asks for, as the page did.
	 */
	private const TREND_LIMIT = 100;

	/**
	 * How many snapshot rows the closed quarter's read asks for, as the page did.
	 */
	private const ACCURACY_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param ForecastExportServiceInterface $export  The snapshot export
	 * @param FiscalPeriodService            $periods The fiscal quarters
	 * @param ForecastTrendMath              $math    The trend figures
	 * @param IUserManager                   $users   Resolves a seller's display name
	 * @param ForecastSlipReader             $slips   The deals that slipped out of the quarter
	 */
	public function __construct(
		private readonly ForecastExportServiceInterface $export,
		private readonly FiscalPeriodService $periods,
		private readonly ForecastTrendMath $math,
		private readonly IUserManager $users,
		private readonly ForecastSlipReader $slips,
	) {
	}//end __construct()

	/**
	 * The fiscal quarter the trend is about.
	 *
	 * @return string The current period id
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function currentPeriodId(): string {
		return $this->periods->currentPeriodId();

	}//end currentPeriodId()

	/**
	 * The trend for the current quarter at a level, for one seller when an owner is given.
	 *
	 * @param string      $level   The hierarchy level
	 * @param string|null $ownerId The seller to scope to, or null for the whole level
	 *
	 * @return array{periodId: string, series: array<int, array>, movements: array<int, array>, slips: array<int, array>, accuracy: array<int, array>}
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	public function trend(string $level, ?string $ownerId): array {
		$periodId = $this->periods->currentPeriodId();
		$limit = self::TREND_LIMIT;
		$rows = $this->export->exportSnapshots(periodId: $periodId, level: $level, ownerId: $ownerId, limit: $limit, offset: 0)['snapshots'];

		return [
			'periodId'  => $periodId,
			'series'    => $this->math->seriesByDate(snapshots: $rows),
			'movements' => $this->named(rows: $this->math->commitMovements(snapshots: $rows)),
			'slips'     => $this->slips->slipped(periodId: $periodId, ownerId: $ownerId),
			'accuracy'  => $this->named(rows: $this->accuracy(periodId: $periodId, ownerId: $ownerId)),
		];

	}//end trend()

	/**
	 * Last quarter's accuracy per seller, empty when the quarter before is unknown.
	 *
	 * @param string      $periodId The current period
	 * @param string|null $ownerId  The seller to scope to
	 *
	 * @return array<int, array<string, mixed>> The accuracy rows
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	private function accuracy(string $periodId, ?string $ownerId): array {
		$previous = $this->math->previousPeriodId(periodId: $periodId);
		if ($previous === '') {
			return [];
		}

		$limit = self::ACCURACY_LIMIT;
		$closed = $this->export->exportSnapshots(periodId: $previous, level: 'rep', ownerId: $ownerId, limit: $limit, offset: 0);

		return $this->math->accuracyRows(snapshots: $closed['snapshots']);

	}//end accuracy()

	/**
	 * Add each seller's display name, or the id when the user is unknown.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows with an owner_id
	 *
	 * @return array<int, array<string, mixed>> The rows with a name
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	private function named(array $rows): array {
		return array_map(
			function (array $row): array {
				$owner = (string) $row['owner_id'];
				$user = $this->users->get(uid: $owner);

				return $row + ['name' => ($user?->getDisplayName() ?? $owner)];
			},
			$rows
		);

	}//end named()
}//end class
