<?php

/**
 * Coverage tests for AppointmentPaymentProvider's skip and degrade paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AppointmentPaymentProvider;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Skip and degrade paths of the fee charge.
 */
#[CoversClass(\OCA\Pipelinq\Service\AppointmentPaymentProvider::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\CentsAsDecimal::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class AppointmentPaymentProviderCoverageTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the provider.
	 *
	 * @param array<string, mixed>  $services Container id => service (Throwable = throw; absent = throw).
	 * @param array<string, string> $config   App-config overrides.
	 *
	 * @return AppointmentPaymentProvider
	 */
	private function provider(array $services, array $config = []): AppointmentPaymentProvider {
		$values = array_merge(
			['register' => 'pipelinq', 'booking_schema' => 'booking', 'contact_schema' => 'contact', 'appointment_payment_source' => 'mollie'],
			$config
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services) {
				$found = ($services[$id] ?? new RuntimeException('missing ' . $id));
				if ($found instanceof \Throwable) {
					throw $found;
				}

				return $found;
			}
		);

		$this->logger = $this->createMock(LoggerInterface::class);

		return new AppointmentPaymentProvider(container: $container, appConfig: $appConfig, logger: $this->logger, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end provider()

	/**
	 * An ObjectService double over schema/id rows.
	 *
	 * @param array<string, mixed> $rows       "schema/id" => row ('throw' = throws).
	 * @param bool                 $saveThrows saveObject throws.
	 *
	 * @return object
	 */
	private function objectService(array $rows, bool $saveThrows = false): object {
		return new class($rows, $saveThrows) {
			/** @var array<int, array<string, mixed>> */
			public array $saves = [];

			/**
			 * @param array<string, mixed> $rows       Rows.
			 * @param bool                 $saveThrows Throw on save.
			 */
			public function __construct(private array $rows, private bool $saveThrows) {
			}

			/**
			 * @param string|int $id      Id.
			 * @param mixed      $options Options.
			 *
			 * @return mixed
			 */
			public function find(string|int $id, mixed $options = null): mixed {
				$row = ($this->rows[$options->schema . '/' . $id] ?? null);
				if ($row === 'throw') {
					throw new RuntimeException('find failed');
				}

				return $row;
			}

			/**
			 * @param array<string, mixed> $object  Row.
			 * @param mixed                $options Options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options = null): void {
				if ($this->saveThrows === true) {
					throw new RuntimeException('save failed');
				}

				$this->saves[] = ['object' => $object, 'uuid' => $options->uuid];
			}
		};
	}//end objectService()

	/**
	 * A recording payment service.
	 *
	 * @param bool $throws chargeCustomer throws.
	 *
	 * @return object
	 */
	private function payment(bool $throws = false): object {
		return new class($throws) {
			/** @var array<int, array<int, mixed>> */
			public array $charges = [];

			/**
			 * @param bool $throws Throw on charge.
			 */
			public function __construct(private bool $throws) {
			}

			/**
			 * @param string               $source Source slug.
			 * @param array<string, mixed> $charge Charge.
			 *
			 * @return void
			 */
			public function chargeCustomer(string $source, array $charge): void {
				if ($this->throws === true) {
					throw new RuntimeException('declined');
				}

				$this->charges[] = [$source, $charge];
			}
		};
	}//end payment()

	/**
	 * Rows for a chargeable booking.
	 *
	 * @return array<string, mixed>
	 */
	private static function chargeableRows(): array {
		return [
			'booking/b-1' => ['@self' => ['id' => 'b-1'], 'customerId' => 'cust-1', 'status' => 'no-show'],
			'contact/cust-1' => ['paymentMethodToken' => ' tok '],
		];
	}//end chargeableRows()

	/**
	 * The payment service resolved from the container charges and the booking is stamped without @self.
	 *
	 * @return void
	 */
	public function testContainerPaymentServiceChargesAndStamps(): void {
		$payment = $this->payment();
		$objects = $this->objectService(rows: self::chargeableRows());
		$provider = $this->provider(services: [
			'OCA\\OpenConnector\\Service\\PaymentService' => $payment,
			'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
		]);

		$provider->chargeCancellationFee(bookingId: 'b-1', amount: 12.5);

		$this->assertCount(1, $payment->charges);
		[$source, $charge] = $payment->charges[0];
		$this->assertSame('mollie', $source);
		$this->assertSame('cust-1', $charge['customerId']);
		$this->assertSame('late-cancellation', $charge['metadata']['kind']);
		$this->assertCount(1, $objects->saves);
		$this->assertSame('b-1', $objects->saves[0]['uuid']);
		$this->assertArrayNotHasKey('@self', $objects->saves[0]['object']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $objects->saves[0]['object']['cancellationFeeChargedAt']);
	}//end testContainerPaymentServiceChargesAndStamps()

	/**
	 * A container answer that is not an object means no payment service.
	 *
	 * @return void
	 */
	public function testNonObjectPaymentServiceSkips(): void {
		$provider = $this->provider(services: ['OCA\\OpenConnector\\Service\\PaymentService' => 'nope']);
		$this->logger->expects($this->once())->method('info')
			->with('Pipelinq: openconnector PaymentService unavailable — charge skipped', ['booking' => 'b-1', 'kind' => 'no-show']);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
	}//end testNonObjectPaymentServiceSkips()

	/**
	 * Booking unreachable: no ObjectService, unconfigured schema, failing lookup.
	 *
	 * @return void
	 */
	public function testBookingUnreachableSkips(): void {
		// No ObjectService in the container.
		$payment = $this->payment();
		$provider = $this->provider(services: []);
		$provider->setPaymentService($payment);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertSame([], $payment->charges);

		// Booking schema unconfigured.
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $this->objectService(rows: self::chargeableRows())], config: ['booking_schema' => '']);
		$provider->setPaymentService($payment);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertSame([], $payment->charges);

		// Booking lookup throws.
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $this->objectService(rows: ['booking/b-1' => 'throw'])]);
		$provider->setPaymentService($payment);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: booking lookup failed during fee charge', ['booking' => 'b-1']);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertSame([], $payment->charges);
	}//end testBookingUnreachableSkips()

	/**
	 * No payment method on file: contact schema unconfigured, contact lookup fails, contact missing.
	 *
	 * @return void
	 */
	public function testNoPaymentMethodOnFileSkips(): void {
		$scenarios = [
			[['contact_schema' => ''], self::chargeableRows()],
			[[], ['booking/b-1' => ['customerId' => 'cust-1'], 'contact/cust-1' => 'throw']],
			[[], ['booking/b-1' => ['customerId' => 'cust-1']]],
			[[], ['booking/b-1' => ['customerId' => 'cust-1'], 'contact/cust-1' => ['paymentMethodToken' => '  ']]],
		];

		foreach ($scenarios as [$config, $rows]) {
			$payment = $this->payment();
			$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $this->objectService(rows: $rows)], config: $config);
			$provider->setPaymentService($payment);
			$this->logger->expects($this->once())->method('info')
				->with('Pipelinq: no payment method on file — charge skipped', ['booking' => 'b-1', 'customer' => 'cust-1', 'kind' => 'no-show']);
			$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
			$this->assertSame([], $payment->charges);
		}
	}//end testNoPaymentMethodOnFileSkips()

	/**
	 * A booking without a customer is never charged.
	 *
	 * @return void
	 */
	public function testBookingWithoutCustomerSkips(): void {
		$payment = $this->payment();
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $this->objectService(rows: ['booking/b-1' => ['status' => 'no-show']])]);
		$provider->setPaymentService($payment);
		$this->logger->expects($this->once())->method('info')
			->with('Pipelinq: no payment method on file — charge skipped', ['booking' => 'b-1', 'customer' => '', 'kind' => 'no-show']);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertSame([], $payment->charges);
	}//end testBookingWithoutCustomerSkips()

	/**
	 * A declined charge is logged and leaves the booking unstamped.
	 *
	 * @return void
	 */
	public function testFailedChargeIsNotStamped(): void {
		$objects = $this->objectService(rows: self::chargeableRows());
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $objects]);
		$provider->setPaymentService($this->payment(throws: true));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: openconnector chargeCustomer failed', ['booking' => 'b-1', 'kind' => 'no-show', 'cents' => 1000]);

		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertSame([], $objects->saves);
	}//end testFailedChargeIsNotStamped()

	/**
	 * Stamp degrades: booking gone at stamp time, save throws (logged).
	 *
	 * @return void
	 */
	public function testStampDegrades(): void {
		// Booking readable once for the charge, then gone at stamp time.
		$objects = new class(self::chargeableRows()) {
			/** @var int */
			private int $bookingReads = 0;

			/**
			 * @param array<string, mixed> $rows Rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param string|int $id      Id.
			 * @param mixed      $options Options.
			 *
			 * @return mixed
			 */
			public function find(string|int $id, mixed $options = null): mixed {
				if ($options->schema === 'booking' && ++$this->bookingReads > 1) {
					return null;
				}

				return ($this->rows[$options->schema . '/' . $id] ?? null);
			}

			/**
			 * @return void
			 */
			public function saveObject(): void {
				throw new \LogicException('must not save');
			}
		};
		$payment = $this->payment();
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $objects]);
		$provider->setPaymentService($payment);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertCount(1, $payment->charges);

		// Save fails: logged.
		$provider = $this->provider(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $this->objectService(rows: self::chargeableRows(), saveThrows: true)]);
		$provider->setPaymentService($this->payment());
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: booking stamp save failed', ['booking' => 'b-1', 'field' => 'noShowFeeChargedAt']);
		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
	}//end testStampDegrades()

	/**
	 * Stamping is skipped when the ObjectService disappears between charge and stamp.
	 *
	 * @return void
	 */
	public function testStampSkippedWhenStoreUnavailable(): void {
		$objects = $this->objectService(rows: self::chargeableRows());
		$calls = 0;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, &$calls) {
				// Booking + contact reads succeed; the stamp's lookup fails.
				if (++$calls > 2) {
					throw new RuntimeException('gone');
				}

				return $objects;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => 'pipelinq', 'booking_schema' => 'booking', 'contact_schema' => 'contact', 'appointment_payment_source' => 'mollie'][$key] ?? $default
		);
		$provider = new AppointmentPaymentProvider(container: $container, appConfig: $appConfig, logger: $this->createMock(LoggerInterface::class), registerResolver: new RegisterResolverService(appConfig: $appConfig));
		$payment = $this->payment();
		$provider->setPaymentService($payment);

		$provider->chargeNoShowFee(bookingId: 'b-1', amount: 10.0);
		$this->assertCount(1, $payment->charges);
		$this->assertSame([], $objects->saves);
	}//end testStampSkippedWhenStoreUnavailable()
}//end class
