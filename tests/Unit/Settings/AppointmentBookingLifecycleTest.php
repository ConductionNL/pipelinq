<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * A booking for a service that asks a deposit starts in pending-deposit
 * (BookingService::initialStatus). OpenRegister refuses a create in any state
 * other than the lifecycle's `initial` or one of its `createStates`, so the
 * schema has to declare it, or every such booking is refused.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The booking lifecycle admits every state a new booking starts in.
 */
class AppointmentBookingLifecycleTest extends TestCase {

	/**
	 * The appointmentBooking lifecycle as the install imports it.
	 *
	 * @return array<string, mixed> The lifecycle annotation.
	 */
	private function lifecycle(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register  = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$lifecycle = ($register['components']['schemas']['appointmentBooking']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray(actual: $lifecycle, message: 'the booking schema must declare its lifecycle');

		return $lifecycle;
	}//end lifecycle()

	/**
	 * Both starting states of a booking may be set on create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function testABookingMayStartConfirmedOrAwaitingItsDeposit(): void {
		$lifecycle = $this->lifecycle();
		$startable = array_merge([$lifecycle['initial']], ($lifecycle['createStates'] ?? []));

		$this->assertContains(needle: 'confirmed', haystack: $startable);
		$this->assertContains(
			needle: 'pending-deposit',
			haystack: $startable,
			message: 'a booking for a service with a deposit starts in pending-deposit'
		);
	}//end testABookingMayStartConfirmedOrAwaitingItsDeposit()
}//end class
