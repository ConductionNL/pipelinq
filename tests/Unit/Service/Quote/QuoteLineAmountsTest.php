<?php

/**
 * Unit tests for the QuoteLineAmounts trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteLineAmounts;
use OCA\Pipelinq\Util\StoredReference;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * A host class for the trait: the reference reader the trait expects reads a string.
 */
final class QuoteLineAmountsProbe {
	use QuoteLineAmounts;

	/**
	 * Call one of the trait's static helpers.
	 *
	 * @param string $name The helper.
	 * @param mixed  $arg  Its argument.
	 *
	 * @return mixed
	 */
	public static function call(string $name, mixed $arg): mixed {
		return self::$name($arg);
	}//end call()

	/**
	 * The host's reference reader: a string value is the reference.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string
	 */
	private static function reference(mixed $value): string {
		return (is_string($value) === true) ? $value : '';
	}//end reference()
}//end class

/**
 * A host with the reference reader the real users take from StoredReference.
 */
final class QuoteLineAmountsStoredReferenceProbe {
	use QuoteLineAmounts;
	use StoredReference;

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
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
#[CoversTrait(\OCA\Pipelinq\Service\Quote\QuoteLineAmounts::class)]
#[UsesTrait(\OCA\Pipelinq\Util\StoredReference::class)]
final class QuoteLineAmountsTest extends TestCase {

	/**
	 * Recurring lines add to monthly, every other kind to once, and bundle quantities to hours.
	 *
	 * @return void
	 */
	public function testSumsSplitByBillingKind(): void {
		$sums = QuoteLineAmountsProbe::call('sums', [
			['kind' => 'recurringMonthly', 'total' => 10.005],
			['kind' => 'recurringMonthly', 'quantity' => 2, 'unitPrice' => 5],
			['kind' => 'catalogue', 'total' => 100],
			['kind' => 'hoursBundle', 'quantity' => 8, 'unitPrice' => 90],
			['name' => 'own line without a kind', 'quantity' => 3, 'unitPrice' => 1.5],
		]);

		$this->assertSame(['monthly' => 20.01, 'oneOff' => 824.5, 'hours' => 8.0], $sums);
	}//end testSumsSplitByBillingKind()

	/**
	 * No lines sum to zero in every bucket.
	 *
	 * @return void
	 */
	public function testNoLinesSumToZero(): void {
		$this->assertSame(['monthly' => 0.0, 'oneOff' => 0.0, 'hours' => 0.0], QuoteLineAmountsProbe::call('sums', []));
	}//end testNoLinesSumToZero()

	/**
	 * A stored total wins over quantity times price; without one the product is used, with defaults.
	 *
	 * @return void
	 */
	public function testLineTotalPrefersTheStoredTotal(): void {
		$this->assertSame(50.0, QuoteLineAmountsProbe::call('lineTotal', ['total' => '50', 'quantity' => 9, 'unitPrice' => 9]));
		$this->assertSame(0.0, QuoteLineAmountsProbe::call('lineTotal', ['total' => 0, 'quantity' => 9, 'unitPrice' => 9]));
		$this->assertSame(12.0, QuoteLineAmountsProbe::call('lineTotal', ['total' => 'n/a', 'quantity' => 4, 'unitPrice' => 3]));
		$this->assertSame(7.0, QuoteLineAmountsProbe::call('lineTotal', ['unitPrice' => 7]));
		$this->assertSame(0.0, QuoteLineAmountsProbe::call('lineTotal', []));
	}//end testLineTotalPrefersTheStoredTotal()

	/**
	 * Only a numeric value counts as a number.
	 *
	 * @return void
	 */
	public function testNumberIsZeroForNonNumeric(): void {
		$this->assertSame(3.5, QuoteLineAmountsProbe::call('number', '3.5'));
		$this->assertSame(0.0, QuoteLineAmountsProbe::call('number', 'abc'));
		$this->assertSame(0.0, QuoteLineAmountsProbe::call('number', null));
	}//end testNumberIsZeroForNonNumeric()

	/**
	 * Only a recurring monthly line is monthly.
	 *
	 * @return void
	 */
	public function testBucketIsMonthlyOnlyForRecurringLines(): void {
		$this->assertSame('monthly', QuoteLineAmountsProbe::call('bucket', ['kind' => 'recurringMonthly']));
		$this->assertSame('oneOff', QuoteLineAmountsProbe::call('bucket', ['kind' => 'hoursBundle']));
		$this->assertSame('oneOff', QuoteLineAmountsProbe::call('bucket', []));
	}//end testBucketIsMonthlyOnlyForRecurringLines()

	/**
	 * A line's description is its trimmed name, else its trimmed description.
	 *
	 * @return void
	 */
	public function testLineDescriptionFallsBackToDescription(): void {
		$this->assertSame('Setup', QuoteLineAmountsProbe::call('lineDescription', ['name' => '  Setup ', 'description' => 'Other']));
		$this->assertSame('Other', QuoteLineAmountsProbe::call('lineDescription', ['name' => '   ', 'description' => ' Other ']));
		$this->assertSame('', QuoteLineAmountsProbe::call('lineDescription', []));
	}//end testLineDescriptionFallsBackToDescription()

	/**
	 * A line item carries its description, quantity and price, and the product reference only when there is one.
	 *
	 * @return void
	 */
	public function testLineItemAddsTheProductReferenceOnlyWhenSet(): void {
		$withProduct = QuoteLineAmountsProbe::call('lineItem', ['name' => 'Seat', 'quantity' => '2', 'unitPrice' => '9.5', 'product' => 'prod-1']);
		$this->assertSame(['description' => 'Seat', 'quantity' => 2.0, 'unitValue' => 9.5, 'productRef' => 'prod-1'], $withProduct);

		$without = QuoteLineAmountsProbe::call('lineItem', ['description' => 'Custom']);
		$this->assertSame(['description' => 'Custom', 'quantity' => 1.0, 'unitValue' => 0.0], $without);
	}//end testLineItemAddsTheProductReferenceOnlyWhenSet()

	/**
	 * The product reference is read from an object id, or from a string, trimmed.
	 *
	 * @return void
	 */
	public function testTheProductReferenceIsReadLikeTheContractDoes(): void {
		$this->assertSame(
			['description' => 'Support plan', 'quantity' => 2.0, 'unitValue' => 49.95, 'productRef' => 'p-1'],
			QuoteLineAmountsStoredReferenceProbe::itemOf(
				['name' => ' Support plan ', 'description' => 'ignored', 'quantity' => 2, 'unitPrice' => 49.95, 'product' => ['id' => 'p-1']]
			)
		);
		$this->assertSame(
			['description' => 'Setup', 'quantity' => 1.0, 'unitValue' => 0.0, 'productRef' => 'p-2'],
			QuoteLineAmountsStoredReferenceProbe::itemOf(['name' => '  ', 'description' => ' Setup ', 'product' => ' p-2 '])
		);
	}//end testTheProductReferenceIsReadLikeTheContractDoes()

	/**
	 * A product that names no id gets no product reference.
	 *
	 * @return void
	 */
	public function testAProductWithoutAnIdHasNoReference(): void {
		$this->assertArrayNotHasKey('productRef', QuoteLineAmountsStoredReferenceProbe::itemOf(['product' => ['name' => 'no id']]));
		$this->assertArrayNotHasKey('productRef', QuoteLineAmountsStoredReferenceProbe::itemOf(['product' => 42]));
	}//end testAProductWithoutAnIdHasNoReference()
}//end class
