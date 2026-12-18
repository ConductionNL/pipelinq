<?php

/**
 * Pipelinq EventWaitlist.
 *
 * Waitlist promotion, renumbering and the attendance touchpoint of an event.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * Waitlist promotion, renumbering and the attendance touchpoint of an event.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait EventWaitlist {

	/**
	 * Put a row on the end of the waiting list.
	 *
	 * @param array<string, mixed> $row     The registration.
	 * @param string               $eventId The event id.
	 *
	 * @return array<string, mixed> The row, waitlisted.
	 */
	private function waitlisted(array $row, string $eventId): array {
		$row['status'] = 'waitlist';
		$row['waitlistPosition'] = (count($this->registrationsWithStatus(eventId: $eventId, status: 'waitlist')) + 1);
		return $row;
	}//end waitlisted()

	/**
	 * Count again after writing; past the capacity, the saved registration moves to the waiting list.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param array<string, mixed> $saved The registration just written with a place.
	 *
	 * @return array<string, mixed> The registration as it stands.
	 */
	private function recount(array $event, array $saved): array {
		$eventId = $this->store->idOf(payload: $event);
		$savedId = $this->store->idOf(payload: $saved);
		$capacity = (int)($event['capacity'] ?? 0);

		$taken = 0;
		foreach ($this->registrationsWithStatus(eventId: $eventId, status: 'confirmed') as $row) {
			$taken += $this->sizeOf(registration: $row);
			if ($this->store->idOf(payload: $row) !== $savedId) {
				continue;
			}

			if ($taken <= $capacity) {
				return $saved;
			}

			$moved = $this->waitlisted(row: $saved, eventId: $eventId);
			return ($this->store->save(schemaSlug: $this->registrationSlug(), payload: $moved, id: $savedId) ?? $moved);
		}

		return $saved;
	}//end recount()

	/**
	 * Give a freed place to the first person waiting whose party fits.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return array<string, mixed>|null The registration that moved up.
	 */
	private function promote(array $event): ?array {
		$eventId = $this->store->idOf(payload: $event);
		$capacity = (int)($event['capacity'] ?? 0);
		$free = PHP_INT_MAX;
		if ($capacity > 0) {
			$free = ($capacity - $this->placesTaken(eventId: $eventId));
		}

		foreach ($this->registrationsWithStatus(eventId: $eventId, status: 'waitlist') as $row) {
			if ($this->sizeOf(registration: $row) > $free) {
				continue;
			}

			$row['status'] = 'confirmed';
			unset($row['waitlistPosition']);
			$id = $this->store->idOf(payload: $row);
			return ($this->store->save(schemaSlug: $this->registrationSlug(), payload: $row, id: $id) ?? $row);
		}

		return null;
	}//end promote()

	/**
	 * Number the waiting list 1, 2, 3 in arrival order.
	 *
	 * @param string $eventId The event id.
	 *
	 * @return void
	 */
	private function renumberWaitlist(string $eventId): void {
		$position = 0;
		foreach ($this->registrationsWithStatus(eventId: $eventId, status: 'waitlist') as $row) {
			$position++;
			if ((int)($row['waitlistPosition'] ?? 0) === $position) {
				continue;
			}

			$row['waitlistPosition'] = $position;
			$this->store->save(schemaSlug: $this->registrationSlug(), payload: $row, id: $this->store->idOf(payload: $row));
		}
	}//end renumberWaitlist()

	/**
	 * Keep the event's `full` status in step with its places.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return void
	 */
	private function syncFull(array $event): void {
		$status = (string)($event['signupStatus'] ?? '');
		$capacity = (int)($event['capacity'] ?? 0);
		if ($capacity <= 0 || in_array($status, self::TAKING, true) === false) {
			return;
		}

		$eventId = $this->store->idOf(payload: $event);
		$wanted = 'open';
		if ($this->placesTaken(eventId: $eventId) >= $capacity) {
			$wanted = 'full';
		}

		if ($wanted === $status) {
			return;
		}

		$event['signupStatus'] = $wanted;
		$this->store->save(schemaSlug: $this->eventSlug(), payload: $event, id: $eventId);
	}//end syncFull()

	/**
	 * Append the `attend` touchpoint, once per registration.
	 *
	 * @param string               $registrationId The registration id.
	 * @param array<string, mixed> $registration   The registration.
	 *
	 * @return void
	 */
	private function appendAttendTouchpoint(string $registrationId, array $registration): void {
		$event = $this->event(eventId: (string)($registration['event'] ?? ''));
		$campaignId = trim((string)($event['campaign'] ?? ''));
		$nonce = 'attend:' . $registrationId;
		if ($campaignId === '' || $this->touchpoints->existsForNonce(nonce: $nonce) === true) {
			return;
		}

		$this->touchpoints->append(
			touchpoint: [
				'campaignId' => $campaignId,
				'contactId' => (string)($registration['contact'] ?? ''),
				'leadId' => (string)($registration['lead'] ?? ''),
				'kind' => 'attend',
				'channel' => 'event',
				'sourceRef' => (string)($registration['event'] ?? ''),
				'occurredAt' => (string)($registration['checkedInAt'] ?? $this->now()),
				'nonce' => $nonce,
			]
		);
	}//end appendAttendTouchpoint()
}//end trait
