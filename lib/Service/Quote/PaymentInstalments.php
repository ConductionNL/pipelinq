<?php

/**
 * Pipelinq PaymentInstalments.
 *
 * A quote's payment term in percentages, as instalments with their amounts.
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
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

/**
 * Parses "30% bij opdracht, 70% na oplevering" into instalments that add up to the total.
 * Only the strict form is accepted; anything else yields no instalments, so no amount is invented.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
 */
final class PaymentInstalments {

	/**
	 * One part: a percentage, then the moment it is due.
	 *
	 * @var string
	 */
	private const PART = '/^(\d{1,3}(?:[.,]\d{1,2})?)\s*%\s*(\S.*)$/u';

	/**
	 * The instalments of a term, or an empty list when the term is not in percentages adding up to 100.
	 *
	 * @param string $term  The payment term as written on the quote.
	 * @param float  $total The total including VAT.
	 *
	 * @return list<array{percent: float, moment: string, amount: float}> The instalments, in the term's order.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
	 */
	public function parse(string $term, float $total): array {
		$parts = self::parts(term: $term);
		if ($parts === []) {
			return [];
		}

		// Percentages in hundredths, so 33.33 + 33.33 + 33.34 compares exactly.
		if (array_sum(array_column($parts, 'hundredths')) !== 10000) {
			return [];
		}

		return self::shares(parts: $parts, totalCents: (int) round($total * 100.0));
	}//end parse()

	/**
	 * Split a total over the parts; the last part takes the rounding remainder.
	 *
	 * @param list<array{hundredths: int, moment: string}> $parts      The parts.
	 * @param int                                          $totalCents The total in cents.
	 *
	 * @return list<array{percent: float, moment: string, amount: float}>
	 */
	private static function shares(array $parts, int $totalCents): array {
		$cents  = self::centsOf(parts: $parts, totalCents: $totalCents);
		$result = [];
		foreach ($parts as $index => $part) {
			$result[] = [
				'percent' => ((float) $part['hundredths'] / 100.0),
				'moment'  => $part['moment'],
				'amount'  => ((float) $cents[$index] / 100.0),
			];
		}

		return $result;
	}//end shares()

	/**
	 * The cents of each part; the last part takes the rounding remainder.
	 *
	 * @param list<array{hundredths: int, moment: string}> $parts      The parts.
	 * @param int                                          $totalCents The total in cents.
	 *
	 * @return list<int>
	 */
	private static function centsOf(array $parts, int $totalCents): array {
		$left  = $totalCents;
		$last  = (count($parts) - 1);
		$cents = [];
		foreach ($parts as $index => $part) {
			$own = $left;
			if ($index !== $last) {
				$own   = (int) round($totalCents * $part['hundredths'] / 10000, 0, PHP_ROUND_HALF_UP);
				$left -= $own;
			}

			$cents[] = $own;
		}

		return $cents;
	}//end centsOf()

	/**
	 * The term split into its parts; empty when one part is not "N% moment" or there are fewer than one.
	 *
	 * @param string $term The payment term.
	 *
	 * @return list<array{hundredths: int, moment: string}> The parts.
	 */
	private static function parts(string $term): array {
		$term = trim($term);
		if ($term === '') {
			return [];
		}

		// A comma followed by a digit is a decimal comma (33,33%), not a separator.
		$pieces = preg_split('/\s*,(?!\d)\s*|\s+en\s+|\s+and\s+/u', $term);
		if ($pieces === false) {
			return [];
		}

		$parts = [];
		foreach ($pieces as $piece) {
			$part = self::partOf(piece: $piece);
			if ($part === null) {
				return [];
			}

			$parts[] = $part;
		}

		return $parts;
	}//end parts()

	/**
	 * One "N% moment" piece of a term; null when it does not match or the percentage is not positive.
	 *
	 * @param string $piece One piece of the term.
	 *
	 * @return array{hundredths: int, moment: string}|null The part.
	 */
	private static function partOf(string $piece): ?array {
		if (preg_match(self::PART, trim($piece), $match) !== 1) {
			return null;
		}

		$hundredths = (int) round(((float) str_replace(',', '.', $match[1])) * 100.0);
		if ($hundredths <= 0) {
			return null;
		}

		return ['hundredths' => $hundredths, 'moment' => trim($match[2])];
	}//end partOf()
}//end class
