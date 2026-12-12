<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\QuoteLineTotalListener;
use OCA\Pipelinq\Tests\Unit\Service\PosCart\PosSaleStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Pipelinq\Listener\QuoteLineTotalListener
 */
class QuoteLineTotalListenerTest extends TestCase {
	public function testANewLineGetsQuantityTimesPriceLessItsDiscount(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['quote' => 'q-1', 'quantity' => 1, 'unitPrice' => 15000, 'discount' => 10], schema: 'line'));

		$this->listener()->handle(event: $event);

		$this->assertSame(13500.0, $event->getModifiedData()['total']);
	}//end testANewLineGetsQuantityTimesPriceLessItsDiscount()

	public function testAChangedQuantityIsReadFromTheChangeNotTheStoredLine(): void {
		$stored = PosSaleStore::makeEntity(object: ['quote' => 'q-1', 'quantity' => 1, 'unitPrice' => 2500, 'total' => 2500], schema: 'line');
		$event  = new ObjectUpdatingEvent($stored, null);
		$event->setModifiedData(['quantity' => 2]);

		$this->listener()->handle(event: $event);

		$this->assertSame(['quantity' => 2, 'total' => 5000.0], $event->getModifiedData());
	}//end testAChangedQuantityIsReadFromTheChangeNotTheStoredLine()

	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent(PosSaleStore::makeEntity(object: ['quantity' => 2, 'unitPrice' => 3], schema: 'lead'));

		$this->listener()->handle(event: $event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	public function testAnEventAfterTheWriteIsIgnored(): void {
		$entity = PosSaleStore::makeEntity(object: ['quantity' => 2, 'unitPrice' => 3], schema: 'line');

		$this->listener()->handle(event: new ObjectCreatedEvent($entity));

		$this->assertArrayNotHasKey('total', $entity->getObject());
	}//end testAnEventAfterTheWriteIsIgnored()

	private function listener(): QuoteLineTotalListener {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key): string => ($key === 'salesQuoteLine_schema' ? 'line' : ''));
		return new QuoteLineTotalListener(appConfig: $appConfig);
	}//end listener()
}//end class
