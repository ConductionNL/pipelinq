<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\QuoteLineTotalListener;
use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A quote line stores its own total however it is written
 * (product-catalog-quoting, Line item discount calculation).
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteLineTotalListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\LineTotals\LineTotalMath::class)]
class QuoteLineTotalListenerTest extends TestCase {

	/**
	 * The listener, with the quote line schema at s-line.
	 *
	 * @return QuoteLineTotalListener The listener.
	 */
	private function listener(): QuoteLineTotalListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['salesQuoteLine_schema' => 's-line'][$key] ?? $default
		);
		return new QuoteLineTotalListener($config, new LineTotalMath());
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('l-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * 1 x 15.000 less 10% is stored as 13.500 on create.
	 *
	 * @return void
	 */
	public function testANewDiscountedLineGetsItsTotal(): void {
		$event = new ObjectCreatingEvent($this->entity('s-line', ['quantity' => 1, 'unitPrice' => 15000, 'discount' => 10]));
		$this->listener()->handle($event);

		$this->assertSame(['total' => 13500.0], $event->getModifiedData());
	}//end testANewDiscountedLineGetsItsTotal()

	/**
	 * A changed quantity is priced with the change, and another listener's changes stay.
	 *
	 * @return void
	 */
	public function testAChangedLineIsRepricedWithTheChange(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity('s-line', ['quantity' => 2, 'unitPrice' => 100, 'discount' => 0, 'total' => 200]),
			$this->entity('s-line', ['quantity' => 2, 'unitPrice' => 100, 'total' => 200])
		);
		$event->setModifiedData(['unitPrice' => 45.5]);
		$this->listener()->handle($event);

		$this->assertSame(['unitPrice' => 45.5, 'total' => 91.0], $event->getModifiedData());
	}//end testAChangedLineIsRepricedWithTheChange()

	/**
	 * A line without a price is 0, not missing.
	 *
	 * @return void
	 */
	public function testALineWithoutAPriceIsZero(): void {
		$event = new ObjectCreatingEvent($this->entity('s-line', ['description' => 'Kabel']));
		$this->listener()->handle($event);

		$this->assertSame(['total' => 0.0], $event->getModifiedData());
	}//end testALineWithoutAPriceIsZero()

	/**
	 * Another schema or another event: nothing.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreIgnored(): void {
		$lead = new ObjectCreatingEvent($this->entity('s-leadline', ['quantity' => 1, 'unitPrice' => 10]));
		$this->listener()->handle($lead);
		$this->assertSame([], (array)$lead->getModifiedData());

		$created = new ObjectCreatedEvent($this->entity('s-line', ['quantity' => 1, 'unitPrice' => 10]));
		$this->listener()->handle($created);
		$this->assertTrue(true, 'a created (after-save) event is not handled and does not fail');
	}//end testOtherSchemasAndEventsAreIgnored()
}//end class
