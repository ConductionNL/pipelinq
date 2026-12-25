<?php

/**
 * Scenario tests for the payment adapters' wire calls and result shapes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Payment;

use OCA\Pipelinq\Service\Payment\AdyenAdapter;
use OCA\Pipelinq\Service\Payment\StripeAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/StubHttpTransport.php';

/**
 * Pins the endpoint each adapter calls and what it hands back.
 */
class PaymentAdapterScenarioTest extends TestCase {

	/**
	 * Adyen initiate POSTs to the sandbox Checkout `/payments` endpoint with
	 * the configured merchant account and answers Adyen's pspReference as the
	 * session id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
	 */
	public function testAdyenInitiateCallsThePaymentsEndpointWithTheMerchantAccount(): void {
		$transport = new StubHttpTransport(responses: [['status' => 200, 'body' => ['pspReference' => 'PSP-993'], 'raw' => '{}']]);
		$adapter = new AdyenAdapter(
			credentials: ['apiKey' => 'adyen-key'],
			config: ['environment' => 'sandbox', 'merchantAccount' => 'PipelinqPOS'],
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			http: $transport
		);

		$result = $adapter->initiate(transactionData: ['reference' => 'TXN-9', 'id' => 'uuid-9'], amount: 99.99, paymentMethod: 'card');

		$request = $transport->lastRequest();
		$this->assertSame(expected: 'POST', actual: $request['method']);
		$this->assertSame(expected: 'https://checkout-test.adyen.com/v71/payments', actual: $request['url']);
		$this->assertSame(expected: 'PipelinqPOS', actual: json_decode((string)$request['body'], true)['merchantAccount']);
		$this->assertSame(expected: 'PSP-993', actual: $result['sessionId']);
		$this->assertSame(expected: 'pending', actual: $result['status']);
	}//end testAdyenInitiateCallsThePaymentsEndpointWithTheMerchantAccount()

	/**
	 * Stripe refund POSTs to `/v1/refunds` for the payment intent and answers
	 * the session id, the refund id and `refunded`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
	 */
	public function testStripeRefundCallsTheRefundsEndpointAndAnswersTheRefund(): void {
		$transport = new StubHttpTransport(responses: [['status' => 200, 'body' => ['id' => 're_456'], 'raw' => '{}']]);
		$adapter = new StripeAdapter(
			credentials: ['apiSecret' => 'sk_test_dummy'],
			config: [],
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			http: $transport
		);

		$result = $adapter->refund(sessionId: 'pi_123', reason: 'Artikel defect');

		$request = $transport->lastRequest();
		$this->assertSame(expected: 'POST', actual: $request['method']);
		$this->assertSame(expected: 'https://api.stripe.com/v1/refunds', actual: $request['url']);
		parse_str((string)$request['body'], $form);
		$this->assertSame(expected: 'pi_123', actual: $form['payment_intent']);
		$this->assertSame(expected: 'Artikel defect', actual: $form['metadata']['reason']);
		$this->assertSame(expected: 'pi_123', actual: $result['sessionId']);
		$this->assertSame(expected: 're_456', actual: $result['refundId']);
		$this->assertSame(expected: 'refunded', actual: $result['status']);
	}//end testStripeRefundCallsTheRefundsEndpointAndAnswersTheRefund()
}//end class
