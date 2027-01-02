<?php

/**
 * Unit tests for the customer-facing booking contract and its wiring.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\BookingCustomerInterface;
use OCA\Pipelinq\Kernel\Contracts\BookingServiceInterface;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The booking service is the customer-facing booking contract, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class BookingCustomerBindingTest extends TestCase {

	/**
	 * The staff contract extends the customer contract, so the service implements both.
	 *
	 * @return void
	 */
	public function testTheBookingServiceIsTheCustomerContract(): void {
		$this->assertTrue(is_subclass_of(BookingServiceInterface::class, BookingCustomerInterface::class));
		$this->assertTrue(is_subclass_of(BookingService::class, BookingCustomerInterface::class));
	}//end testTheBookingServiceIsTheCustomerContract()

	/**
	 * ContractBindings aliases the customer contract to the booking service.
	 *
	 * @return void
	 */
	public function testTheCustomerContractIsAliasedToTheBookingService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(BookingService::class, ($aliases[BookingCustomerInterface::class] ?? null));
	}//end testTheCustomerContractIsAliasedToTheBookingService()
}//end class
