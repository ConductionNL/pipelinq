<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/line-totals-roll-up/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LineTotals;

use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use PHPUnit\Framework\TestCase;

/**
 * The quote and lead arithmetic.
 */
class LineTotalMathTest extends TestCase {
	public function testQuoteLineTotalTakesOffThePercentDiscount(): void {
		$this->assertSame(180.0, (new LineTotalMath())->quoteLineTotal(line: ['quantity' => 2, 'unitPrice' => 100, 'discount' => 10]));
	}

	public function testQuoteLineTotalIgnoresAStoredTotal(): void {
		$this->assertSame(45.0, (new LineTotalMath())->quoteLineTotal(line: ['quantity' => 1, 'unitPrice' => 45, 'total' => 999]));
	}

	public function testQuoteTotalsAtTheQuotesVatRate(): void {
		$lines  = [['quantity' => 2, 'unitPrice' => 100, 'discount' => 10], ['quantity' => 1, 'unitPrice' => 45]];
		$totals = (new LineTotalMath())->quoteTotals(lines: $lines, vatRate: 21);
		$this->assertSame(['subtotal' => 225.0, 'vatAmount' => 47.25, 'total' => 272.25], $totals);
	}

	/**
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-tax-rate-flexibility
	 */
	public function testALinesOwnRateOverridesTheQuotesRate(): void {
		$lines  = [['quantity' => 1, 'unitPrice' => 1000], ['quantity' => 1, 'unitPrice' => 500, 'vatRate' => 9]];
		$totals = (new LineTotalMath())->quoteTotals(lines: $lines, vatRate: 21);
		$this->assertSame(['subtotal' => 1500.0, 'vatAmount' => 255.0, 'total' => 1755.0], $totals);
	}

	public function testAnEmptyLineRateFallsBackToTheQuotesRate(): void {
		$totals = (new LineTotalMath())->quoteTotals(lines: [['quantity' => 1, 'unitPrice' => 100, 'vatRate' => '']], vatRate: 21);
		$this->assertSame(['subtotal' => 100.0, 'vatAmount' => 21.0, 'total' => 121.0], $totals);
	}

	public function testTheVatIsRoundedPerRate(): void {
		// 0.05 at 9% is 0.0045 and 0.05 at 21% is 0.0105: per rate 0.00 + 0.01.
		$lines  = [['quantity' => 1, 'unitPrice' => 0.05, 'vatRate' => 9], ['quantity' => 1, 'unitPrice' => 0.05]];
		$this->assertSame(0.01, (new LineTotalMath())->quoteTotals(lines: $lines, vatRate: 21)['vatAmount']);
	}

	/**
	 * Two rates: 1000 at 21% and 500 at 9% give VAT 210.00 and 45.00, lowest rate first.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-two-rates
	 */
	public function testTheVatIsBrokenDownPerRateLowestFirst(): void {
		$math  = new LineTotalMath();
		$lines = [['quantity' => 1, 'unitPrice' => 1000], ['quantity' => 1, 'unitPrice' => 500, 'vatRate' => 9]];
		$this->assertSame([['rate' => 9.0, 'amount' => 45.0], ['rate' => 21.0, 'amount' => 210.0]], $math->vatBreakdown(lines: $lines, vatRate: 21));
		$this->assertSame(['subtotal' => 1500.0, 'vatAmount' => 255.0, 'total' => 1755.0], $math->quoteTotals(lines: $lines, vatRate: 21));
	}

	public function testAQuoteAtOneRateHasNoBreakdown(): void {
		$math = new LineTotalMath();
		$this->assertSame([], $math->vatBreakdown(lines: [['quantity' => 2, 'unitPrice' => 10], ['quantity' => 1, 'unitPrice' => 5, 'vatRate' => 21]], vatRate: 21));
		$this->assertSame([], $math->vatBreakdown(lines: [], vatRate: 21));
	}

	public function testTheVatLabelNamesEveryRateLowestFirst(): void {
		$math  = new LineTotalMath();
		$lines = [['quantity' => 1, 'unitPrice' => 1, 'vatRate' => 21], ['quantity' => 1, 'unitPrice' => 1, 'vatRate' => 0], ['quantity' => 1, 'unitPrice' => 1, 'vatRate' => 9]];
		$this->assertSame('0%, 9%, 21%', $math->vatLabel(lines: $lines, vatRate: 21));
		$this->assertSame('21%', $math->vatLabel(lines: [['quantity' => 1, 'unitPrice' => 1]], vatRate: 21.0));
		$this->assertSame('5.5%', $math->vatLabel(lines: [], vatRate: 5.5));
	}

	public function testQuoteWithoutLinesIsZero(): void {
		$this->assertSame(['subtotal' => 0.0, 'vatAmount' => 0.0, 'total' => 0.0], (new LineTotalMath())->quoteTotals(lines: [], vatRate: 9));
	}

	public function testLeadValueSumsTheServerLineTotals(): void {
		$this->assertSame(3150.5, (new LineTotalMath())->leadValue(lines: [['total' => 3000], ['total' => '150.5'], []]));
	}

	public function testALeadValueFollowsTheLinesUntilItIsTypedOver(): void {
		$math = new LineTotalMath();
		$this->assertSame(['calculatedValue' => 3000.0, 'value' => 3000.0], $math->leadPatch(lines: [['total' => 3000]], lead: []));
		$this->assertSame(['calculatedValue' => 3200.0, 'value' => 3200.0], $math->leadPatch(lines: [['total' => 3200]], lead: ['value' => 3000, 'calculatedValue' => 3000]));
		$this->assertSame(['calculatedValue' => 3200.0, 'value' => 3200.0], $math->leadPatch(lines: [['total' => 3200]], lead: ['value' => 5000]));
	}

	public function testATypedOverValueStays(): void {
		$patch = (new LineTotalMath())->leadPatch(lines: [['total' => 3200]], lead: ['value' => 6000, 'calculatedValue' => 3000]);
		$this->assertSame(['calculatedValue' => 3200.0], $patch);
	}
}
