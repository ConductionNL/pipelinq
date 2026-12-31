<?php

/**
 * Unit tests for QuoteContract.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);


namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\Quote\QuoteContract;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests the contract an accepted quote becomes.
 */
final class QuoteContractTest extends TestCase {
	/**
	 * Only an accepted quote without a contract becomes one.
	 *
	 * @return void
	 */
	public function testOnlyAnAcceptedQuoteWithoutContractIsDue(): void {
		$this->assertTrue(QuoteContract::due(quote: ['status' => 'accepted']));
		$this->assertFalse(QuoteContract::due(quote: ['status' => 'accepted', 'contract' => 'c-1']));
		foreach (['draft', 'sent', 'rejected', 'expired', 'ordered', ''] as $status) {
			$this->assertFalse(QuoteContract::due(quote: ['status' => $status]), $status);
		}
	}//end testOnlyAnAcceptedQuoteWithoutContractIsDue()

	/**
	 * A hosting quote: monthly billing, the one-off setup apart, SLA and environment carried.
	 *
	 * @return void
	 */
	public function testHostingQuoteBecomesMonthlyContractWithSla(): void {
		$quote    = [
			'title'        => 'Hosting cloud.zuiddrecht.nl',
			'number'       => 'Q-2026-001',
			'quoteKind'    => 'hosting',
			'currency'     => 'EUR',
			'client'       => 'client-1',
			'contact'      => ['id' => 'contact-1'],
			'slaPolicy'    => 'sla-1',
			'environment'  => 'env-1',
			'acceptedAt'   => '2026-03-15T10:00:00+00:00',
			'acceptedName' => 'J. Jansen',
		];
		$lines    = [
			['kind' => 'recurringMonthly', 'name' => 'Hosting', 'quantity' => 1, 'unitPrice' => 0, 'total' => 0],
			['kind' => 'oneOff', 'name' => 'Setup', 'quantity' => 1, 'unitPrice' => 0, 'total' => 0],
		];
		$contract = QuoteContract::contractFrom(quote: ['id' => 'q-1'] + $quote, lines: $lines);

		$this->assertSame('Hosting cloud.zuiddrecht.nl (Q-2026-001)', $contract['title']);
		$this->assertSame('active', $contract['status']);
		$this->assertSame('hosting', $contract['quoteKind']);
		$this->assertSame('monthly', $contract['billingInterval']);
		$this->assertSame(0.0, $contract['valuePerInterval']);
		$this->assertSame('2026-03-15', $contract['startDate']);
		$this->assertSame('q-1', $contract['sourceQuoteRef']);
		$this->assertSame('client-1', $contract['clientRef']);
		$this->assertSame('contact-1', $contract['contactRef']);
		$this->assertSame('sla-1', $contract['slaPolicyRef']);
		$this->assertSame('env-1', $contract['environment']);
		$this->assertSame('J. Jansen', $contract['signedBy']);
		$this->assertCount(2, $contract['lineItems']);
		$this->assertArrayNotHasKey('endDate', $contract);
	}//end testHostingQuoteBecomesMonthlyContractWithSla()

	/**
	 * A build quote is one amount, billed once.
	 *
	 * @return void
	 */
	public function testBuildQuoteIsBilledOnce(): void {
		$lines    = [
			['kind' => 'oneOff', 'name' => 'Build', 'quantity' => 1, 'unitPrice' => 12500],
			['kind' => 'own', 'name' => 'Training', 'quantity' => 2, 'unitPrice' => 500, 'total' => 1000],
		];
		$contract = QuoteContract::contractFrom(quote: ['id' => 'q-2', 'quoteKind' => 'build', 'acceptedAt' => '2026-06-01T12:00:00+00:00'], lines: $lines);

		$this->assertSame('one-off', $contract['billingInterval']);
		$this->assertSame(13500.0, $contract['oneOffValue']);
		$this->assertSame(0.0, $contract['valuePerInterval']);
		$this->assertSame('2026-06-01', $contract['startDate']);
		$this->assertSame('Contract', $contract['title']);
	}//end testBuildQuoteIsBilledOnce()

	/**
	 * A strip card holds its hours and expires 12 months after signing.
	 *
	 * @return void
	 */
	public function testStripCardExpiresTwelveMonthsAfterSigning(): void {
		$quote    = ['quoteKind' => 'stripCard', 'acceptedAt' => '2026-11-30T09:00:00+00:00'];
		$lines    = [['kind' => 'hoursBundle', 'name' => '40 hours', 'quantity' => 40, 'unitPrice' => 95]];
		$contract = QuoteContract::contractFrom(quote: ['id' => 'q-3'] + $quote, lines: $lines);

		$this->assertSame(40.0, $contract['hoursBought']);
		$this->assertSame(3800.0, $contract['oneOffValue']);
		$this->assertSame('2026-11-30', $contract['startDate']);
		$this->assertSame('2027-11-30', $contract['endDate']);
		$this->assertSame('one-off', $contract['billingInterval']);
	}//end testStripCardExpiresTwelveMonthsAfterSigning()

