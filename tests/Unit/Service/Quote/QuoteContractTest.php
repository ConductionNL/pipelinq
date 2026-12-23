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

use DateTimeImmutable;
use OCA\Pipelinq\Service\Quote\QuoteContract;
use PHPUnit\Framework\TestCase;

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
		$contract = QuoteContract::contractFrom(quoteId: 'q-1', quote: $quote, lines: $lines, today: new DateTimeImmutable('2026-12-23'));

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
		$contract = QuoteContract::contractFrom(quoteId: 'q-2', quote: ['quoteKind' => 'build'], lines: $lines, today: new DateTimeImmutable('2026-06-01'));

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
		$contract = QuoteContract::contractFrom(quoteId: 'q-3', quote: $quote, lines: $lines, today: new DateTimeImmutable('2026-12-23'));

		$this->assertSame(40.0, $contract['hoursBought']);
		$this->assertSame(3800.0, $contract['oneOffValue']);
		$this->assertSame('2026-11-30', $contract['startDate']);
		$this->assertSame('2027-11-30', $contract['endDate']);
		$this->assertSame('one-off', $contract['billingInterval']);
	}//end testStripCardExpiresTwelveMonthsAfterSigning()
}//end class
