<?php

/**
 * Behavioural tests for the EventRegistrationGuards trait.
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

use OCA\Pipelinq\Service\Marketing\EventRegistrationOutcome;
use OCA\Pipelinq\Service\Support\EventRegistrationGuards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The closed and duplicate refusals, the capacity check and the saved outcome.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\EventRegistrationGuards::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\EventRegistrationOutcome::class)]
class EventRegistrationGuardsTest extends TestCase {

	/**
	 * Build a host that gives the trait an in-memory store.
	 *
	 * @param array<int, array<string, mixed>> $rows     The registrations on the event.
	 * @param bool                             $taking   Whether the event takes registrations.
	 * @param bool                             $saveFail Whether the store refuses to save.
	 *
	 * @return object The host.
	 */
	private function host(array $rows = [], bool $taking = true, bool $saveFail = false): object {
		return new class($rows, $taking, $saveFail) {
			use EventRegistrationGuards;

			/** @var array<int, array<string, mixed>> */
			public array $saves = [];

			/** @var array<int, array<string, mixed>> */
			public array $recounts = [];

			public object $store;

			/**
			 * @param array<int, array<string, mixed>> $rows     The registrations.
			 * @param bool                             $taking   Whether the event takes registrations.
			 * @param bool                             $saveFail Whether saving fails.
			 */
			public function __construct(public array $rows, private bool $taking, bool $saveFail) {
				$self = $this;
				$this->store = new class($self, $saveFail) {
					public function __construct(private object $host, private bool $saveFail) {
					}

					public function idOf(array $payload): string {
						return (string)($payload['id'] ?? '');
					}

					public function findAll(string $schemaSlug, array $filters = []): array {
						return $this->host->rows;
					}

					public function save(string $schemaSlug, array $payload): ?array {
						$this->host->saves[] = $payload;
						return ($this->saveFail === true) ? null : $payload;
					}
				};
			}

			/** @return string */
			private function registrationSlug(): string {
				return 'registration';
			}

			/**
			 * @param array<string, mixed> $event The event.
			 * @return bool
			 */
			private function isTaking(array $event): bool {
				return $this->taking;
			}

			/**
			 * @param string $eventId The event id.
			 * @param string $status  The status.
			 * @return array<int, array<string, mixed>>
			 */
			private function registrationsWithStatus(string $eventId, string $status): array {
				return array_values(array_filter($this->rows, fn (array $r): bool => $r['status'] === $status));
			}

			/**
			 * @param array<string, mixed> $registration The registration.
			 * @return int
			 */
			private function sizeOf(array $registration): int {
				return (int)($registration['size'] ?? 1);
			}

			/**
			 * @param array<string, mixed> $event The event.
			 * @param array<string, mixed> $saved The saved registration.
			 * @return array<string, mixed>
			 */
			private function recount(array $event, array $saved): array {
				$this->recounts[] = $saved;
				return $saved + ['recounted' => true];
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
	 * An event without an id is closed.
	 *
	 * @return void
	 */
	public function testAnEventWithoutIdIsClosed(): void {
		$outcome = $this->host()->call('closedOrDuplicate', [], 'a@b.nl');

		$this->assertSame(EventRegistrationOutcome::CLOSED, $outcome->status);
	}//end testAnEventWithoutIdIsClosed()

	/**
	 * An event that no longer takes registrations is closed.
	 *
	 * @return void
	 */
	public function testAnEventThatIsNotTakingIsClosed(): void {
		$outcome = $this->host([], false)->call('closedOrDuplicate', ['id' => 'e1'], 'a@b.nl');

		$this->assertSame(EventRegistrationOutcome::CLOSED, $outcome->status);
	}//end testAnEventThatIsNotTakingIsClosed()

	/**
	 * A person who already holds a place gets the duplicate outcome with that registration.
	 *
	 * @return void
	 */
	public function testAnExistingRegistrationIsADuplicate(): void {
		$row = ['id' => 'r1', 'email' => ' A@B.nl ', 'status' => 'confirmed'];

		$outcome = $this->host([$row])->call('closedOrDuplicate', ['id' => 'e1'], 'a@b.nl');

		$this->assertSame(EventRegistrationOutcome::DUPLICATE, $outcome->status);
		$this->assertSame($row, $outcome->registration);
	}//end testAnExistingRegistrationIsADuplicate()

	/**
	 * A cancelled registration does not count as a duplicate, so a new person passes.
	 *
	 * @return void
	 */
	public function testACancelledRegistrationIsNotADuplicate(): void {
		$rows = [
			['id' => 'r1', 'email' => 'a@b.nl', 'status' => 'cancelled'],
			['id' => 'r2', 'email' => 'other@b.nl', 'status' => 'confirmed'],
		];

		$this->assertNull($this->host($rows)->call('closedOrDuplicate', ['id' => 'e1'], 'a@b.nl'));
	}//end testACancelledRegistrationIsNotADuplicate()

	/**
	 * An empty address never matches an existing registration.
	 *
	 * @return void
	 */
	public function testAnEmptyAddressFindsNoRegistration(): void {
		$rows = [['id' => 'r1', 'email' => '', 'status' => 'confirmed']];

		$this->assertNull($this->host($rows)->call('activeRegistrationFor', 'e1', ''));
	}//end testAnEmptyAddressFindsNoRegistration()

	/**
	 * An event without capacity always has a place.
	 *
	 * @return void
	 */
	public function testNoCapacityAlwaysFits(): void {
		$this->assertTrue($this->host()->call('hasPlaceFor', ['id' => 'e1'], 500));
	}//end testNoCapacityAlwaysFits()

	/**
	 * A party fits up to the capacity and not one place beyond it.
	 *
	 * @return void
	 */
	public function testAPartyFitsUpToTheCapacity(): void {
		$host = $this->host([
			['id' => 'r1', 'status' => 'confirmed', 'size' => 2],
			['id' => 'r2', 'status' => 'waitlist', 'size' => 9],
		]);
		$event = ['id' => 'e1', 'capacity' => 5];

		$this->assertTrue($host->call('hasPlaceFor', $event, 3));
		$this->assertFalse($host->call('hasPlaceFor', $event, 4));
	}//end testAPartyFitsUpToTheCapacity()

	/**
	 * Places taken add up the party sizes of confirmed registrations only.
	 *
	 * @return void
	 */
	public function testPlacesTakenSumsConfirmedSizes(): void {
		$host = $this->host([
			['id' => 'r1', 'status' => 'confirmed', 'size' => 2],
			['id' => 'r2', 'status' => 'confirmed', 'size' => 3],
			['id' => 'r3', 'status' => 'waitlist', 'size' => 4],
		]);

		$this->assertSame(5, $host->call('placesTaken', 'e1'));
	}//end testPlacesTakenSumsConfirmedSizes()

	/**
	 * A failed save returns null and does not recount.
	 *
	 * @return void
	 */
	public function testAFailedSaveReturnsNull(): void {
		$host = $this->host([], true, true);

		$this->assertNull($host->call('saveRegistration', ['id' => 'e1', 'capacity' => 5], ['status' => 'confirmed']));
		$this->assertSame([], $host->recounts);
	}//end testAFailedSaveReturnsNull()

	/**
	 * A confirmed place on a capped event is recounted.
	 *
	 * @return void
	 */
	public function testAConfirmedPlaceOnACappedEventIsRecounted(): void {
		$host = $this->host();

		$saved = $host->call('saveRegistration', ['id' => 'e1', 'capacity' => 5], ['status' => 'confirmed']);

		$this->assertCount(1, $host->recounts);
		$this->assertTrue($saved['recounted']);
	}//end testAConfirmedPlaceOnACappedEventIsRecounted()

	/**
	 * A waitlisted row, or an event without capacity, is saved without a recount.
	 *
	 * @return void
	 */
	public function testNoRecountWithoutAPlaceOrACapacity(): void {
		$host = $this->host();

		$host->call('saveRegistration', ['id' => 'e1', 'capacity' => 5], ['status' => 'waitlist']);
		$host->call('saveRegistration', ['id' => 'e1'], ['status' => 'confirmed']);

		$this->assertCount(2, $host->saves);
		$this->assertSame([], $host->recounts);
	}//end testNoRecountWithoutAPlaceOrACapacity()

	/**
	 * A confirmed registration reads as registered, any other as waitlisted.
	 *
	 * @return void
	 */
	public function testRegisteredOutcomeFollowsTheStatus(): void {
		$host = $this->host();

		$this->assertSame(
			EventRegistrationOutcome::REGISTERED,
			$host->call('registeredOutcome', ['status' => 'confirmed'])->status
		);
		$this->assertSame(
			EventRegistrationOutcome::WAITLISTED,
			$host->call('registeredOutcome', ['status' => 'waitlist'])->status
		);
	}//end testRegisteredOutcomeFollowsTheStatus()
}//end class
