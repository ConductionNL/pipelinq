<?php

/**
 * Pipelinq ForecastSlipRows.
 *
 * The deals that slipped out of a fiscal quarter, as rows for the forecast trend
 * page: a port of `slippedDealRows` and `periodBounds` in src/services/forecastSlips.js.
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
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Forecast;

/**
 * Turns leads into the slipped-deals rows of one quarter.
 *
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */
class ForecastSlipRows {

	/**
	 * The first day of a `Q<n>-<year>` period and the first day after it.
	 *
	 * @param string $periodId The period id
	 *
	 * @return array{start: string, end: string}|null The bounds as YYYY-MM-DD, or null for an id it cannot read
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	public function periodBounds(string $periodId): ?array {
		if (preg_match('/^Q([1-4])-(\d{4})$/', $periodId, $match) !== 1) {
			return null;
		}

		$quarter = (int) $match[1];
		$year = (int) $match[2];
		$month = (($quarter - 1) * 3 + 1);
		$end = sprintf('%04d-%02d-01', $year, ($month + 3));
		if ($quarter === 4) {
			$end = sprintf('%04d-01-01', ($year + 1));
		}

		return ['start' => sprintf('%04d-%02d-01', $year, $month), 'end' => $end];

	}//end periodBounds()

	/**
	 * The slipped deals of a period with a reason, latest slip first.
	 *
	 * @param array<int, array<string, mixed>> $leads    The leads that carry a slip
	 * @param string                           $periodId The period the deals slipped out of
	 *
	 * @return array<int, array{id: string, title: string, slippedFrom: string, closeDate: string, reason: string, slippedAt: string}>
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	public function rows(array $leads, string $periodId): array {
		$bounds = $this->periodBounds(periodId: $periodId);
		if ($bounds === null) {
			return [];
		}

		$rows = array_values(
			array_filter(
				array_map(fn (array $lead): array => $this->row(lead: $lead), $leads),
				static fn (array $row): bool => ($row['reason'] !== '' && $row['slippedFrom'] >= $bounds['start'] && $row['slippedFrom'] < $bounds['end'])
			)
		);
		usort($rows, static fn (array $a, array $b): int => strcmp($b['slippedAt'], $a['slippedAt']));

		return $rows;

	}//end rows()

	/**
	 * One lead as a slip row.
	 *
	 * @param array<string, mixed> $lead The lead
	 *
	 * @return array{id: string, title: string, slippedFrom: string, closeDate: string, reason: string, slippedAt: string}
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	private function row(array $lead): array {
		$self = $lead['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		return [
			'id'          => $this->text(value: $lead['id'] ?? $self['id'] ?? $lead['uuid'] ?? ''),
			'title'       => $this->text(value: $lead['title'] ?? ''),
			'slippedFrom' => substr($this->text(value: $lead['slipped_from'] ?? ''), 0, 10),
			'closeDate'   => substr($this->text(value: $lead['expectedCloseDate'] ?? ''), 0, 10),
			'reason'      => trim($this->text(value: $lead['slip_reason'] ?? '')),
			'slippedAt'   => $this->text(value: $lead['slipped_at'] ?? ''),
		];

	}//end row()

	/**
	 * A value as text, empty for anything that is not a scalar.
	 *
	 * @param mixed $value The value
	 *
	 * @return string The text
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	private function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '';

	}//end text()
}//end class
