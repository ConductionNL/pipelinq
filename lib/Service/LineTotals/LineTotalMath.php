<?php

/**
 * Pipelinq LineTotalMath.
 *
 * Works out a quote's subtotal, VAT and total and a lead's value from their lines.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\LineTotals
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-12-line-totals-roll-up/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\LineTotals;

/**
 * The arithmetic of quote and lead lines, amounts rounded to cents.
 *
 * @spec openspec/changes/archive/2026-11-12-line-totals-roll-up/tasks.md#task-1
 */
class LineTotalMath {
	/**
	 * A quote line's total: quantity times unit price, less the discount in percent.
	 *
	 * @param array<string, mixed> $line The quote line.
	 *
	 * @return float The line total.
	 *
	 * @spec openspec/changes/archive/2026-11-12-line-totals-roll-up/tasks.md#task-1
	 */
	public function quoteLineTotal(array $line): float {
		$gross    = ((float)($line['quantity'] ?? 0) * (float)($line['unitPrice'] ?? 0));
		$discount = (float)($line['discount'] ?? 0);
		return round($gross * (1.0 - $discount / 100.0), 2);
	}//end quoteLineTotal()

	/**
	 * A quote's subtotal, VAT and total. A line with a VAT rate of its own is
	 * taxed at that rate, every other line at the quote's rate; the VAT is
	 * worked out per rate and rounded to cents per rate.
	 *
	 * @param array<int, array<string, mixed>> $lines   The quote lines.
	 * @param float                            $vatRate The quote's VAT rate in percent.
	 *
	 * @return array{subtotal: float, vatAmount: float, total: float} The totals.
	 *
	 * @spec openspec/changes/archive/2026-11-12-line-totals-roll-up/tasks.md#task-1
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-tax-rate-flexibility
	 */
	public function quoteTotals(array $lines, float $vatRate): array {
		$subtotal = round(array_sum(array_map(fn (array $line): float => $this->quoteLineTotal(line: $line), $lines)), 2);
		$vat      = round(array_sum(array_map(static fn (array $group): float => $group['vat'], $this->vatGroups(lines: $lines, vatRate: $vatRate))), 2);
		return ['subtotal' => $subtotal, 'vatAmount' => $vat, 'total' => round($subtotal + $vat, 2)];
	}//end quoteTotals()

	/**
	 * The rates a quote's VAT is worked out at, lowest first, as a label:
	 * "21%", or "9%, 21%" for a quote with lines at two rates.
	 *
	 * @param array<int, array<string, mixed>> $lines   The quote lines.
	 * @param float                            $vatRate The quote's VAT rate in percent.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-tax-rate-flexibility
	 */
	public function vatLabel(array $lines, float $vatRate): string {
		$rates = array_keys($this->vatGroups(lines: $lines, vatRate: $vatRate));
		if ($rates === []) {
			$rates = [self::rateKey(rate: $vatRate)];
		}

		sort($rates, SORT_NUMERIC);
		// Numbers only, so the label reads the same in every language.
		return implode(', ', array_map(static fn ($rate): string => $rate.'%', $rates));
	}//end vatLabel()

	/**
	 * The VAT per rate, lowest rate first, for a quote whose lines are taxed
	 * at more than one rate: [{rate: 9, amount: 45.0}, {rate: 21, amount: 210.0}].
	 * A quote at one rate gets an empty list, so its totals show the one VAT row.
	 *
	 * @param array<int, array<string, mixed>> $lines   The quote lines.
	 * @param float                            $vatRate The quote's VAT rate in percent.
	 *
	 * @return array<int, array{rate: float, amount: float}> The VAT per rate.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-two-rates
	 */
	public function vatBreakdown(array $lines, float $vatRate): array {
		$groups = $this->vatGroups(lines: $lines, vatRate: $vatRate);
		if (count($groups) < 2) {
			return [];
		}

		$rows = [];
		foreach ($groups as $rate => $group) {
			$rows[] = ['rate' => (float) $rate, 'amount' => $group['vat']];
		}

		usort($rows, static fn (array $a, array $b): int => $a['rate'] <=> $b['rate']);
		return $rows;
	}//end vatBreakdown()

	/**
	 * The quote's lines grouped by the rate they are taxed at, with each
	 * group's net amount and VAT.
	 *
	 * @param array<int, array<string, mixed>> $lines   The quote lines.
	 * @param float                            $vatRate The quote's VAT rate in percent.
	 *
	 * @return array<string, array{net: float, vat: float}> The groups by rate.
	 */
	private function vatGroups(array $lines, float $vatRate): array {
		$nets = [];
		foreach ($lines as $line) {
			$rate = $vatRate;
			if (is_numeric($line['vatRate'] ?? null) === true) {
				$rate = (float) $line['vatRate'];
			}

			$key        = self::rateKey(rate: $rate);
			$nets[$key] = (($nets[$key] ?? 0.0) + $this->quoteLineTotal(line: $line));
		}

		$groups = [];
		foreach ($nets as $key => $net) {
			$groups[(string) $key] = ['net' => round($net, 2), 'vat' => round($net * (float) $key / 100.0, 2)];
		}

		return $groups;
	}//end vatGroups()

	/**
	 * A rate as it is printed: 21 rather than 21.0, 5.5 as is.
	 *
	 * @param float $rate The rate in percent.
	 *
	 * @return string The rate.
	 */
	private static function rateKey(float $rate): string {
		if ($rate === floor($rate)) {
			return (string) (int) $rate;
		}

		return (string) $rate;
	}//end rateKey()

	/**
	 * A lead's value: the sum of its line totals as the server calculated them.
	 *
	 * @param array<int, array<string, mixed>> $lines The lead lines.
	 *
	 * @return float The value.
	 *
	 * @spec openspec/changes/archive/2026-11-12-line-totals-roll-up/tasks.md#task-1
	 */
	public function leadValue(array $lines): float {
		return round(array_sum(array_map(static fn (array $line): float => (float)($line['total'] ?? 0), $lines)), 2);
	}//end leadValue()

	/**
	 * The fields a lead line change writes on its lead: always the calculated
	 * value, and the value itself unless it was typed over the calculated one.
	 *
	 * @param array<int, array<string, mixed>> $lines The lead lines.
	 * @param array<string, mixed>             $lead  The lead as stored.
	 *
	 * @return array<string, float> The fields.
	 *
	 * @spec openspec/changes/archive/2026-11-12-lead-use-calculated-value/tasks.md#task-1
	 */
	public function leadPatch(array $lines, array $lead): array {
		$calculated = $this->leadValue(lines: $lines);
		$patch      = ['calculatedValue' => $calculated];
		if ($this->followsLines(lead: $lead) === true) {
			$patch['value'] = $calculated;
		}

		return $patch;
	}//end leadPatch()

	/**
	 * Whether a lead's value follows its lines: it is empty or 0, no value was
	 * calculated before, or it still equals the last calculated value.
	 *
	 * @param array<string, mixed> $lead The lead as stored.
	 *
	 * @return bool True when the value follows the lines.
	 */
	private function followsLines(array $lead): bool {
		$value    = ($lead['value'] ?? null);
		$previous = ($lead['calculatedValue'] ?? null);
		if (is_numeric($value) === false || (float)$value === 0.0 || is_numeric($previous) === false) {
			return true;
		}

		return round((float)$value, 2) === round((float)$previous, 2);
	}//end followsLines()
}//end class
