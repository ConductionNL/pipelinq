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
use OCA\Pipelinq\Listener\QuoteSendDatesListener;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A quote sent to the client is dated: sent today, expiring after the admin's
 * quote days (product-catalog-quoting, Send quote to client).
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteSendDatesListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ObjectSave::class)]
class QuoteSendDatesListenerTest extends TestCase {

	/**
	 * The listener, with the quote schema at s-quote, the clock at
	 * 13 December 2026 noon UTC and quotes holding $days days.
	 *
	 * @param string $days The stored quote_valid_days.
	 *
	 * @return QuoteSendDatesListener The listener.
	 */
	private function listener(string $days = '30'): QuoteSendDatesListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['salesQuote_schema' => 's-quote', 'quote_valid_days' => $days][$key] ?? $default
		);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1797163200);
		return new QuoteSendDatesListener($config, new QuoteSettings($config), $time);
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
	 * @param string               $days   The stored quote days.
	 * @param string               $schema The schema id.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function write(array $new, array $old, string $days = '30', string $schema = 's-quote'): array {
		$previous = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$event = new ObjectUpdatingEvent($this->entity($schema, $new), $this->entity($schema, $old));
			$this->listener($days)->handle($event);
		} finally {
			date_default_timezone_set($previous);
		}

		return (array)$event->getModifiedData();
	}//end write()

	/**
	 * Draft to sent: sent today, expiring thirty days later.
	 *
	 * @return void
	 */
	public function testASentQuoteIsDated(): void {
		$this->assertSame(
			['sentAt' => '2026-12-13', 'expiresAt' => '2027-01-12'],
			$this->write(['status' => 'sent', 'sentAt' => null, 'expiresAt' => null], ['status' => 'draft'])
		);
	}//end testASentQuoteIsDated()

	/**
	 * The admin's number of quote days sets the expiry; a stored value that
	 * cannot be used falls back to thirty.
	 *
	 * @return void
	 */
	public function testTheAdminsQuoteDaysSetTheExpiry(): void {
		$this->assertSame('2026-12-27', $this->write(['status' => 'sent'], ['status' => 'draft'], '14')['expiresAt']);
		$this->assertSame('2027-01-12', $this->write(['status' => 'sent'], ['status' => 'draft'], 'soon')['expiresAt']);
	}//end testTheAdminsQuoteDaysSetTheExpiry()

	/**
	 * Dates the writer gave are kept; a given sent date sets the expiry.
	 *
	 * @return void
	 */
	public function testGivenDatesAreKept(): void {
		$this->assertSame([], $this->write(['status' => 'sent', 'sentAt' => '2026-12-01', 'expiresAt' => '2026-12-20'], ['status' => 'draft']));
		$this->assertSame(['expiresAt' => '2026-12-31'], $this->write(['status' => 'sent', 'sentAt' => '2026-12-01'], ['status' => 'draft']));
		$this->assertSame(['sentAt' => '2026-12-13'], $this->write(['status' => 'sent', 'expiresAt' => '2026-12-20'], ['status' => 'draft']));
	}//end testGivenDatesAreKept()

	/**
	 * Another listener's changes are kept.
	 *
	 * @return void
	 */
	public function testEarlierChangesAreKept(): void {
		$event = new ObjectUpdatingEvent($this->entity('s-quote', ['status' => 'sent']), $this->entity('s-quote', ['status' => 'draft']));
		$event->setModifiedData(['subtotal' => 10]);
		date_default_timezone_set('UTC');
		$this->listener()->handle($event);

		$this->assertSame(['subtotal' => 10, 'sentAt' => '2026-12-13', 'expiresAt' => '2027-01-12'], $event->getModifiedData());
	}//end testEarlierChangesAreKept()

	/**
	 * Only the move from draft to sent is a send.
	 *
	 * @return void
	 */
	public function testOtherWritesChangeNothing(): void {
		$this->assertSame([], $this->write(['status' => 'sent', 'title' => 'x'], ['status' => 'sent']));
		$this->assertSame([], $this->write(['status' => 'accepted'], ['status' => 'sent']));
		$this->assertSame([], $this->write(['status' => 'draft'], ['status' => 'sent']));
		$this->assertSame([], $this->write(['status' => 'draft', 'title' => 'x'], ['status' => 'draft']));
	}//end testOtherWritesChangeNothing()

	/**
	 * Another schema or another event: nothing.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreIgnored(): void {
		$this->assertSame([], $this->write(['status' => 'sent'], ['status' => 'draft'], '30', 's-lead'));

		$event = new ObjectCreatingEvent($this->entity('s-quote', ['status' => 'sent']));
		$this->listener()->handle($event);
		$this->assertSame([], (array)$event->getModifiedData());
	}//end testOtherSchemasAndEventsAreIgnored()
}//end class
