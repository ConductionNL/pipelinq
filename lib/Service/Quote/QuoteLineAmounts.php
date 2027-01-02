<?php

/**
 * Pipelinq QuoteLineAmounts.
 *
 * What a quote's lines add up to per billing kind (monthly, once, hours of a
 * bundle), and the contract line item of each line.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

/**
 * Sums and line items of a quote's lines. The using class provides `reference()` (StoredReference).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
trait QuoteLineAmounts {

	/**
	 * The quote's sums per billing kind: monthly, once, and the hours of a bundle.
	 *
	 * A catalogue or own line counts as billed once: before quote kinds existed
	 * every quote was a single amount.
	 *
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array{monthly: float, oneOff: float, hours: float} The sums.
	 */
	private static function sums(array $lines): array {
		$sums = ['monthly' => 0.0, 'oneOff' => 0.0, 'hours' => 0.0];
		foreach ($lines as $line) {
			$sums[self::bucket(line: $line)] += self::lineTotal(line: $line);
			if (($line['kind'] ?? '') === 'hoursBundle') {
				$sums['hours'] += self::number(value: $line['quantity'] ?? 0);
			}
		}

		return array_map(static fn (float $sum): float => round($sum, 2), $sums);
	}//end sums()

	/**
	 * Which sum a line adds to: monthly for a recurring line, else once.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return string monthly or oneOff.
	 */
	private static function bucket(array $line): string {
		if (($line['kind'] ?? '') === 'recurringMonthly') {
			return 'monthly';
		}

		return 'oneOff';
	}//end bucket()

	/**
	 * A line's total: its stored total, else quantity times unit price.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return float The total.
	 */
	private static function lineTotal(array $line): float {
		if (is_numeric($line['total'] ?? null) === true) {
			return (float) $line['total'];
		}

		return self::number(value: $line['quantity'] ?? 1) * self::number(value: $line['unitPrice'] ?? 0);
	}//end lineTotal()

	/**
	 * A number, or 0.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float The number.
	 */
	private static function number(mixed $value): float {
		if (is_numeric($value) === true) {
			return (float) $value;
		}

		return 0.0;
	}//end number()

	/**
	 * The contract line item of one quote line.
	 *
	 * @param array<string, mixed> $line The quote line.
	 *
	 * @return array<string, mixed> The line item.
	 */
	private static function lineItem(array $line): array {
		$item    = [
			'description' => self::lineDescription(line: $line),
			'quantity'    => self::number(value: $line['quantity'] ?? 1),
			'unitValue'   => self::number(value: $line['unitPrice'] ?? 0),
		];
		$product = self::reference(value: $line['product'] ?? '');
		if ($product !== '') {
			$item['productRef'] = $product;
		}

		return $item;
	}//end lineItem()

	/**
	 * A line's description: its name, else its description.
	 *
	 * @param array<string, mixed> $line The quote line.
	 *
	 * @return string The description.
	 */
	private static function lineDescription(array $line): string {
		$name = trim((string) ($line['name'] ?? ''));
		if ($name !== '') {
			return $name;
		}

		return trim((string) ($line['description'] ?? ''));
	}//end lineDescription()
}//end trait
