<?php

/**
 * Unit tests for PspPayment.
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
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Payment;

use OCA\Pipelinq\Service\Payment\PspPayment;
use PHPUnit\Framework\TestCase;

/**
 * A payment handed to a payment provider.
 */
class PspPaymentTest extends TestCase {

	/**
	 * The description names the transaction reference.
	 *
	 * @return void
	 */
	public function testTheDescriptionNamesTheReference(): void {
		$payment = new PspPayment(transactionData: ['reference' => 'POS-17', 'id' => 'tx-9'], cents: 1250);

		$this->assertSame(expected: 'POS-17', actual: $payment->reference());
		$this->assertSame(expected: 'tx-9', actual: $payment->transactionId());
		$this->assertSame(expected: 1250, actual: $payment->cents);
		$this->assertSame(expected: 'Pipelinq POS POS-17', actual: $payment->description());
	}//end testTheDescriptionNamesTheReference()

	/**
	 * Without a reference the description says "transactie" and the ids are empty.
	 *
	 * @return void
	 */
	public function testWithoutAReferenceTheDescriptionSaysTransactie(): void {
		$payment = new PspPayment(transactionData: [], cents: 0);

		$this->assertSame(expected: '', actual: $payment->reference());
		$this->assertSame(expected: '', actual: $payment->transactionId());
		$this->assertSame(expected: 'Pipelinq POS transactie', actual: $payment->description());
	}//end testWithoutAReferenceTheDescriptionSaysTransactie()
}//end class
