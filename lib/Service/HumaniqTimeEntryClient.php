<?php

/**
 * Pipelinq HumaniqTimeEntryClient.
 *
 * The one place pipelinq asks humaniq to book hours. Hours live in humaniq's
 * TimeEntry; pipelinq never writes humaniq's register (ADR-022, ADR-066) and
 * books through humaniq's public TimeEntryRequestedEvent instead (ADR-041).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use Throwable;

/**
 * Books one billing line's hours through humaniq's write seam.
 *
 * The event is named by string and found behind class_exists(), so pipelinq
 * stays installable without humaniq and imports none of its classes
 * (gate-27). Every failure answers `booked: false` with a code; nothing throws.
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */
class HumaniqTimeEntryClient {

	/**
	 * humaniq's write seam.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public const BOOK_EVENT = 'OCA\\Humaniq\\Event\\TimeEntryRequestedEvent';

	/**
	 * The code for "humaniq could not answer".
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public const CODE_UNAVAILABLE = 'unavailable';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 * @param string           $bookEvent  The write seam's class, replaceable in a test.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
		private readonly string $bookEvent = self::BOOK_EVENT,
	) {
	}//end __construct()

	/**
	 * Whether humaniq's write seam exists on this instance.
	 *
	 * @return bool True when the event class is loadable.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function canBook(): bool {
		return class_exists($this->bookEvent) === true;
	}//end canBook()

	/**
	 * Ask humaniq to book these hours.
	 *
	 * @param array<string, mixed> $request user, date, hours, description, domainObjectType, domainObjectRef, origin.
	 *
	 * @return array{booked: bool, entryId: string, created: bool, code: string, reason: string} The outcome.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function book(array $request): array {
		if ($this->canBook() === false) {
			return $this->notBooked(code: self::CODE_UNAVAILABLE, reason: 'humaniq or its time entry event is not installed');
		}

		try {
			$event = new ($this->bookEvent)('pipelinq', $request);
			if (($event instanceof Event) === false) {
				return $this->notBooked(code: self::CODE_UNAVAILABLE, reason: 'the time entry event is not an event');
			}

			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			return $this->notBooked(code: self::CODE_UNAVAILABLE, reason: 'the booking failed: '.$e->getMessage());
		}

		return $this->readAnswer(event: $event);
	}//end book()

	/**
	 * Read humaniq's answer off the dispatched event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{booked: bool, entryId: string, created: bool, code: string, reason: string} The outcome.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function readAnswer(Event $event): array {
		$refusal = $this->call(event: $event, method: 'getRefusal');
		if (is_array($refusal) === true) {
			return $this->notBooked(code: (string)($refusal['code'] ?? self::CODE_UNAVAILABLE), reason: (string)($refusal['reason'] ?? ''));
		}

		$result = $this->call(event: $event, method: 'getResult');
		$entryId = '';
		if (is_array($result) === true && is_array($result['entry'] ?? null) === true) {
			$entryId = trim((string)($result['entry']['id'] ?? ''));
		}

		if ($entryId === '') {
			return $this->notBooked(code: self::CODE_UNAVAILABLE, reason: 'humaniq did not answer with a time entry');
		}

		return ['booked' => true, 'entryId' => $entryId, 'created' => (($result['created'] ?? true) !== false), 'code' => '', 'reason' => ''];
	}//end readAnswer()

	/**
	 * Call an answer getter when the event has it.
	 *
	 * @param Event  $event  The dispatched event.
	 * @param string $method The getter.
	 *
	 * @return mixed The getter's value, or null.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function call(Event $event, string $method): mixed {
		if (method_exists($event, $method) === false) {
			return null;
		}

		return $event->$method();
	}//end call()

	/**
	 * An outcome without a booking.
	 *
	 * @param string $code   The refusal code.
	 * @param string $reason The reason.
	 *
	 * @return array{booked: bool, entryId: string, created: bool, code: string, reason: string} The outcome.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function notBooked(string $code, string $reason): array {
		return ['booked' => false, 'entryId' => '', 'created' => false, 'code' => $code, 'reason' => $reason];
	}//end notBooked()
}//end class
