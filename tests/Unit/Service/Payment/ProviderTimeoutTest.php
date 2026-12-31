<?php

/**
 * A payment provider that does not answer: the adapters report the lost connection and can be retried.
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Payment;

use OCA\Pipelinq\Service\Payment\HttpTransport;
use OCA\Pipelinq\Service\Payment\StripeAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the scenario "Payment provider API timeout" for the part the adapter owns: a request that
 * times out answers a failed start with the connection-lost message, never a pending one, and the
 * same transaction can be started again afterwards.
 *
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#scenario-payment-provider-api-timeout
 */
class ProviderTimeoutTest extends TestCase {

	/**
	 * A Stripe adapter over a transport that times out on the first call and answers the next ones.
	 *
	 * @param array<int, array<string, mixed>> $afterwards The answers once the provider is back
	 *
	 * @return array{0: StripeAdapter, 1: object} The adapter and the transport counting its calls
	 */
	private function build(array $afterwards = []): array {
		$transport = new class($afterwards) implements HttpTransport {

			/**
			 * How many requests were sent.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $afterwards The answers after the first, timed out call
			 */
			public function __construct(private array $afterwards) {
			}//end __construct()

			/**
			 * Time out on the first call, answer the next ones.
			 *
			 * @param string                $method  The method
			 * @param string                $url     The url
			 * @param array<string, string> $headers The headers
			 * @param string|null           $body    The body
			 *
			 * @return array{status: int, body: array<string, mixed>, raw: string}
			 */
			public function request(string $method, string $url, array $headers = [], ?string $body = null): array {
				$this->calls++;
				if ($this->calls === 1) {
					throw new RuntimeException('Operation timed out after 5001 milliseconds');
				}

				return array_shift($this->afterwards);
			}//end request()
		};

		$adapter = new StripeAdapter(
			credentials: ['apiSecret' => 'sk_test_dummy', 'webhookSecret' => 'whsec_test'],
			config: [],
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			http: $transport
		);

		return [$adapter, $transport];
	}//end build()

	/**
	 * A timed-out start is a failed one with the connection-lost message, not a pending one.
	 *
	 * @return void
	 */
	public function testATimedOutStartAnswersConnectionLostAndNotPending(): void {
		[$adapter] = $this->build();

		$result = $adapter->initiate(transactionData: ['reference' => 'TXN-1', 'id' => 'tx-1'], amount: 10.0, paymentMethod: 'card');

		self::assertSame(expected: 'failed', actual: $result['status']);
		self::assertSame(expected: 'Verbinding met betalingsprovider verbroken', actual: $result['error']);
		self::assertSame(expected: '', actual: $result['sessionId']);
		self::assertNull(actual: $result['redirectUrl']);
	}//end testATimedOutStartAnswersConnectionLostAndNotPending()

	/**
	 * The cashier retries the same transaction without anything to confirm again.
	 *
	 * @return void
	 */
	public function testTheSameTransactionCanBeStartedAgainAfterATimeout(): void {
		[$adapter, $transport] = $this->build(afterwards: [['status' => 200, 'body' => ['id' => 'pi_9'], 'raw' => '{}']]);
		$transaction = ['reference' => 'TXN-2', 'id' => 'tx-2'];

		$first = $adapter->initiate(transactionData: $transaction, amount: 10.0, paymentMethod: 'card');
		$second = $adapter->initiate(transactionData: $transaction, amount: 10.0, paymentMethod: 'card');

		self::assertSame(expected: 'failed', actual: $first['status']);
		self::assertSame(expected: ['pending', 'pi_9'], actual: [$second['status'], $second['sessionId']]);
		self::assertSame(expected: 2, actual: $transport->calls);
	}//end testTheSameTransactionCanBeStartedAgainAfterATimeout()
}//end class
