<?php

/**
 * Unit tests for SettlementUpdate.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Payment;

use OCA\Pipelinq\Service\Payment\SettlementUpdate;
use PHPUnit\Framework\TestCase;

/**
 * A provider event settles or refunds a payment once.
 */
class SettlementUpdateTest extends TestCase {

	/**
	 * A payment settles only on the move into settled, never again.
	 *
	 * @return void
	 */
	public function testAPaymentSettlesOnlyOnTheMoveIntoSettled(): void {
		$this->assertTrue(condition: (new SettlementUpdate(paymentStatus: 'settled', previousStatus: 'pending', eventId: 'e-1'))->settlesNow());
		$this->assertFalse(condition: (new SettlementUpdate(paymentStatus: 'settled', previousStatus: 'settled', eventId: 'e-2'))->settlesNow());
		$this->assertFalse(condition: (new SettlementUpdate(paymentStatus: 'pending', previousStatus: 'pending', eventId: 'e-3'))->settlesNow());
	}//end testAPaymentSettlesOnlyOnTheMoveIntoSettled()

	/**
	 * A payment refunds only on the move into refunded, never again.
	 *
	 * @return void
	 */
	public function testAPaymentRefundsOnlyOnTheMoveIntoRefunded(): void {
		$this->assertTrue(condition: (new SettlementUpdate(paymentStatus: 'refunded', previousStatus: 'settled', eventId: 'e-4'))->refundsNow());
		$this->assertFalse(condition: (new SettlementUpdate(paymentStatus: 'refunded', previousStatus: 'refunded', eventId: 'e-5'))->refundsNow());
		$this->assertFalse(condition: (new SettlementUpdate(paymentStatus: 'settled', previousStatus: 'pending', eventId: 'e-6'))->refundsNow());
	}//end testAPaymentRefundsOnlyOnTheMoveIntoRefunded()
}//end class
