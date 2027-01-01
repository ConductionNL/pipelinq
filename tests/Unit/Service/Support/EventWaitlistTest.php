<?php

/**
 * Behavioural tests for the EventWaitlist trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\EventWaitlist;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Waitlist promotion, renumbering, the full flag and the attend touchpoint.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\EventWaitlist::class)]
class EventWaitlistTest extends TestCase {

	/**
	 * Build a host that gives the trait an in-memory store.
	 *
	 * @param array<int, array<string, mixed>> $registrations The registrations on the event.
	 * @param array<string, mixed>             $event         The event.
	 *
	 * @return object The host.
	 */
	private function host(array $registrations, array $event = []): object {
		return new class($registrations, $event) {
			use EventWaitlist;

			public const TAKING = ['open', 'full'];

			/** @var array<int, array<string, mixed>> */
			public array $rows;

			/** @var array<int, array<string, mixed>> */
			public array $saves = [];

			/** @var array<int, array<string, mixed>> */
			public array $appended = [];

			/** @var array<string, mixed> */
			public array $eventRow;

			public object $store;

			public object $touchpoints;

			/**
			 * @param array<int, array<string, mixed>> $rows  The registrations.
			 * @param array<string, mixed>             $event The event.
			 */
			public function __construct(array $rows, array $event) {
				$this->rows = $rows;
				$this->eventRow = $event;
				$self = $this;
				$this->store = new class($self) {
					public function __construct(private object $host) {
					}

					public function idOf(array $payload): string {
						return (string)($payload['id'] ?? '');
					}

					public function save(string $schemaSlug, array $payload, ?string $id = null): array {
						$this->host->saves[] = ['slug' => $schemaSlug, 'payload' => $payload, 'id' => $id];
						return $payload;
					}
				};
				$this->touchpoints = new class($self) {
					public function __construct(private object $host) {
					}

					public function existsForNonce(string $nonce): bool {
						foreach ($this->host->appended as $touchpoint) {
							if ($touchpoint['nonce'] === $nonce) {
								return true;
							}
						}

						return false;
					}

					public function append(array $touchpoint): void {
						$this->host->appended[] = $touchpoint;
					}
				};
			}

			/**
			 * @param string $eventId The event id.
			 * @param string $status  The status.
			 * @return array<int, array<string, mixed>>
			 */
			private function registrationsWithStatus(string $eventId, string $status): array {
				return array_values(array_filter($this->rows, fn (array $row): bool => $row['status'] === $status));
			}

			/**
			 * @param array<string, mixed> $registration The registration.
			 * @return int
			 */
			private function sizeOf(array $registration): int {
				return (int)($registration['size'] ?? 1);
			}

			/**
			 * @param string $eventId The event id.
			 * @return int
			 */
			private function placesTaken(string $eventId): int {
				$taken = 0;
				foreach ($this->registrationsWithStatus(eventId: $eventId, status: 'confirmed') as $row) {
					$taken += $this->sizeOf(registration: $row);
				}

				return $taken;
			}

			/** @return string */
			private function registrationSlug(): string {
				return 'registration';
			}

			/** @return string */
			private function eventSlug(): string {
				return 'event';
			}

			/**
			 * @param string $eventId The event id.
			 * @return array<string, mixed>
			 */
			private function event(string $eventId): array {
				return $this->eventRow;
			}

			/** @return string */
			private function now(): string {
				return '2026-12-26T10:00:00+00:00';
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A waitlisted row goes to the end of the list.
	 *
	 * @return void
	 */
	public function testWaitlistedTakesTheNextPosition(): void {
		$host = $this->host([
			['id' => 'a', 'status' => 'waitlist'],
			['id' => 'b', 'status' => 'waitlist'],
		]);

		$row = $host->call('waitlisted', ['id' => 'c'], 'e1');

		$this->assertSame('waitlist', $row['status']);
		$this->assertSame(3, $row['waitlistPosition']);
	}//end testWaitlistedTakesTheNextPosition()

	/**
	 * A registration within the capacity stays confirmed and nothing is written.
	 *
	 * @return void
	 */
	public function testRecountKeepsARegistrationThatFits(): void {
		$saved = ['id' => 'b', 'status' => 'confirmed', 'size' => 1];
		$host = $this->host([['id' => 'a', 'status' => 'confirmed', 'size' => 1], $saved]);

		$result = $host->call('recount', ['id' => 'e1', 'capacity' => 2], $saved);

		$this->assertSame($saved, $result);
		$this->assertSame([], $host->saves);
	}//end testRecountKeepsARegistrationThatFits()

	/**
	 * A registration past the capacity moves to the waiting list and is saved so.
	 *
	 * @return void
	 */
	public function testRecountMovesAnOverflowingRegistrationToTheWaitlist(): void {
		$saved = ['id' => 'b', 'status' => 'confirmed', 'size' => 2];
		$host = $this->host([['id' => 'a', 'status' => 'confirmed', 'size' => 1], $saved]);

		$result = $host->call('recount', ['id' => 'e1', 'capacity' => 2], $saved);

		$this->assertSame('waitlist', $result['status']);
		$this->assertSame(1, $result['waitlistPosition']);
		$this->assertCount(1, $host->saves);
		$this->assertSame('b', $host->saves[0]['id']);
	}//end testRecountMovesAnOverflowingRegistrationToTheWaitlist()

	/**
	 * The first waiting party that fits the free places is confirmed, skipping larger ones.
	 *
	 * @return void
	 */
	public function testPromoteSkipsAPartyThatDoesNotFit(): void {
		$host = $this->host([
			['id' => 'a', 'status' => 'confirmed', 'size' => 1],
			['id' => 'w1', 'status' => 'waitlist', 'size' => 3, 'waitlistPosition' => 1],
			['id' => 'w2', 'status' => 'waitlist', 'size' => 1, 'waitlistPosition' => 2],
		]);

		$moved = $host->call('promote', ['id' => 'e1', 'capacity' => 3]);

		$this->assertSame('w2', $moved['id']);
		$this->assertSame('confirmed', $moved['status']);
		$this->assertArrayNotHasKey('waitlistPosition', $moved);
	}//end testPromoteSkipsAPartyThatDoesNotFit()

	/**
	 * Nobody moves up when no waiting party fits.
	 *
	 * @return void
	 */
	public function testPromoteAnswersNullWhenNobodyFits(): void {
		$host = $this->host([
			['id' => 'a', 'status' => 'confirmed', 'size' => 2],
			['id' => 'w1', 'status' => 'waitlist', 'size' => 2],
		]);

		$this->assertNull($host->call('promote', ['id' => 'e1', 'capacity' => 3]));
		$this->assertSame([], $host->saves);
	}//end testPromoteAnswersNullWhenNobodyFits()

	/**
	 * An event without a capacity has room for every waiting party.
	 *
	 * @return void
	 */
	public function testPromoteWithoutCapacityConfirmsTheFirst(): void {
		$host = $this->host([['id' => 'w1', 'status' => 'waitlist', 'size' => 50]]);

		$moved = $host->call('promote', ['id' => 'e1']);

		$this->assertSame('confirmed', $moved['status']);
	}//end testPromoteWithoutCapacityConfirmsTheFirst()

	/**
	 * Only rows whose position is wrong are written again.
	 *
	 * @return void
	 */
	public function testRenumberWaitlistWritesOnlyChangedPositions(): void {
		$host = $this->host([
			['id' => 'w1', 'status' => 'waitlist', 'waitlistPosition' => 1],
			['id' => 'w2', 'status' => 'waitlist', 'waitlistPosition' => 5],
			['id' => 'w3', 'status' => 'waitlist'],
		]);

		$host->call('renumberWaitlist', 'e1');

		$this->assertCount(2, $host->saves);
		$this->assertSame(2, $host->saves[0]['payload']['waitlistPosition']);
		$this->assertSame(3, $host->saves[1]['payload']['waitlistPosition']);
	}//end testRenumberWaitlistWritesOnlyChangedPositions()

	/**
	 * A full event flips to full, a freed one back to open, an unchanged one is left alone.
	 *
	 * @return void
	 */
	public function testSyncFullFollowsThePlaces(): void {
		$rows = [['id' => 'a', 'status' => 'confirmed', 'size' => 2]];

		$host = $this->host($rows);
		$host->call('syncFull', ['id' => 'e1', 'capacity' => 2, 'signupStatus' => 'open']);
		$this->assertSame('full', $host->saves[0]['payload']['signupStatus']);
		$this->assertSame('event', $host->saves[0]['slug']);

		$host = $this->host($rows);
		$host->call('syncFull', ['id' => 'e1', 'capacity' => 3, 'signupStatus' => 'full']);
		$this->assertSame('open', $host->saves[0]['payload']['signupStatus']);

		$host = $this->host($rows);
		$host->call('syncFull', ['id' => 'e1', 'capacity' => 3, 'signupStatus' => 'open']);
		$this->assertSame([], $host->saves);
	}//end testSyncFullFollowsThePlaces()

	/**
	 * A closed event or one without a capacity keeps its status.
	 *
	 * @return void
	 */
	public function testSyncFullIgnoresClosedAndUnlimitedEvents(): void {
		$host = $this->host([['id' => 'a', 'status' => 'confirmed', 'size' => 9]]);

		$host->call('syncFull', ['id' => 'e1', 'capacity' => 2, 'signupStatus' => 'closed']);
		$host->call('syncFull', ['id' => 'e1', 'capacity' => 0, 'signupStatus' => 'open']);

		$this->assertSame([], $host->saves);
	}//end testSyncFullIgnoresClosedAndUnlimitedEvents()

	/**
	 * The attend touchpoint is written once per registration, and only for a campaign event.
	 *
	 * @return void
	 */
	public function testAttendTouchpointIsAppendedOnce(): void {
		$host = $this->host([], ['campaign' => 'c1']);
		$registration = ['event' => 'e1', 'contact' => 'k1', 'lead' => 'l1', 'checkedInAt' => '2026-12-25T09:00:00+00:00'];

		$host->call('appendAttendTouchpoint', 'r1', $registration);
		$host->call('appendAttendTouchpoint', 'r1', $registration);

		$this->assertCount(1, $host->appended);
		$this->assertSame('attend:r1', $host->appended[0]['nonce']);
		$this->assertSame('c1', $host->appended[0]['campaignId']);
		$this->assertSame('2026-12-25T09:00:00+00:00', $host->appended[0]['occurredAt']);

		$noCampaign = $this->host([], ['campaign' => ' ']);
		$noCampaign->call('appendAttendTouchpoint', 'r2', ['event' => 'e1']);
		$this->assertSame([], $noCampaign->appended);
	}//end testAttendTouchpointIsAppendedOnce()
}//end class
