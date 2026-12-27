<?php

/**
 * QuoteLineAmounts: a quote's sums per billing kind and the contract line item of each line.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteLineAmounts;
use OCA\Pipelinq\Util\StoredReference;
use PHPUnit\Framework\TestCase;

/**
 * Opens the trait's private helpers, with the reference() its users take from StoredReference.
 */
final class QuoteLineAmountsHarness {
	use QuoteLineAmounts;
	use StoredReference;

	/**
	 * The sums of the lines.
	 *
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array{monthly: float, oneOff: float, hours: float}
	 */
	public static function sumsOf(array $lines): array {
		return self::sums(lines: $lines);
	}//end sumsOf()

	/**
	 * The contract line item of a line.
	 *
	 * @param array<string, mixed> $line The quote line.
	 *
	 * @return array<string, mixed>
	 */
	public static function itemOf(array $line): array {
		return self::lineItem(line: $line);
	}//end itemOf()
}//end class

/**
 * Quote-to-order conversion: what a quote's lines add up to and what each becomes on the contract.
 */
class QuoteLineAmountsTest extends TestCase {

	/**
	 * Recurring lines add to monthly, every other kind to once, and an hours bundle also adds its hours.
	 *
	 * @return void
	 */
	public function testLinesAddToTheirBillingKind(): void {
		$sums = QuoteLineAmountsHarness::sumsOf(
			lines: [
				['kind' => 'recurringMonthly', 'quantity' => 2, 'unitPrice' => 49.95],
				['kind' => 'oneOff', 'quantity' => 1, 'unitPrice' => 250],
				['kind' => 'hoursBundle', 'quantity' => 10, 'unitPrice' => 95],
				['quantity' => 3, 'unitPrice' => '12.50'],
			]
		);

		$this->assertSame(['monthly' => 99.9, 'oneOff' => 1237.5, 'hours' => 10.0], $sums);
	}//end testLinesAddToTheirBillingKind()

	/**
	 * A stored total wins over quantity times unit price; a missing quantity counts as 1, a missing or non-numeric value otherwise as 0.
	 *
	 * @return void
	 */
	public function testAStoredTotalWinsAndMissingValuesDefault(): void {
		$sums = QuoteLineAmountsHarness::sumsOf(
			lines: [
				['kind' => 'oneOff', 'quantity' => 4, 'unitPrice' => 10, 'total' => '35.00'],
				['kind' => 'oneOff', 'unitPrice' => 20],
				['kind' => 'oneOff', 'quantity' => 'many', 'unitPrice' => 'free'],
				['kind' => 'hoursBundle', 'quantity' => 'n/a', 'total' => 100],
			]
		);

		$this->assertSame(['monthly' => 0.0, 'oneOff' => 155.0, 'hours' => 0.0], $sums);
	}//end testAStoredTotalWinsAndMissingValuesDefault()

	/**
	 * The sums are rounded to cents; no lines add up to zero.
	 *
	 * @return void
	 */
	public function testSumsAreRoundedToCents(): void {
		$this->assertSame(
			['monthly' => 0.3, 'oneOff' => 0.0, 'hours' => 0.0],
			QuoteLineAmountsHarness::sumsOf(lines: [['kind' => 'recurringMonthly', 'quantity' => 3, 'unitPrice' => 0.1]])
		);
		$this->assertSame(['monthly' => 0.0, 'oneOff' => 0.0, 'hours' => 0.0], QuoteLineAmountsHarness::sumsOf(lines: []));
	}//end testSumsAreRoundedToCents()

	/**
	 * A line item carries the name (else the description), the quantity, the unit value and the product reference.
	 *
	 * @return void
	 */
	public function testALineBecomesAContractLineItem(): void {
		$this->assertSame(
			['description' => 'Support plan', 'quantity' => 2.0, 'unitValue' => 49.95, 'productRef' => 'p-1'],
			QuoteLineAmountsHarness::itemOf(
				line: ['name' => ' Support plan ', 'description' => 'ignored', 'quantity' => 2, 'unitPrice' => 49.95, 'product' => ['id' => 'p-1']]
			)
		);
		$this->assertSame(
			['description' => 'Setup', 'quantity' => 1.0, 'unitValue' => 0.0, 'productRef' => 'p-2'],
			QuoteLineAmountsHarness::itemOf(line: ['name' => '  ', 'description' => ' Setup ', 'product' => ' p-2 '])
		);
	}//end testALineBecomesAContractLineItem()

	/**
	 * A line without a product, or with one that names no id, gets no product reference.
	 *
	 * @return void
	 */
	public function testALineWithoutAProductHasNoReference(): void {
		$this->assertSame(
			['description' => '', 'quantity' => 1.0, 'unitValue' => 0.0],
			QuoteLineAmountsHarness::itemOf(line: [])
		);
		$this->assertArrayNotHasKey('productRef', QuoteLineAmountsHarness::itemOf(line: ['product' => ['name' => 'no id']]));
		$this->assertArrayNotHasKey('productRef', QuoteLineAmountsHarness::itemOf(line: ['product' => 42]));
	}//end testALineWithoutAProductHasNoReference()
}//end class
