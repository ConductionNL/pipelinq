<?php

/**
 * Unit tests for LeadLinePricingListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/products-price-lists/tasks.md#task-1.4
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ProductCatalogServiceInterface;
use OCA\Pipelinq\Listener\LeadLinePricingListener;
use OCA\Pipelinq\Service\LinePricing\LeadLinePricer;
use OCA\Pipelinq\Service\LinePricing\LeadLineVariantCheck;
use OCA\Pipelinq\Tests\Unit\Service\PosCart\PosSaleStore;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The listener prices lead lines before they are written, and nothing else.
 */
#[CoversClass(\OCA\Pipelinq\Listener\LeadLinePricingListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\LinePricing\LeadLinePricer::class)]
#[UsesClass(\OCA\Pipelinq\Service\LinePricing\LeadLineVariantCheck::class)]
class LeadLinePricingListenerTest extends TestCase {
	/**
	 * The container the listener resolves its services from.
	 *
	 * @var ServiceMapContainer|null
	 */
	private ?ServiceMapContainer $container = null;


	/**
	 * A new lead line gets its price merged into what is stored.
	 *
	 * @return void
	 */
	public function testANewLeadLineGetsItsPriceMergedIntoWhatIsStored(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['lead' => 'l-1', 'product' => 'p-1', 'quantity' => 1], schema: 'lp'));
		$event->setModifiedData(['notes' => 'kept']);

		$this->listener(resolves: true)->handle(event: $event);

		$this->assertSame(
			expected: ['notes' => 'kept', 'unitPrice' => 95.0, 'priceSource' => 'price-list', 'priceListTitle' => 'Overheid 2027'],
			actual: $event->getModifiedData()
		);
	}//end testANewLeadLineGetsItsPriceMergedIntoWhatIsStored()

	/**
	 * An edit compares with the stored line: a typed 88 is not the product's
	 * own price (95), so the line is marked as set by hand.
	 *
	 * @return void
	 */
	public function testAnEditComparesWithTheStoredLine(): void {
		$old   = PosSaleStore::makeEntity(
			object: ['lead' => 'l-1', 'product' => 'p-1', 'quantity' => 1, 'unitPrice' => 95, 'priceSource' => 'price-list'],
			schema: 'lp'
		);
		$new   = PosSaleStore::makeEntity(
			object: ['lead' => 'l-1', 'product' => 'p-1', 'quantity' => 1, 'unitPrice' => 88, 'priceSource' => 'price-list'],
			schema: 'lp'
		);
		$event = new ObjectUpdatingEvent($new, $old);

		$this->listener(resolves: true)->handle(event: $event);

		$this->assertSame(expected: ['priceSource' => 'manual', 'priceListTitle' => null], actual: $event->getModifiedData());
	}//end testAnEditComparesWithTheStoredLine()

	/**
	 * A line that names a variant code its product lacks is refused before it
	 * is priced: the resolver is never asked and nothing is merged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#29.1
	 */
	public function testAnUnknownVariantCodeIsRefusedBeforePricing(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['lead' => 'l-1', 'product' => 'p-1', 'variantSku' => 'WS-L'], schema: 'lp'));

		$this->listener(resolves: false)->handle(event: $event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'This product has no variant with the code WS-L', actual: $event->getErrors()['message']);
		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUnknownVariantCodeIsRefusedBeforePricing()

	/**
	 * A line for a variant the product carries is priced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#29.1
	 */
	public function testAKnownVariantCodeIsPriced(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['lead' => 'l-1', 'product' => 'p-1', 'variantSku' => 'WS-M'], schema: 'lp'));

		$this->listener(resolves: true)->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 95.0, actual: $event->getModifiedData()['unitPrice']);
	}//end testAKnownVariantCodeIsPriced()

	/**
	 * Another schema is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['product' => 'p-1'], schema: 'salesQuoteLine'));

		$this->listener(resolves: false)->handle(event: $event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
		$this->assertSame(expected: [], actual: $this->container->requested, message: 'Nothing is built for another schema.');
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * An event after the write is ignored.
	 *
	 * @return void
	 */
	public function testAnEventAfterTheWriteIsIgnored(): void {
		$event = new ObjectCreatedEvent(PosSaleStore::makeEntity(object: ['product' => 'p-1'], schema: 'lp'));

		$this->listener(resolves: false)->handle(event: $event);

		$this->addToAssertionCount(count: 1);
	}//end testAnEventAfterTheWriteIsIgnored()

	/**
	 * Stand-in for listener().
	 *
	 * @param bool $resolves The resolves.
	 *
	 * @return LeadLinePricingListener
	 */
	private function listener(bool $resolves): LeadLinePricingListener {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => match ($key) {
				'leadProduct_schema' => 'lp',
				default => '',
			}
		);
		$reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn(['id' => 'x', 'variants' => [['sku' => 'WS-M']]]);
		$catalog = $this->createMock(originalClassName: ProductCatalogServiceInterface::class);
		$expectation = $this->never();
		if ($resolves === true) {
			$expectation = $this->once();
		}

		$catalog->expects($expectation)->method('resolveEffectivePrice')
			->willReturn(['unitPrice' => 95.0, 'source' => 'price-list', 'priceListTitle' => 'Overheid 2027']);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		return new LeadLinePricingListener(
			appConfig: $appConfig,
			container: $this->container = new ServiceMapContainer(
				services: [
					LeadLinePricer::class => new LeadLinePricer(catalog: $catalog, reader: $reader),
					LeadLineVariantCheck::class => new LeadLineVariantCheck(reader: $reader, l10n: $l10n),
				]
			)
		);
	}//end listener()
}//end class