	/**
	 * App config with every schema id set, or with the contract schema missing.
	 *
	 * @param bool $complete Whether the contract schema is configured.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(bool $complete=true): IAppConfig {
		$ids = ['register' => 'r', 'salesQuote_schema' => 's-quote', 'salesQuoteLine_schema' => 's-line', 'contract_schema' => 's-contract'];
		if ($complete === false) {
			unset($ids['contract_schema']);
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $ids[$key] ?? $default
		);
		return $config;
	}//end config()

	/**
	 * Make stores the contract from the quote's lines and records it on the quote.
	 *
	 * @return void
	 */
	public function testMakeStoresTheContractAndRecordsItOnTheQuote(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([
			['kind' => 'recurringMonthly', 'name' => 'Hosting', 'quantity' => 1, 'unitPrice' => 50, 'sortOrder' => 2],
			['kind' => 'oneOff', 'description' => 'Inrichting', 'quantity' => 2, 'unitPrice' => 100, 'product' => 'p-1', 'sortOrder' => 1],
		]);
		$saves = [];
		$objects->expects($this->exactly(2))->method('saveObject')->willReturnCallback(
			static function (array $object, $options) use (&$saves) {
				$saves[] = ['object' => $object, 'schema' => $options->target->schema, 'uuid' => $options->uuid];
				$entity  = new ObjectEntity();
				$entity->setUuid('c-1');
				$entity->setObject($object);
				return $entity;
			}
		);

		$quote = ['title' => 'Hosting', 'status' => 'accepted', 'quoteKind' => 'hosting', '@self' => ['id' => 'q-1'], 'acceptedAt' => '2026-03-15T10:00:00+00:00'];
		$id    = (new QuoteContract($objects, $this->config()))->make(quoteId: 'q-1', quote: $quote);

		$this->assertSame('c-1', $id);
		$this->assertSame('s-contract', $saves[0]['schema']);
		$this->assertNull($saves[0]['uuid']);
		$this->assertSame('q-1', $saves[0]['object']['sourceQuoteRef']);
		$this->assertSame(50.0, $saves[0]['object']['valuePerInterval']);
		$this->assertSame(200.0, $saves[0]['object']['oneOffValue']);
		$this->assertSame(['description' => 'Inrichting', 'quantity' => 2.0, 'unitValue' => 100.0, 'productRef' => 'p-1'], $saves[0]['object']['lineItems'][0]);
		$this->assertSame('s-quote', $saves[1]['schema']);
		$this->assertSame('q-1', $saves[1]['uuid']);
		$this->assertSame('c-1', $saves[1]['object']['contract']);
		$this->assertArrayNotHasKey('@self', $saves[1]['object']);
	}//end testMakeStoresTheContractAndRecordsItOnTheQuote()

	/**
	 * Without a configured contract schema nothing is stored.
	 *
	 * @return void
	 */
	public function testMakeRefusesAnUnconfiguredRegister(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		(new QuoteContract($objects, $this->config(complete: false)))->make(quoteId: 'q-1', quote: ['status' => 'accepted']);
	}//end testMakeRefusesAnUnconfiguredRegister()

	/**
	 * A contract save that returns no id stops before the quote is changed.
	 *
	 * @return void
	 */
	public function testMakeStopsWhenTheContractGetsNoId(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->expects($this->once())->method('saveObject')->willReturn(new ObjectEntity());

		$this->expectException(RuntimeException::class);
		(new QuoteContract($objects, $this->config()))->make(quoteId: 'q-1', quote: ['status' => 'accepted']);
	}//end testMakeStopsWhenTheContractGetsNoId()

	/**
	 * A quote without a kind or a readable date: no kind field, signed today, non-numeric amounts count 0.
	 *
	 * @return void
	 */
	public function testAQuoteWithoutKindOrDateIsSignedToday(): void {
		$contract = QuoteContract::contractFrom(quote: ['id' => 'q-4', 'acceptedAt' => 'not a date'], lines: [['name' => '', 'description' => '', 'quantity' => 'x', 'unitPrice' => 'y']]);

		$this->assertArrayNotHasKey('quoteKind', $contract);
		$this->assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $contract['startDate']);
		$this->assertSame(0.0, $contract['oneOffValue']);
		$this->assertSame('', $contract['lineItems'][0]['description']);
	}//end testAQuoteWithoutKindOrDateIsSignedToday()
}//end class
