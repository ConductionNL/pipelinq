<?php

/**
 * Pipelinq CashShiftSummaryService.
 *
 * What the shifts list and the shift page show beside a shift that its record
 * does not hold: its drops, its newest cash difference and margin, an outcome
 * word, the sales booked in it and the Z report of its till on its day. Read
 * only; every record is read through CashShiftService, scoped to this app's
 * cash schemas.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-cash-management/spec.md#requirement-a-shift-summary-reads-its-drops-and-difference
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\CashShiftSummaryServiceInterface;
use OCP\AppFramework\OCS\OCSNotFoundException;
use Override;

/**
 * Reads the summary of cash shifts.
 */
class CashShiftSummaryService implements CashShiftSummaryServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param CashShiftService $shifts The cash shift service that reads the records.
	 */
	public function __construct(
		private CashShiftService $shifts,
	) {
	}//end __construct()

	/**
	 * Read what the shifts list and the shift page show beside a shift: its
	 * drops, its newest cash difference and the outcome word the list draws
	 * as a pill. A shift that cannot be read is left out.
	 *
	 * @param array<int, string> $shiftIds The shift UUIDs.
	 *
	 * @return array<string, array<string, mixed>> The summary per shift UUID.
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md#requirement-a-shift-summary-reads-its-drops-and-difference
	 */
	#[Override]
	public function summarise(array $shiftIds): array {
		$out = [];
		foreach (array_unique(array_filter(array_map('strval', $shiftIds))) as $shiftId) {
			try {
				$shift = $this->shifts->fetchShift(id: $shiftId);
			} catch (OCSNotFoundException $e) {
				continue;
			}

			$out[$shiftId] = $this->summaryOf(shift: $shift, shiftId: $shiftId);
		}

		return $out;
	}//end summarise()

	/**
	 * The summary of one shift for its page: the list summary plus the sales
	 * booked in the shift and the Z report of its till on its day.
	 *
	 * @param string $shiftId The shift UUID.
	 *
	 * @return array<string, mixed> The summary.
	 *
	 * @throws OCSNotFoundException If the shift does not exist.
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md#requirement-a-shift-page-names-its-sales-and-z-report
	 */
	#[Override]
	public function shiftSummary(string $shiftId): array {
		$shift = $this->shifts->fetchShift(id: $shiftId);
		$summary = $this->summaryOf(shift: $shift, shiftId: $shiftId);
		$sales = count($this->shifts->fetchByShift(schemaKey: 'posTransaction_schema', shiftId: $shiftId));
		$summary['sales'] = [['id' => 'sales', 'count' => $sales]];
		$summary['zReports'] = $this->zReportsFor(
			drawer: (string)($shift['drawer'] ?? ''),
			day: substr((string)($shift['floatAt'] ?? ''), 0, 10)
		);

		return $summary;
	}//end shiftSummary()

	/**
	 * The summary of a shift record.
	 *
	 * @param array<string, mixed> $shift The shift.
	 * @param string $shiftId The shift UUID.
	 *
	 * @return array<string, mixed> The summary.
	 */
	private function summaryOf(array $shift, string $shiftId): array {
		$drops = $this->shifts->fetchByShift(schemaKey: 'cashDrop_schema', shiftId: $shiftId);
		$diff = $this->newestDifference(diffs: $this->shifts->fetchByShift(schemaKey: 'cashDiff_schema', shiftId: $shiftId));

		return [
			'id' => $shiftId,
			'floatAmount' => (float)($shift['floatAmount'] ?? 0),
			'dropCount' => count($drops),
			'dropTotal' => $this->dropTotal(drops: $drops),
			'difference' => $this->differenceField(diff: $diff, key: 'diffAmount'),
			'tolerancePercentage' => $this->differenceField(diff: $diff, key: 'tolerancePercentage'),
			'outcome' => $this->outcomeOf(status: (string)($shift['status'] ?? ''), diff: $diff),
		];
	}//end summaryOf()

	/**
	 * The sum of the drops' amounts, in cents precision.
	 *
	 * @param array<int, array<string, mixed>> $drops The shift's cash drops.
	 *
	 * @return float The total.
	 */
	private function dropTotal(array $drops): float {
		$total = 0.0;
		foreach ($drops as $drop) {
			$total += (float)($drop['amount'] ?? 0);
		}

		return round($total, 2);
	}//end dropTotal()

	/**
	 * The newest difference: the pending one, else the last read.
	 *
	 * @param array<int, array<string, mixed>> $diffs The shift's differences.
	 *
	 * @return array<string, mixed> The difference, or [] when there is none.
	 */
	private function newestDifference(array $diffs): array {
		$pending = array_values(array_filter($diffs, fn (array $row): bool => ($row['status'] ?? '') === 'pending'));

		return ($pending[0] ?? ($diffs[count($diffs) - 1] ?? []));
	}//end newestDifference()

	/**
	 * One numeric field of a difference, or null when the shift has none.
	 *
	 * @param array<string, mixed> $diff The newest difference.
	 * @param string               $key  The field.
	 *
	 * @return float|null The value.
	 */
	private function differenceField(array $diff, string $key): ?float {
		if ($diff === []) {
			return null;
		}

		return (float)($diff[$key] ?? 0);
	}//end differenceField()

	/**
	 * The outcome word of a shift: open, counted, approved (an exact count),
	 * within the margin, outside the margin, or rejected.
	 *
	 * @param string $status The shift status.
	 * @param array<string, mixed> $diff The newest difference, or [].
	 *
	 * @return string The outcome word.
	 */
	private function outcomeOf(string $status, array $diff): string {
		if ($status === 'open') {
			return 'open';
		}

		if ($diff === []) {
			return 'counted';
		}

		return self::diffOutcome(diff: $diff);
	}//end outcomeOf()

	/**
	 * The outcome of a closed shift that has a cash difference record.
	 *
	 * @param array<string, mixed> $diff The cash difference record.
	 *
	 * @return string rejected, approved, within the margin or outside the margin.
	 */
	private static function diffOutcome(array $diff): string {
		if ((string)($diff['status'] ?? '') === 'rejected') {
			return 'rejected';
		}

		if (abs((float)($diff['diffAmount'] ?? 0)) < 0.005 && (string)($diff['status'] ?? '') === 'approved') {
			return 'approved';
		}

		if (($diff['withinTolerance'] ?? false) === true) {
			return 'within the margin';
		}

		return 'outside the margin';
	}//end diffOutcome()

	/**
	 * The Z reports of a till on a day: the till name starts the drawer's
	 * name ("Balie 3" for "Balie 3, stadskantoor").
	 *
	 * @param string $drawer The shift's drawer.
	 * @param string $day The shift's day, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> The Z reports: id, reference, reportDate, terminalId.
	 */
	private function zReportsFor(string $drawer, string $day): array {
		if ($drawer === '' || $day === '') {
			return [];
		}

		$results = $this->shifts->fetchWhere(schemaKey: 'posZReport_schema', filters: ['reportDate' => $day]);

		$reports = [];
		foreach ($results as $row) {
			if ($this->isDrawersReport(row: $row, shift: ['drawer' => $drawer, 'day' => $day]) === false) {
				continue;
			}

			$reports[] = [
				'id' => (string)($row['id'] ?? $row['uuid'] ?? ''),
				'reference' => (string)($row['reference'] ?? ''),
				'reportDate' => (string)($row['reportDate'] ?? ''),
				'terminalId' => trim((string)($row['terminalId'] ?? '')),
			];
		}

		return $reports;
	}//end zReportsFor()

	/**
	 * Whether a Z report is the drawer's on the day: its till names the start
	 * of the drawer's name and its report date falls on the day.
	 *
	 * @param array<string, mixed>              $row   The Z report.
	 * @param array{drawer: string, day: string} $shift The shift's drawer and its day, Y-m-d.
	 *
	 * @return bool
	 */
	private function isDrawersReport(array $row, array $shift): bool {
		$till = trim((string)($row['terminalId'] ?? ''));
		if ($till === '' || substr((string)($row['reportDate'] ?? ''), 0, 10) !== $shift['day']) {
			return false;
		}

		return stripos($shift['drawer'], $till) === 0;
	}//end isDrawersReport()
}//end class
