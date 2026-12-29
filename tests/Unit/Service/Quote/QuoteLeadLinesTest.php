<?php

/**
 * Unit tests for QuoteLeadLines.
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
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Quote\QuoteLeadLines;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A quote made from a lead takes over the lead's product lines on request.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteLeadLines::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteRefusedException::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class QuoteLeadLinesTest extends TestCase {
	/**
	 * The register config every test uses.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnMap([
			['pipelinq', 'register', '', false, 'reg'],
			['pipelinq', 'leadProduct_schema', '', false, 'lp'],
			['pipelinq', 'salesQuoteLine_schema', '', false, 'sql'],
		]);
		return $config;
	}//end config()

	/**
	 * An object service whose findAll answers per schema.
	 *
	 * @param array<int, array<string, mixed>> $leadLines  The lead's product lines.
	 * @param array<int, array<string, mixed>> $quoteLines The quote's lines.
	 *
	 * @return ObjectServiceInterface The service.
	 */
	private function objects(array $leadLines, array $quoteLines): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($leadLines, $quoteLines): array {
				if ($config['filters']['schema'] === 'lp') {
					return $leadLines;
				}

				return $quoteLines;
			}
		);
		return $objects;
	}//end objects()

	/**
	 * The lead id is read from a plain id or an expanded relation.
	 *
	 * @return void
	 */
	public function testTheLeadIsReadFromAnIdOrARelation(): void {
		$this->assertSame('l1', QuoteLeadLines::leadOf(quote: ['lead' => 'l1']));
		$this->assertSame('l2', QuoteLeadLines::leadOf(quote: ['lead' => ['id' => 'l2']]));
		$this->assertSame('', QuoteLeadLines::leadOf(quote: []));
		$this->assertSame('', QuoteLeadLines::leadOf(quote: ['lead' => 5]));
	}//end testTheLeadIsReadFromAnIdOrARelation()

	/**
	 * A lead product line becomes a catalogue line with its product, price, quantity and percent discount.
	 *
	 * @return void
	 */
	public function testAProductLineBecomesACatalogueQuoteLine(): void {
		$line = QuoteLeadLines::quoteLine(
			line: ['id' => 'x', 'lead' => 'l', 'product' => 'p1', 'name' => 'Zaaksysteem', 'quantity' => 2, 'unitPrice' => 100, 'discount' => 10, 'discountType' => 'percent', 'notes' => 'jaarlicentie'],
			quoteId: 'q',
			sortOrder: 1
		);
		$this->assertSame(
			['quote' => 'q', 'kind' => 'catalogue', 'quantity' => 2.0, 'unitPrice' => 100.0, 'discount' => 10.0, 'total' => 180.0, 'sortOrder' => 1, 'product' => 'p1', 'name' => 'Zaaksysteem', 'description' => 'jaarlicentie'],
			$line
		);
	}//end testAProductLineBecomesACatalogueQuoteLine()

	/**
	 * A flat discount becomes the percentage of the line it takes off; a line without a product is an own line.
	 *
	 * @return void
	 */
	public function testAFlatDiscountBecomesAPercentage(): void {
		$line = QuoteLeadLines::quoteLine(line: ['quantity' => 4, 'unitPrice' => 50, 'discount' => 50, 'discountType' => 'amount'], quoteId: 'q', sortOrder: 3);
		$this->assertSame('own', $line['kind']);
		$this->assertArrayNotHasKey('product', $line);
		$this->assertSame(25.0, $line['discount']);
		$this->assertSame(150.0, $line['total']);
		$this->assertSame(3, $line['sortOrder']);
		$this->assertSame('Product', $line['description'], 'a line without notes or name still has the description a quote line requires');

		$named = QuoteLeadLines::quoteLine(line: ['name' => 'Implementatie'], quoteId: 'q', sortOrder: 1);
		$this->assertSame('Implementatie', $named['description'], 'without notes the description is the product name');

		$free = QuoteLeadLines::quoteLine(line: ['quantity' => 1, 'unitPrice' => 0, 'discount' => 10, 'discountType' => 'amount'], quoteId: 'q', sortOrder: 1);
		$this->assertSame(0.0, $free['discount']);
	}//end testAFlatDiscountBecomesAPercentage()

	/**
	 * An expanded product gives its id or uuid; a product of another shape and
	 * empty texts are left out.
	 *
	 * @return void
	 */
	public function testAnExpandedProductAndEmptyTextsAreRead(): void {
		$byId = QuoteLeadLines::quoteLine(line: ['product' => ['id' => 'p-1', 'uuid' => 'u-1'], 'name' => '', 'notes' => ''], quoteId: 'q', sortOrder: 1);
		$this->assertSame(['catalogue', 'p-1'], [$byId['kind'], $byId['product']]);
		$this->assertArrayNotHasKey('name', $byId);
		$this->assertSame('Product', $byId['description']);

		$byUuid = QuoteLeadLines::quoteLine(line: ['product' => ['uuid' => 'u-1']], quoteId: 'q', sortOrder: 1);
		$this->assertSame('u-1', $byUuid['product']);

		$odd = QuoteLeadLines::quoteLine(line: ['product' => 42, 'variantSku' => 'SKU-1'], quoteId: 'q', sortOrder: 1);
		$this->assertSame('own', $odd['kind']);
		$this->assertArrayNotHasKey('product', $odd);
		$this->assertSame('SKU-1', $odd['variantSku']);
	}//end testAnExpandedProductAndEmptyTextsAreRead()

	/**
	 * A discount above 100 percent is capped, and missing numbers fall back to one item at no price.
	 *
	 * @return void
	 */
	public function testNumbersAreCappedAndDefaulted(): void {
		$line = QuoteLeadLines::quoteLine(line: ['discount' => 150, 'quantity' => 'x'], quoteId: 'q', sortOrder: 1);
		$this->assertSame(1.0, $line['quantity']);
		$this->assertSame(0.0, $line['unitPrice']);
		$this->assertSame(100.0, $line['discount']);
		$this->assertSame(0.0, $line['total']);
	}//end testNumbersAreCappedAndDefaulted()

	/**
	 * The offer stands for a draft on a lead with products and no lines yet.
	 *
	 * @return void
	 */
	public function testTheOfferStandsForAnEmptyDraftOnALeadWithProducts(): void {
		$three = [['id' => 'a'], ['id' => 'b'], ['id' => 'c']];
		$lines = new QuoteLeadLines(objects: $this->objects(leadLines: $three, quoteLines: []), appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config()));
		$this->assertSame(['available' => true, 'count' => 3], $lines->offer(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']));
		$this->assertSame(['available' => false, 'count' => 0], $lines->offer(quoteId: 'q', quote: ['status' => 'sent', 'lead' => 'l']));
		$this->assertSame(['available' => false, 'count' => 0], $lines->offer(quoteId: 'q', quote: ['status' => 'draft']));

		$filled = new QuoteLeadLines(objects: $this->objects(leadLines: $three, quoteLines: [['id' => 'x']]), appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config()));
		$this->assertSame(['available' => false, 'count' => 3], $filled->offer(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']));

		$none = new QuoteLeadLines(objects: $this->objects(leadLines: [], quoteLines: []), appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config()));
		$this->assertSame(['available' => false, 'count' => 0], $none->offer(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']));
	}//end testTheOfferStandsForAnEmptyDraftOnALeadWithProducts()

	/**
	 * Copy saves one quote line per lead line, in the lead's order, onto the quote.
	 *
	 * @return void
	 */
	public function testCopySavesTheLeadLinesInOrder(): void {
		$objects = $this->objects(
			leadLines: [
				['id' => 'b', 'name' => 'Second', 'product' => 'p2', 'quantity' => 1, 'unitPrice' => 10, '@self' => ['created' => '2026-12-02']],
				['id' => 'a', 'name' => 'First', 'product' => 'p1', 'quantity' => 1, 'unitPrice' => 20, '@self' => ['created' => '2026-12-01']],
			],
			quoteLines: []
		);
		$saved   = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) use (&$saved) {
				$saved[] = [$object['name'], $object['sortOrder'], $object['quote'], $options->target->schema];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$copied = (new QuoteLeadLines(objects: $objects, appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config())))->copy(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']);

		$this->assertSame(2, $copied);
		$this->assertSame([['First', 1, 'q', 'sql'], ['Second', 2, 'q', 'sql']], $saved);
	}//end testCopySavesTheLeadLinesInOrder()

	/**
	 * Copying onto a quote that already has lines is refused with 409 and saves nothing.
	 *
	 * @return void
	 */
	public function testCopyIsRefusedWhenTheQuoteHasLines(): void {
		$objects = $this->objects(leadLines: [['id' => 'a']], quoteLines: [['id' => 'x']]);
		$objects->expects($this->never())->method('saveObject');
		try {
			(new QuoteLeadLines(objects: $objects, appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config())))->copy(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']);
			$this->fail('expected a refusal');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(409, $e->getStatus());
		}
	}//end testCopyIsRefusedWhenTheQuoteHasLines()

	/**
	 * Without the register set up the offer cannot be read.
	 *
	 * @return void
	 */
	public function testWithoutTheRegisterNothingIsRead(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$this->expectException(RuntimeException::class);
		(new QuoteLeadLines(objects: $objects, appConfig: $config, registerResolver: new RegisterResolverService(appConfig: $config)))->offer(quoteId: 'q', quote: ['status' => 'draft', 'lead' => 'l']);
	}//end testWithoutTheRegisterNothingIsRead()
}//end class
