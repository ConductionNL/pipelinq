<?php

/**
 * Pipelinq EventCancellation.
 *
 * Cancelling an event registration and refilling the freed place.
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
 * Cancelling an event registration and refilling the freed place.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait EventCancellation {

	/**
	 * Save a registration as cancelled, off the waitlist.
	 *
	 * @param array<string, mixed> $registration   The registration.
	 * @param string               $registrationId The registration id.
	 *
	 * @return array<string, mixed> The saved registration (the unsaved one when the save failed).
	 */
	private function saveCancelled(array $registration, string $registrationId): array {
		$registration['status'] = 'cancelled';
		$registration['cancelledAt'] = $this->now();
		unset($registration['waitlistPosition']);
		return ($this->store->save(schemaSlug: $this->registrationSlug(), payload: $registration, id: $registrationId) ?? $registration);
	}//end saveCancelled()

	/**
	 * After a cancellation: move the first fitting person up when a confirmed place freed, renumber the waitlist.
	 *
	 * @param string $eventId   The event id.
	 * @param string $wasStatus The status before the cancellation.
	 *
	 * @return array<string, mixed>|null Whoever moved up, or null.
	 */
	private function refillEvent(string $eventId, string $wasStatus): array|null {
		$event = $this->event(eventId: $eventId);
		$promoted = null;
		if ($event !== null && $wasStatus === 'confirmed') {
			$promoted = $this->promote(event: $event);
		}

		if ($event !== null) {
			$this->renumberWaitlist(eventId: $eventId);
			$this->syncFull(event: $event);
		}

		return $promoted;
	}//end refillEvent()
}//end trait
