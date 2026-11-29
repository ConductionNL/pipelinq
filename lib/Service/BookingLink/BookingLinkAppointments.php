<?php

/**
 * Pipelinq BookingLinkAppointments.
 *
 * What the booker of an appointment made through a booking link may do with
 * it afterwards, from the address in their confirmation: see it and cancel
 * it. Moving it is cancelling it and booking a new slot from the week of the
 * same link. The link's token and the booking's reference together are the
 * whole authorisation. A cancellation marks the booking cancelled in the
 * owner's list under "Booked through the link" and mails the owner an
 * iCalendar METHOD:CANCEL asking them to remove it from their calendar;
 * pipelinq does not change the event itself (FINISH-ORDER decision 29 Nov
 * 2026, booking link reschedule/cancel option (a), OCP only). An appointment
 * that has started, or that was cancelled already, cannot be changed.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BookingLink
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BookingLink;

use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Read and cancel an appointment booked through a booking link.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */
class BookingLinkAppointments {

	/**
	 * The state of an appointment that can still be moved or cancelled; also the outcome of a cancellation.
	 *
	 * @var string
	 */
	public const OPEN = 'open';

	/**
	 * The outcome of a cancellation that was made.
	 *
	 * @var string
	 */
	public const CANCELLED_NOW = 'cancelled-now';

	/**
	 * The state of an appointment that was cancelled before.
	 *
	 * @var string
	 */
	public const CANCELLED = 'cancelled';

	/**
	 * The state of an appointment that has started or is over.
	 *
	 * @var string
	 */
	public const PAST = 'past';

	/**
	 * The state for a link nobody holds.
	 *
	 * @var string
	 */
	public const UNKNOWN_LINK = 'unknown-link';

	/**
	 * The state for a reference the owner's list does not hold.
	 *
	 * @var string
	 */
	public const UNKNOWN_APPOINTMENT = 'unknown-appointment';

	/**
	 * Constructor.
	 *
	 * @param BookingLinkTokens       $tokens       Finds the user behind a link.
	 * @param BookingLinkLog          $log          The bookings made through the link.
	 * @param BookingLinkConfirmation $confirmation The mail to the owner.
	 * @param BookingLinkOwner        $owners       The owner's name and zone.
	 * @param ITimeFactory            $time         The clock.
	 */
	public function __construct(
		private readonly BookingLinkTokens $tokens,
		private readonly BookingLinkLog $log,
		private readonly BookingLinkConfirmation $confirmation,
		private readonly BookingLinkOwner $owners,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * An appointment booked through a link, and whether it can still be changed.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference from the confirmation.
	 *
	 * @return array<string, mixed> `state` (one of the state constants of this class); for a known
	 *                              appointment also `owner` (display name), `zone` and `appointment`
	 *                              (`start`, `end`, `name`, `channel`, `subject`).
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function find(string $token, string $ref): array {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return ['state' => self::UNKNOWN_LINK];
		}

		$entry = $this->log->find(owner: $owner, ref: $ref);
		if ($entry === null) {
			return ['state' => self::UNKNOWN_APPOINTMENT];
		}

		return [
			'state' => $this->stateOf(entry: $entry),
			'owner' => $this->owners->displayName(owner: $owner),
			'zone' => $this->owners->zone(owner: $owner)->getName(),
			'appointment' => [
				'start' => $entry['start'],
				'end' => $entry['end'],
				'name' => $entry['name'],
				'channel' => $entry['channel'],
				'subject' => $entry['subject'],
			],
		];
	}//end find()

	/**
	 * Cancel an appointment booked through a link and tell the owner.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference from the confirmation.
	 *
	 * @return string `cancelled-now`, or the state that kept it from being cancelled.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function cancel(string $token, string $ref): string {
		$owner = $this->tokens->ownerOf(token: $token);
		if ($owner === null) {
			return self::UNKNOWN_LINK;
		}

		$entry = $this->log->find(owner: $owner, ref: $ref);
		if ($entry === null) {
			return self::UNKNOWN_APPOINTMENT;
		}

		$state = $this->stateOf(entry: $entry);
		if ($state !== self::OPEN) {
			return $state;
		}

		if ($this->log->markCancelled(owner: $owner, ref: $ref) === false) {
			return self::CANCELLED;
		}

		$this->confirmation->cancelled(owner: $owner, booking: $entry);
		return self::CANCELLED_NOW;
	}//end cancel()

	/**
	 * Whether a listed booking is open, cancelled or past.
	 *
	 * @param array<string, string> $entry The booking as the list holds it.
	 *
	 * @return string One of `open`, `cancelled` and `past`.
	 */
	private function stateOf(array $entry): string {
		if ($entry['status'] === BookingLinkLog::CANCELLED) {
			return self::CANCELLED;
		}

		$start = strtotime($entry['start']);
		if ($start === false || $start <= $this->time->getTime()) {
			return self::PAST;
		}

		return self::OPEN;
	}//end stateOf()
}//end class
