<?php

/**
 * Unit tests for ReceiptLayout.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReceiptLayout;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReceiptLayout.
 */
class ReceiptLayoutTest extends TestCase {

	/**
	 * A row fills the width, the value right-aligned.
	 *
	 * @return void
	 */
	public function testRowFillsTheWidth(): void {
		$layout = new ReceiptLayout(width: 12, invoice: false);

		$this->assertSame(expected: 'Total  €1,00', actual: $layout->row(left: 'Total', right: '€1,00'));
		$this->assertFalse(condition: $layout->invoice);
	}//end testRowFillsTheWidth()

	/**
	 * A row too long for the width keeps one space between label and value.
	 *
	 * @return void
	 */
	public function testOverlongRowKeepsOneSpace(): void {
		$layout = new ReceiptLayout(width: 4, invoice: true);

		$this->assertSame(expected: 'Subtotal €10,00', actual: $layout->row(left: 'Subtotal', right: '€10,00'));
	}//end testOverlongRowKeepsOneSpace()

	/**
	 * A long label wraps and the value stays right-aligned on the first line.
	 *
	 * @return void
	 */
	public function testLongLabelWrapsWithinTheWidth(): void {
		$layout = new ReceiptLayout(width: 20, invoice: false);

		$lines = $layout->wrappedRow(left: 'Organic coffee beans dark roast x2', right: '€12,50');

		$this->assertSame(expected: ['Organic       €12,50', 'coffee beans dark', 'roast x2'], actual: $lines);
	}//end testLongLabelWrapsWithinTheWidth()

	/**
	 * No wrapped line is wider than the layout width, at 32, 42 and 80 columns.
	 *
	 * @return void
	 */
	public function testNoWrappedLineExceedsTheWidth(): void {
		$label = str_repeat('Handgemaakte kaasplank met noten ', 5) . 'Averyveryveryveryveryveryveryveryveryverylongword' . ' x3';

		foreach ([32, 42, 80] as $width) {
			$layout = new ReceiptLayout(width: $width, invoice: false);
			$lines  = $layout->wrappedRow(left: $label, right: '€123,45');

			$this->assertGreaterThan(expected: 1, actual: count($lines));
			foreach ($lines as $line) {
				$this->assertLessThanOrEqual(expected: $width, actual: mb_strlen($line));
			}

			$this->assertStringEndsWith(suffix: '€123,45', string: $lines[0]);
			$this->assertSame(expected: $width, actual: mb_strlen($lines[0]));
		}
	}//end testNoWrappedLineExceedsTheWidth()

	/**
	 * A label that fits stays on one line, as row() would write it.
	 *
	 * @return void
	 */
	public function testShortLabelStaysOnOneLine(): void {
		$layout = new ReceiptLayout(width: 12, invoice: false);

		$this->assertSame(expected: ['Total  €1,00'], actual: $layout->wrappedRow(left: 'Total', right: '€1,00'));
	}//end testShortLabelStaysOnOneLine()
}//end class
