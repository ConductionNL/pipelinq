<?php

/**
 * Unit tests for the EventCancellation trait: saving a cancelled registration and refilling the event.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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
 * Spec: none, no behaviour change (tests only).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\EventCancellation;
use PHPUnit\Framework\TestCase;

/**
 * The trait is exercised through a small host that records what it is asked to do.
 */
class EventCancellationPr6047Test extends TestCase {

	/**
	 * Build a host class that uses the trait, with a fake store and event helpers.
	 *
	 * @param array<string, mixed>|null $event    What `event()` returns.
	 * @param array<string, mixed>|null $saved    What the store answers to a save (null: the save failed).
	 * @param array<string, mixed>|null $promoted What `promote()` returns.
	 *
	 * @return object The host.
	 */
	private function host(?array $event, ?array $saved, ?array $promoted): object {
		return new class($event, $saved, $promoted) {
			use EventCancellation;

			/**
			 * What the host was asked to do, in order.
			 *
			 * @var array<int, mixed>
			 */
			public array $calls = [];

			/**
			 * The fake store; records each save and answers with a fixed result.
			 *
			 * @var object
			 */
			public object $store;

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>|null $event    The event.
			 * @param array<string, mixed>|null $saved    The save result.
			 * @param array<string, mixed>|null $promoted The promoted registration.
			 */
			public function __construct(private ?array $event, ?array $saved, private ?array $promoted) {
				$host        = $this;
				$this->store = new class($host, $saved) {
					/**
					 * Constructor.
					 *
					 * @param object                    $host  The host recording calls.
					 * @param array<string, mixed>|null $saved The save result.
					 */
					public function __construct(private object $host, private ?array $saved) {
					}

					/**
					 * Record the save and answer.
					 *
					 * @param string               $schemaSlug The schema.
					 * @param array<string, mixed> $payload    The payload.
					 * @param string|null          $id         The id.
					 *
					 * @return array<string, mixed>|null
					 */
					public function save(string $schemaSlug, array $payload, ?string $id = null): ?array {
						$this->host->calls[] = ['save', $schemaSlug, $payload, $id];
						return $this->saved;
					}
				};
			}

			/**
			 * The clock.
			 *
			 * @return string
			 */
			private function now(): string {
				return '2026-12-27T10:00:00+00:00';
			}

			/**
			 * The registration schema slug.
			 *
			 * @return string
			 */
			private function registrationSlug(): string {
				return 'eventRegistration';
			}

			/**
			 * The event, or null.
			 *
			 * @param string $eventId The event id.
			 *
			 * @return array<string, mixed>|null
			 */
			private function event(string $eventId): ?array {
				return $this->event;
			}

			/**
			 * Move the first fitting person up.
			 *
			 * @param array<string, mixed> $event The event.
			 *
			 * @return array<string, mixed>|null
			 */
			private function promote(array $event): ?array {
				$this->calls[] = ['promote'];
				return $this->promoted;
			}

			/**
			 * Renumber the waitlist.
			 *
			 * @param string $eventId The event id.
			 *
			 * @return void
			 */
			private function renumberWaitlist(string $eventId): void {
				$this->calls[] = ['renumber', $eventId];
			}

			/**
			 * Sync the event's full flag.
			 *
			 * @param array<string, mixed> $event The event.
			 *
			 * @return void
			 */
			private function syncFull(array $event): void {
				$this->calls[] = ['syncFull'];
			}

			/**
			 * Run saveCancelled.
			 *
			 * @param array<string, mixed> $registration The registration.
			 * @param string               $id           The id.
			 *
			 * @return array<string, mixed>
			 */
			public function cancel(array $registration, string $id): array {
				return $this->saveCancelled(registration: $registration, registrationId: $id);
			}

			/**
			 * Run refillEvent.
			 *
			 * @param string $eventId   The event id.
			 * @param string $wasStatus The status before the cancellation.
			 *
			 * @return array<string, mixed>|null
			 */
			public function refill(string $eventId, string $wasStatus): ?array {
				return $this->refillEvent(eventId: $eventId, wasStatus: $wasStatus);
			}
		};
	}//end host()

	/**
	 * A cancelled registration is saved with its status, a timestamp and no waitlist place.
	 *
	 * @return void
	 */
	public function testACancelledRegistrationLeavesTheWaitlist(): void {
		$saved = ['id' => 'r1', 'status' => 'cancelled'];
		$host  = $this->host(event: null, saved: $saved, promoted: null);

		$result = $host->cancel(['name' => 'Anna', 'status' => 'waitlisted', 'waitlistPosition' => 3], 'r1');

		$this->assertSame(expected: $saved, actual: $result);
		[$call, $slug, $payload, $id] = $host->calls[0];
		$this->assertSame(expected: 'eventRegistration', actual: $slug);
		$this->assertSame(expected: 'r1', actual: $id);
		$this->assertSame(expected: 'cancelled', actual: $payload['status']);
		$this->assertSame(expected: '2026-12-27T10:00:00+00:00', actual: $payload['cancelledAt']);
		$this->assertArrayNotHasKey(key: 'waitlistPosition', array: $payload);
		$this->assertSame(expected: 'Anna', actual: $payload['name']);
	}//end testACancelledRegistrationLeavesTheWaitlist()

	/**
	 * When the store cannot save, the caller gets the unsaved cancelled registration back.
	 *
	 * @return void
	 */
	public function testAFailedSaveReturnsTheUnsavedRegistration(): void {
		$host = $this->host(event: null, saved: null, promoted: null);

		$result = $host->cancel(['name' => 'Anna', 'waitlistPosition' => 1], 'r1');

		$this->assertSame(expected: 'cancelled', actual: $result['status']);
		$this->assertSame(expected: '2026-12-27T10:00:00+00:00', actual: $result['cancelledAt']);
		$this->assertArrayNotHasKey(key: 'waitlistPosition', array: $result);
	}//end testAFailedSaveReturnsTheUnsavedRegistration()

	/**
	 * A freed confirmed place moves the first waiting person up, then renumbers and syncs.
	 *
	 * @return void
	 */
	public function testAFreedConfirmedPlaceIsRefilled(): void {
		$promoted = ['id' => 'r9', 'status' => 'confirmed'];
		$host     = $this->host(event: ['id' => 'e1'], saved: null, promoted: $promoted);

		$result = $host->refill('e1', 'confirmed');

		$this->assertSame(expected: $promoted, actual: $result);
		$this->assertSame(expected: [['promote'], ['renumber', 'e1'], ['syncFull']], actual: $host->calls);
	}//end testAFreedConfirmedPlaceIsRefilled()

	/**
	 * A cancelled waitlist place promotes nobody but still renumbers and syncs.
	 *
	 * @return void
	 */
	public function testACancelledWaitlistPlacePromotesNobody(): void {
		$host = $this->host(event: ['id' => 'e1'], saved: null, promoted: ['id' => 'r9']);

		$result = $host->refill('e1', 'waitlisted');

		$this->assertNull(actual: $result);
		$this->assertSame(expected: [['renumber', 'e1'], ['syncFull']], actual: $host->calls);
	}//end testACancelledWaitlistPlacePromotesNobody()

	/**
	 * An unknown event changes nothing and promotes nobody.
	 *
	 * @return void
	 */
	public function testAnUnknownEventChangesNothing(): void {
		$host = $this->host(event: null, saved: null, promoted: ['id' => 'r9']);

		$this->assertNull(actual: $host->refill('gone', 'confirmed'));
		$this->assertSame(expected: [], actual: $host->calls);
	}//end testAnUnknownEventChangesNothing()
}//end class
