<?php

/**
 * Pipelinq marketing: the A/B test arithmetic of the blast performance overview.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * The click figures of one variant, a 2x2 chi-square p-value over two
 * variants and which variant clicked better. A port of
 * `src/services/abTest.js`, which the browser used; the parity tests hold
 * both to the same answers.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
final class AbTestStatistics {
	/**
	 * Delivered, clicked and click rate of one variant blast.
	 *
	 * @param array<string, mixed> $blast The variant blast.
	 *
	 * @return array{delivered: int, clicked: int, clickRate: float}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function variantStats(array $blast): array {
		$totals = $blast['totals'] ?? [];
		if (is_array($totals) === false) {
			$totals = [];
		}

		$delivered = (int)($totals['delivered'] ?? 0);
		$clicked   = (int)($totals['clicked'] ?? 0);

		return [
			'delivered' => $delivered,
			'clicked' => $clicked,
			'clickRate' => $this->rate(count: $clicked, delivered: $delivered),
		];
	}//end variantStats()

	/**
	 * A count per delivered message, or 0 when nothing was delivered.
	 *
	 * @param int $count     The opens or clicks.
	 * @param int $delivered The delivered messages.
	 *
	 * @return float The rate.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function rate(int $count, int $delivered): float {
		if ($delivered <= 0) {
			return 0.0;
		}

		return $count / $delivered;
	}//end rate()

	/**
	 * Abramowitz-Stegun 7.1.26 approximation of erfc(x), good to about 1.5e-7.
	 *
	 * @param float $x The input.
	 *
	 * @return float erfc(x).
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function erfc(float $x): float {
		if ($x < 0.0) {
			return 2.0 - $this->erfc(x: -$x);
		}

		$t    = 1.0 / (1.0 + 0.3275911 * $x);
		$poly = ((((1.061405429 * $t - 1.453152027) * $t + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t;

		return $poly * exp(-$x * $x);
	}//end erfc()

	/**
	 * Pearson chi-square p-value (one degree of freedom) on clicks against
	 * non-clicks for two variants, or null when the table is degenerate.
	 *
	 * @param int $aClicks    Variant A clicks.
	 * @param int $aDelivered Variant A delivered.
	 * @param int $bClicks    Variant B clicks.
	 * @param int $bDelivered Variant B delivered.
	 *
	 * @return float|null The p-value.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function chiSquarePValue(int $aClicks, int $aDelivered, int $bClicks, int $bDelivered): ?float {
		$a = ['clicks' => $aClicks, 'delivered' => $aDelivered, 'non' => ($aDelivered - $aClicks)];
		$b = ['clicks' => $bClicks, 'delivered' => $bDelivered, 'non' => ($bDelivered - $bClicks)];
		if ($this->isUsableTable(a: $a, b: $b) === false) {
			return null;
		}

		return $this->erfc(x: sqrt($this->chiSquare(a: $a, b: $b) / 2.0));
	}//end chiSquarePValue()

	/**
	 * The variant with the higher click rate, or null on a tie.
	 *
	 * @param array{clickRate: float} $a Variant A stats.
	 * @param array{clickRate: float} $b Variant B stats.
	 *
	 * @return string|null 'a', 'b' or null.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function higherVariant(array $a, array $b): ?string {
		if ($a['clickRate'] === $b['clickRate']) {
			return null;
		}

		if ($b['clickRate'] > $a['clickRate']) {
			return 'b';
		}

		return 'a';
	}//end higherVariant()

	/**
	 * Whether both variants have deliveries, no more clicks than deliveries,
	 * and the table has both a click and a non-click column.
	 *
	 * @param array{clicks: int, delivered: int, non: int} $a Variant A's counts.
	 * @param array{clicks: int, delivered: int, non: int} $b Variant B's counts.
	 *
	 * @return bool Whether the table is usable.
	 */
	private function isUsableTable(array $a, array $b): bool {
		foreach ([$a, $b] as $variant) {
			if ($variant['delivered'] <= 0 || $variant['non'] < 0) {
				return false;
			}
		}

		return ($a['clicks'] + $b['clicks']) > 0 && ($a['non'] + $b['non']) > 0;
	}//end isUsableTable()

	/**
	 * Pearson's chi-square statistic over the four cells.
	 *
	 * @param array{clicks: int, delivered: int, non: int} $a Variant A's counts.
	 * @param array{clicks: int, delivered: int, non: int} $b Variant B's counts.
	 *
	 * @return float The statistic.
	 */
	private function chiSquare(array $a, array $b): float {
		$colClicks = (float)($a['clicks'] + $b['clicks']);
		$colNon    = (float)($a['non'] + $b['non']);
		$total     = (float)($a['delivered'] + $b['delivered']);
		$cells     = [
			[(float)$a['clicks'], ((float)$a['delivered'] * $colClicks) / $total],
			[(float)$a['non'], ((float)$a['delivered'] * $colNon) / $total],
			[(float)$b['clicks'], ((float)$b['delivered'] * $colClicks) / $total],
			[(float)$b['non'], ((float)$b['delivered'] * $colNon) / $total],
		];

		$sum = 0.0;
		foreach ($cells as [$observed, $expected]) {
			$sum += (($observed - $expected) ** 2) / $expected;
		}

		return $sum;
	}//end chiSquare()
}//end class
