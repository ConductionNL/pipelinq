<?php

/**
 * Lead product line scenarios: a typed price stays and the catalogue never reprices a saved line.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-product-link/spec.md#scenario-override-unit-price-on-line-item
 * @spec openspec/specs/lead-product-link/spec.md#scenario-product-price-drift-tracking
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LinePricing;

use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ProductCatalogServiceInterface;
use OCA\Pipelinq\Service\LinePricing\LeadLinePricer;
use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What the server does with a lead line's price when the line or the catalogue changes.
 */
#[CoversClass(\OCA\Pipelinq\Service\LinePricing\LeadLinePricer::class)]
#[CoversClass(\OCA\Pipelinq\Service\LineTotals\LineTotalMath::class)]
class LeadProductLineScenariosTest extends TestCase {

	/** @var ProductCatalogServiceInterface&MockObject */
	private $catalog;

	/** @var CallerObjectReaderInterface&MockObject */
	private $reader;

	/**
	 * The catalogue product, whose price a test can change.
	 *
	 * @var array<string, mixed>
	 */
	private array $product = ['id' => 'p-1', 'name' => 'Licentie', 'unitPrice' => 500];

	/**
	 * Build the pricer's collaborators over the catalogue product.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->catalog = $this->createMock(originalClassName: ProductCatalogServiceInterface::class);
		$reader        = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$reader->method('read')->willReturnCallback(
			function (string $id, string $schemaKey): ?array {
				if ($schemaKey === 'product_schema' && $id === 'p-1') {
					return $this->product;
				}

				return null;
			}
		);
		$this->reader = $reader;
	}//end setUp()

	/**
	 * Typing a new price saves it as typed, marks it, recalculates the total and leaves the product price alone.
	 *
	 * @return void
	 */
	public function testATypedLinePriceIsKeptAndTheTotalFollowsItWhileTheProductKeepsItsPrice(): void {
		$this->catalog->method('resolveEffectivePrice')->willReturn(['unitPrice' => 500.0, 'source' => 'base']);
		$old  = ['lead' => 'l-1', 'product' => 'p-1', 'quantity' => 5, 'unitPrice' => 500.0, 'discount' => 10, 'priceSource' => 'base'];
		$line = ['unitPrice' => 90.0] + $old;

		$figures = (new LeadLinePricer(catalog: $this->catalog, reader: $this->reader))->figures(line: $line, old: $old);

		// The pricer adds a marker only: no unitPrice key, so the typed 90 is what is saved.
		$this->assertSame(expected: ['priceSource' => 'manual', 'priceListTitle' => null], actual: $figures);
		$this->assertArrayNotHasKey(key: 'unitPrice', array: $figures);
		// The total uses the percentage formula on the typed price: 5 * 90 * (1 - 10 / 100).
		$this->assertSame(expected: 405.0, actual: (new LineTotalMath())->quoteLineTotal(line: $line));
		// The catalogue product keeps its own price.
		$this->assertSame(expected: 500, actual: $this->product['unitPrice']);
	}//end testATypedLinePriceIsKeptAndTheTotalFollowsItWhileTheProductKeepsItsPrice()

	/**
	 * A line created at 500 keeps 500 when the catalogue price becomes 600: saving the line again does not reprice it.
	 *
	 * @return void
	 */
	public function testALineKeepsItsOriginalPriceWhenTheCatalogPriceChanges(): void {
		$this->catalog->expects($this->never())->method('resolveEffectivePrice');
		$line = ['lead' => 'l-1', 'product' => 'p-1', 'quantity' => 1, 'unitPrice' => 500.0, 'priceSource' => 'base'];

		$this->product['unitPrice'] = 600;

		$figures = (new LeadLinePricer(catalog: $this->catalog, reader: $this->reader))->figures(line: ['notes' => 'annual'] + $line, old: $line);

		$this->assertSame(expected: [], actual: $figures);
		$this->assertSame(expected: 500.0, actual: (new LineTotalMath())->quoteLineTotal(line: $line));
	}//end testALineKeepsItsOriginalPriceWhenTheCatalogPriceChanges()

	/**
	 * Two lines of the spec's example total 4,500 and 1,000, and the lead value follows them to 5,500
	 * on its own while the value was never typed over.
	 *
	 * @spec openspec/specs/lead-management/spec.md#scenario-calculate-lead-value-from-line-items
	 *
	 * @return void
	 */
	public function testALeadValueIsTheSumOfItsLineTotalsAndFollowsThemWhenNotTypedOver(): void {
		$math  = new LineTotalMath();
		$cloud = $math->quoteLineTotal(line: ['quantity' => 10, 'unitPrice' => 500, 'discount' => 10]);
		$setup = $math->quoteLineTotal(line: ['quantity' => 1, 'unitPrice' => 1000, 'discount' => 0]);

		$this->assertSame(expected: 4500.0, actual: $cloud);
		$this->assertSame(expected: 1000.0, actual: $setup);

		$lines = [['total' => $cloud], ['total' => $setup]];
		$this->assertSame(expected: 5500.0, actual: $math->leadValue(lines: $lines));
		// A lead whose value was never typed over takes the sum without being asked.
		$this->assertSame(
			expected: ['calculatedValue' => 5500.0, 'value' => 5500.0],
			actual: $math->leadPatch(lines: $lines, lead: ['value' => 0])
		);
	}//end testALeadValueIsTheSumOfItsLineTotalsAndFollowsThemWhenNotTypedOver()
}//end class
