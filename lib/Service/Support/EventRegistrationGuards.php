<?php

/**
 * Pipelinq EventRegistrationGuards.
 *
 * The refusal checks and saved outcome of an event registration.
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

use OCA\Pipelinq\Service\Marketing\EventRegistrationOutcome;

/**
 * The refusal checks and saved outcome of an event registration.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait EventRegistrationGuards {

	/**
	 * The outcome for an event that takes no registrations or a person already registered, else null.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param string               $email The normalised email.
	 *
	 * @return EventRegistrationOutcome|null
	 */
	private function closedOrDuplicate(array $event, string $email): EventRegistrationOutcome|null {
		$eventId = $this->store->idOf(payload: $event);
		if ($eventId === '' || $this->isTaking(event: $event) === false) {
			return new EventRegistrationOutcome(status: EventRegistrationOutcome::CLOSED);
		}

		$existing = $this->activeRegistrationFor(eventId: $eventId, email: $email);
		if ($existing !== null) {
			return new EventRegistrationOutcome(status: EventRegistrationOutcome::DUPLICATE, registration: $existing);
		}

		return null;
	}//end closedOrDuplicate()

	/**
	 * Whether a party of this size still fits (an event without capacity always fits).
	 *
	 * @param array<string, mixed> $event The event.
	 * @param int                  $size  The party size.
	 *
	 * @return bool
	 */
	private function hasPlaceFor(array $event, int $size): bool {
		$capacity = (int)($event['capacity'] ?? 0);
		return $capacity <= 0 || ($this->placesTaken(eventId: $this->store->idOf(payload: $event)) + $size) <= $capacity;
	}//end hasPlaceFor()

	/**
	 * Save a new registration; a confirmed place on a capped event updates the count.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param array<string, mixed> $row   The registration; `confirmed` when it got a place.
	 *
	 * @return array<string, mixed>|null The saved registration, or null when the save failed.
	 */
	private function saveRegistration(array $event, array $row): array|null {
		$hasPlace = ($row['status'] === 'confirmed');
		$saved = $this->store->save(schemaSlug: $this->registrationSlug(), payload: $row);
		if ($saved === null) {
			return null;
		}

		$capacity = (int)($event['capacity'] ?? 0);
		if ($hasPlace === true && $capacity > 0) {
			$saved = $this->recount(event: $event, saved: $saved);
		}

		return $saved;
	}//end saveRegistration()

	/**
	 * REGISTERED for a confirmed registration, WAITLISTED otherwise.
	 *
	 * @param array<string, mixed> $saved The saved registration.
	 *
	 * @return EventRegistrationOutcome
	 */
	private function registeredOutcome(array $saved): EventRegistrationOutcome {
		if ((string)($saved['status'] ?? '') === 'confirmed') {
			return new EventRegistrationOutcome(status: EventRegistrationOutcome::REGISTERED, registration: $saved);
		}

		return new EventRegistrationOutcome(status: EventRegistrationOutcome::WAITLISTED, registration: $saved);
	}//end registeredOutcome()

	/**
	 * The registration of this email address that still holds or waits for a place.
	 *
	 * @param string $eventId The event id.
	 * @param string $email   The lower-cased address.
	 *
	 * @return array<string, mixed>|null The registration.
	 */
	private function activeRegistrationFor(string $eventId, string $email): ?array {
		if ($email === '') {
			return null;
		}

		foreach ($this->store->findAll(schemaSlug: $this->registrationSlug(), filters: ['event' => $eventId]) as $row) {
			$sameAddress = strtolower(trim((string)($row['email'] ?? ''))) === $email;
			if ($sameAddress === true && (string)($row['status'] ?? '') !== 'cancelled') {
				return $row;
			}
		}

		return null;
	}//end activeRegistrationFor()

	/**
	 * Places taken by confirmed registrations.
	 *
	 * @param string $eventId The event id.
	 *
	 * @return int The places taken.
	 */
	private function placesTaken(string $eventId): int {
		$taken = 0;
		foreach ($this->registrationsWithStatus(eventId: $eventId, status: 'confirmed') as $row) {
			$taken += $this->sizeOf(registration: $row);
		}

		return $taken;
	}//end placesTaken()
}//end trait
