<?php

/**
 * Pipelinq appointment seams
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Attaches the optional appointment collaborators to a freshly built booking or availability service.
 *
 * Each seam is attached inside its OWN try: a container that cannot build the
 * calendar provider still leaves the email and payment seams attached. A seam
 * that fails to wire stays null and the documented degradation applies:
 * bookings still transition, the fee is still recorded, nothing is transported.
 *
 *  - confirmation email (chain member 07): mail on booking create and confirm.
 *  - calendar leaf (member 10): leaf-synced staff VEVENTs block slots, and a
 *    confirmed booking is pushed back to those calendars (REQ-APT-018).
 *  - fee payment (member 08): no-show and late-cancellation fees go to Integriq.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class AppointmentSeams {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container the collaborators come from.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Attach the calendar leaf to an availability service.
	 *
	 * @param AvailabilityService $service The service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function attachToAvailability(AvailabilityService $service): void {
		$this->attach(
			wire: function () use ($service): void {
				$service->setCalendarProvider(provider: $this->container->get(AppointmentCalendarLeafProvider::class));
			}
		);
	}//end attachToAvailability()

	/**
	 * Attach the confirmation email, the calendar leaf and the fee payment to a booking service.
	 *
	 * @param BookingService $service The service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function attachToBooking(BookingService $service): void {
		$this->attach(
			wire: function () use ($service): void {
				$service->setEmailProvider(provider: $this->container->get(AppointmentEmailService::class));
			}
		);
		// The same shared calendar provider the availability service holds.
		$this->attach(
			wire: function () use ($service): void {
				$service->setCalendarProvider(provider: $this->container->get(AppointmentCalendarLeafProvider::class));
			}
		);
		$this->attach(
			wire: function () use ($service): void {
				$service->setPaymentProvider(provider: $this->container->get(AppointmentPaymentProvider::class));
			}
		);
	}//end attachToBooking()

	/**
	 * Attach one seam; a collaborator that cannot be built leaves only this seam null.
	 *
	 * @param callable $wire Attaches the seam.
	 *
	 * @return void
	 */
	private function attach(callable $wire): void {
		try {
			$wire();
		} catch (Throwable $e) {
			// OpenRegister or this collaborator is unavailable. This seam stays
			// null; the other seams are unaffected.
		}
	}//end attach()
}//end class
