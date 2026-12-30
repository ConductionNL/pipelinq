<?php

/**
 * PaymentInstalments: a payment term in percentages as instalments.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\PaymentInstalments;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The board's thirty/seventy, three parts, rounding to the cent, and the terms that stay text.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\PaymentInstalments::class)]
final class PaymentInstalmentsTest extends TestCase {

	/**
	 * Board DocOfferte: 30% and 70% of EUR 4.750.
	 *
	 * @return void
	 */
	public function testThirtySeventy(): void {
		$this->assertSame(
			expected: [
				['percent' => 30.0, 'moment' => 'bij opdracht', 'amount' => 1425.0],
				['percent' => 70.0, 'moment' => 'na oplevering', 'amount' => 3325.0],
			],
			actual: (new PaymentInstalments())->parse(term: '30% bij opdracht, 70% na oplevering', total: 4750.0)
		);
	}//end testThirtySeventy()

	/**
	 * Three parts, separated by a comma and "en".
	 *
	 * @return void
	 */
	public function testThreeParts(): void {
		$result = (new PaymentInstalments())->parse(term: '30% bij opdracht, 40% na montage en 30% na oplevering', total: 29800.0);
		$this->assertSame(expected: [8940.0, 11920.0, 8940.0], actual: array_column($result, 'amount'));
		$this->assertSame(expected: ['bij opdracht', 'na montage', 'na oplevering'], actual: array_column($result, 'moment'));
	}//end testThreeParts()

	/**
	 * Amounts are rounded to the cent and the last one takes the remainder.
	 *
	 * @return void
	 */
	public function testTheLastInstalmentTakesTheRoundingCent(): void {
		$result = (new PaymentInstalments())->parse(term: '33,33% vooraf, 33,33% halverwege, 33,34% na afloop', total: 100.01);
		$this->assertSame(expected: [33.33, 33.33, 33.35], actual: array_column($result, 'amount'));
		$this->assertSame(expected: 10001, actual: (int) round(array_sum(array_column($result, 'amount')) * 100));
	}//end testTheLastInstalmentTakesTheRoundingCent()

	/**
	 * Terms that are not percentages adding up to 100 give no instalments.
	 *
	 * @return void
	 */
	public function testOtherTermsStayText(): void {
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: 'binnen 14 dagen na oplevering', total: 4750.0));
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: '30% bij opdracht, 60% na oplevering', total: 4750.0));
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: '30% bij opdracht, de rest na oplevering', total: 4750.0));
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: '100%', total: 4750.0));
		// A zero part adds up to 100% but is no instalment.
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: '0% bij opdracht, 100% na oplevering', total: 4750.0));
		$this->assertSame(expected: [], actual: (new PaymentInstalments())->parse(term: '', total: 4750.0));
	}//end testOtherTermsStayText()

	/**
	 * A single instalment of the whole total.
	 *
	 * @return void
	 */
	public function testOneInstalment(): void {
		$this->assertSame(
			expected: [['percent' => 100.0, 'moment' => 'na oplevering', 'amount' => 212000.0]],
			actual: (new PaymentInstalments())->parse(term: '100% na oplevering', total: 212000.0)
		);
	}//end testOneInstalment()
}//end class
