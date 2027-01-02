<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\QuoteRecallListener;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A sent quote taken back to draft loses its sent and expiry dates
 * (product-catalog-quoting, Recall quote for editing).
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteRecallListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
class QuoteRecallListenerTest extends TestCase {

	/**
	 * The listener, with the quote schema at s-quote.
	 *
	 * @return QuoteRecallListener The listener.
	 */
	private function listener(): QuoteRecallListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['salesQuote_schema' => 's-quote'][$key] ?? $default
		);
		return new QuoteRecallListener($config);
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
		$entity->setUuid('q-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Write a quote and return the data the listener added.
	 *
	 * @param array<string, mixed> $new    The quote as saved.
	 * @param array<string, mixed> $old    The quote as it was.
	 * @param string               $schema The schema id.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function write(array $new, array $old, string $schema = 's-quote'): array {
		$event = new ObjectUpdatingEvent($this->entity($schema, $new), $this->entity($schema, $old));
		$this->listener()->handle($event);
		return (array)$event->getModifiedData();
	}//end write()

	/**
	 * Sent back to draft: both dates are cleared.
	 *
	 * @return void
	 */
	public function testARecalledQuoteLosesItsDates(): void {
		$dates = ['sentAt' => '2026-12-01', 'expiresAt' => '2026-12-31'];
		$data  = $this->write(['status' => 'draft'] + $dates, ['status' => 'sent'] + $dates);

		$this->assertArrayHasKey('sentAt', $data);
		$this->assertArrayHasKey('expiresAt', $data);
		$this->assertNull($data['sentAt']);
		$this->assertNull($data['expiresAt']);
	}//end testARecalledQuoteLosesItsDates()

	/**
	 * Another listener's changes are kept.
	 *
	 * @return void
	 */
	public function testEarlierChangesAreKept(): void {
		$event = new ObjectUpdatingEvent($this->entity('s-quote', ['status' => 'draft']), $this->entity('s-quote', ['status' => 'sent']));
		$event->setModifiedData(['subtotal' => 10]);
		$this->listener()->handle($event);

		$this->assertSame(['subtotal' => 10, 'sentAt' => null, 'expiresAt' => null], $event->getModifiedData());
	}//end testEarlierChangesAreKept()

	/**
	 * Only the move from sent to draft is a recall.
	 *
	 * @return void
	 */
	public function testOtherWritesChangeNothing(): void {
		$this->assertSame([], $this->write(['status' => 'sent', 'sentAt' => '2026-12-01'], ['status' => 'draft']));
		$this->assertSame([], $this->write(['status' => 'accepted'], ['status' => 'sent']));
		$this->assertSame([], $this->write(['status' => 'draft', 'title' => 'x'], ['status' => 'draft']));
		$this->assertSame([], $this->write(['status' => 'draft'], ['status' => 'rejected']));
	}//end testOtherWritesChangeNothing()

	/**
	 * Another schema or another event: nothing.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreIgnored(): void {
		$this->assertSame([], $this->write(['status' => 'draft'], ['status' => 'sent'], 's-lead'));

		$creating = new ObjectCreatingEvent($this->entity('s-quote', ['status' => 'draft']));
		$this->listener()->handle($creating);
		$this->assertSame([], (array)$creating->getModifiedData());
	}//end testOtherSchemasAndEventsAreIgnored()
}//end class
