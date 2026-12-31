<?php

/**
 * The product catalog's line figures: a percent discount and the lead's grand total.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\LineTotals
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LineTotals;

use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Uses the figures the product-catalog spec names: ten at 100.00 with 15 percent off is
 * 850.00, and lines of 500.00, 850.00 and 200.00 give a lead value of 1550.00.
 */
#[CoversClass(LineTotalMath::class)]
class ProductCatalogLineMathTest extends TestCase {

	/**
	 * Ten at 100.00 with 15 percent off total 850.00.
	 *
	 * @spec openspec/specs/product-catalog/spec.md#scenario-per-line-discount-application
	 *
	 * @return void
	 */
	public function testAFifteenPercentDiscountOnTenAtOneHundredTotalsEightHundredFifty(): void {
		$total = (new LineTotalMath())->quoteLineTotal(line: ['quantity' => 10, 'unitPrice' => 100.00, 'discount' => 15]);

		$this->assertSame(850.0, $total);
	}//end testAFifteenPercentDiscountOnTenAtOneHundredTotalsEightHundredFifty()

	/**
	 * Three lines of 500.00, 850.00 and 200.00 give a lead value of 1550.00.
	 *
	 * @spec openspec/specs/product-catalog/spec.md#scenario-grand-total-calculation-with-multiple-line-items
	 *
	 * @return void
	 */
	public function testThreeLinesGiveALeadValueOfFifteenHundredFifty(): void {
		$math  = new LineTotalMath();
		$lines = [
			['quantity' => 5, 'unitPrice' => 100.00],
			['quantity' => 10, 'unitPrice' => 100.00, 'discount' => 15],
			['quantity' => 1, 'unitPrice' => 200.00],
		];
		foreach ($lines as $index => $line) {
			$lines[$index]['total'] = $math->quoteLineTotal(line: $line);
		}

		$this->assertSame(1550.0, $math->leadValue(lines: $lines));
		$this->assertSame(['calculatedValue' => 1550.0, 'value' => 1550.0], $math->leadPatch(lines: $lines, lead: []));
	}//end testThreeLinesGiveALeadValueOfFifteenHundredFifty()

	/**
	 * A manual value that differs stays, and the calculated one is kept beside it for the hint.
	 *
	 * @spec openspec/specs/product-catalog/spec.md#scenario-grand-total-calculation-with-multiple-line-items
	 *
	 * @return void
	 */
	public function testAManualValueThatDiffersStaysBesideTheCalculatedTotal(): void {
		$lines = [['total' => 500.0], ['total' => 850.0], ['total' => 200.0]];
		$patch = (new LineTotalMath())->leadPatch(lines: $lines, lead: ['value' => 1800, 'calculatedValue' => 1200]);

		$this->assertSame(['calculatedValue' => 1550.0], $patch);
	}//end testAManualValueThatDiffersStaysBesideTheCalculatedTotal()
}//end class
