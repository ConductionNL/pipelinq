<?php

/**
 * Contract of BookingService
 *
 * The public surface of BookingService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use InvalidArgumentException;

/**
 * Contract of BookingService: the staff lifecycle transitions on top of the
 * customer-facing operations in BookingCustomerInterface.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BookingServiceInterface extends BookingCustomerInterface {

	/**
	 * App-config key for the Booking schema id/slug.
	 *
	 * @var string
	 */
	public const BOOKING_SCHEMA_KEY = 'booking_schema';

	/**
	 * Mark a confirmed booking as completed.
	 *
	 * @param string $bookingId Booking UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function completeBooking(string $bookingId): void;

	/**
	 * Confirm a pending-deposit booking.
	 *
	 * Sets `confirmationSentAt` (member 07 marks the seam) and appends a
	 * statusHistory entry. No-op when the booking is already confirmed.
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $reason Human-readable reason (e.g. "Deposit cleared").
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function confirmBooking(string $bookingId, string $reason): void;

	/**
	 * Mark a booking as a no-show.
	 *
	 * Increments the customer's lifetime no-show count and (when wired) queues
	 * the no-show fee through the payment seam — but the fee is OPTIONAL: when
	 * the customer has no payment method on file the no-show is still recorded
	 * (REQ-APT-011 scenario 2).
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $staffUserId Staff user UID (echoed into statusHistory).
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function markNoShow(string $bookingId, string $staffUserId): void;
}//end interface
