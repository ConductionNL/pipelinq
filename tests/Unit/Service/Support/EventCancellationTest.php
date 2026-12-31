<?php

/**
 * Unit tests for the EventCancellation trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\EventCancellation;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the EventCancellation trait, through a small host class.
 */
class EventCancellationTest extends TestCase {

	/**
	 * Build a host that records what the trait asks of it.
	 *
	 * @param array<string, mixed>|null $event     The event the host finds, or null.
	 * @param array<string, mixed>|null $saved     What the store answers a save with.
	 *
	 * @return object The host.
	 */
	private function host(?array $event, ?array $saved=null): object {
		return new class($event, $saved) {
			use EventCancellation;

			/** @var array<int, string> */
			public array $calls = [];

			/** @var array<string, mixed>|null */
			public ?array $lastPayload = null;

			/** @var array<int, string> The schema slug and id of the last save. */
			public array $lastTarget = [];

			public object $store;

			/**
			 * @param array<string, mixed>|null $event The event.
			 * @param array<string, mixed>|null $saved The save answer.
			 */
			public function __construct(private ?array $event, ?array $saved) {
				$host = $this;
				$this->store = new class($host, $saved) {
					public function __construct(private object $host, private ?array $saved) {
					}

					public function save(string $schemaSlug, array $payload, string $id): ?array {
						$this->host->lastPayload = $payload;
						$this->host->lastTarget  = [$schemaSlug, $id];
						return $this->saved;
					}
				};
			}

			private function now(): string {
				return '2026-12-27T10:00:00+00:00';
			}

			private function registrationSlug(): string {
				return 'registration';
			}

			private function event(string $eventId): ?array {
				return $this->event;
			}

			private function promote(array $event): ?array {
				$this->calls[] = 'promote';
				return ['id' => 'next'];
			}

			private function renumberWaitlist(string $eventId): void {
				$this->calls[] = 'renumber';
			}

			private function syncFull(array $event): void {
				$this->calls[] = 'sync';
			}

			public function cancel(array $registration, string $id): array {
				return $this->saveCancelled(registration: $registration, registrationId: $id);
			}

			public function refill(string $eventId, string $was): ?array {
				return $this->refillEvent(eventId: $eventId, wasStatus: $was);
			}
		};
	}//end host()

	/**
	 * A cancelled registration is saved without its waitlist position, with the time.
	 *
	 * @return void
	 */
	public function testCancelSavesStatusAndDropsWaitlistPosition(): void {
		$saved = ['status' => 'cancelled', 'id' => 'r1'];
		$host  = $this->host(null, $saved);

		$result = $host->cancel(['name' => 'Anna', 'status' => 'waitlist', 'waitlistPosition' => 3], 'r1');

		$this->assertSame($saved, $result);
		$this->assertSame(['registration', 'r1'], $host->lastTarget);
		$this->assertSame('Anna', $host->lastPayload['name']);
		$this->assertSame('cancelled', $host->lastPayload['status']);
		$this->assertSame('2026-12-27T10:00:00+00:00', $host->lastPayload['cancelledAt']);
		$this->assertArrayNotHasKey('waitlistPosition', $host->lastPayload);
	}//end testCancelSavesStatusAndDropsWaitlistPosition()

	/**
	 * When the save fails the unsaved cancelled registration is returned.
	 *
	 * @return void
	 */
	public function testCancelReturnsTheUnsavedRegistrationWhenSaveFails(): void {
		$host = $this->host(null, null);

		$result = $host->cancel(['status' => 'confirmed', 'waitlistPosition' => 1], 'r1');

		$this->assertSame('cancelled', $result['status']);
		$this->assertSame('2026-12-27T10:00:00+00:00', $result['cancelledAt']);
		$this->assertArrayNotHasKey('waitlistPosition', $result);
	}//end testCancelReturnsTheUnsavedRegistrationWhenSaveFails()

	/**
	 * A freed confirmed place promotes the next person, then renumbers and syncs.
	 *
	 * @return void
	 */
	public function testConfirmedCancellationPromotesThenRenumbers(): void {
		$host = $this->host(['id' => 'e1']);

		$promoted = $host->refill('e1', 'confirmed');

		$this->assertSame(['id' => 'next'], $promoted);
		$this->assertSame(['promote', 'renumber', 'sync'], $host->calls);
	}//end testConfirmedCancellationPromotesThenRenumbers()

	/**
	 * A cancelled waitlist place frees nothing: no promotion, but still renumbered.
	 *
	 * @return void
	 */
	public function testWaitlistCancellationOnlyRenumbers(): void {
		$host = $this->host(['id' => 'e1']);

		$promoted = $host->refill('e1', 'waitlist');

		$this->assertNull($promoted);
		$this->assertSame(['renumber', 'sync'], $host->calls);
	}//end testWaitlistCancellationOnlyRenumbers()

	/**
	 * An event that no longer exists leaves nothing to refill.
	 *
	 * @return void
	 */
	public function testMissingEventDoesNothing(): void {
		$host = $this->host(null);

		$this->assertNull($host->refill('gone', 'confirmed'));
		$this->assertSame([], $host->calls);
	}//end testMissingEventDoesNothing()
}//end class
