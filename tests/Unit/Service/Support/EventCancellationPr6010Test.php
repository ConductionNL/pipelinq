<?php

/**
 * Unit tests for the EventCancellation trait: saving a cancelled registration and refilling the event after it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\EventCancellation;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests for EventCancellation, used through a host class that records what the trait calls.
 *
 * @covers \OCA\Pipelinq\Service\Support\EventCancellation
 */
class EventCancellationPr6010Test extends TestCase {

	/**
	 * A host class that gives the trait its collaborators and records the calls.
	 *
	 * @param array<string, mixed>|null $event    What event() answers.
	 * @param array<string, mixed>|null $promoted What promote() answers.
	 * @param array<string, mixed>|null $saved    What the store answers on save, or null for nothing.
	 *
	 * @return object
	 */
	private function host(?array $event, ?array $promoted, ?array $saved=null): object {
		return new class($event, $promoted, $saved) {
			use EventCancellation;

			/**
			 * The calls the trait made, in order.
			 *
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * The payload the store was asked to save.
			 *
			 * @var array<string, mixed>
			 */
			public array $savedPayload = [];

			/**
			 * The object store stand-in.
			 *
			 * @var object
			 */
			public object $store;

			/**
			 * @param array<string, mixed>|null $event    What event() answers.
			 * @param array<string, mixed>|null $promoted What promote() answers.
			 * @param array<string, mixed>|null $saved    What the store answers on save.
			 */
			public function __construct(
				private ?array $event,
				private ?array $promoted,
				?array $saved,
			) {
				$owner       = $this;
				$this->store = new class($owner, $saved) {
					/**
					 * @param object                    $owner The host.
					 * @param array<string, mixed>|null $saved What save answers.
					 */
					public function __construct(
						private object $owner,
						private ?array $saved,
					) {
					}

					/**
					 * @param string               $schemaSlug The schema.
					 * @param array<string, mixed> $payload    The payload.
					 * @param string               $id         The object id.
					 *
					 * @return array<string, mixed>|null
					 */
					public function save(string $schemaSlug, array $payload, string $id): ?array {
						$this->owner->calls[]       = 'save:'.$schemaSlug.':'.$id;
						$this->owner->savedPayload = $payload;
						return $this->saved;
					}
				};
			}

			/**
			 * @return string
			 */
			private function now(): string {
				return '2026-12-27T10:00:00+00:00';
			}

			/**
			 * @return string
			 */
			private function registrationSlug(): string {
				return 'eventRegistration';
			}

			/**
			 * @param string $eventId The event.
			 *
			 * @return array<string, mixed>|null
			 */
			private function event(string $eventId): ?array {
				$this->calls[] = 'event:'.$eventId;
				return $this->event;
			}

			/**
			 * @param array<string, mixed> $event The event.
			 *
			 * @return array<string, mixed>|null
			 */
			private function promote(array $event): ?array {
				$this->calls[] = 'promote';
				return $this->promoted;
			}

			/**
			 * @param string $eventId The event.
			 *
			 * @return void
			 */
			private function renumberWaitlist(string $eventId): void {
				$this->calls[] = 'renumber:'.$eventId;
			}

			/**
			 * @param array<string, mixed> $event The event.
			 *
			 * @return void
			 */
			private function syncFull(array $event): void {
				$this->calls[] = 'syncFull';
			}
		};
	}//end host()

	/**
	 * Call a private trait method on the host.
	 *
	 * @param object            $host   The host.
	 * @param string            $method The method.
	 * @param array<int, mixed> $args   The arguments.
	 *
	 * @return mixed
	 */
	private function call(object $host, string $method, array $args): mixed {
		return (new ReflectionMethod(objectOrMethod: $host, method: $method))->invokeArgs($host, $args);
	}//end call()

	/**
	 * A cancelled registration is stamped, loses its waitlist position and is saved under its own id.
	 *
	 * @return void
	 */
	public function testACancelledRegistrationIsStampedAndLosesItsWaitlistPosition(): void {
		$host     = $this->host(event: null, promoted: null, saved: ['id' => 'r-1', 'status' => 'cancelled', 'stored' => true]);
		$original = ['id' => 'r-1', 'status' => 'waitlisted', 'waitlistPosition' => 3, 'name' => 'Sam'];

		$result = $this->call(host: $host, method: 'saveCancelled', args: [$original, 'r-1']);

		$this->assertSame(expected: ['id' => 'r-1', 'status' => 'cancelled', 'stored' => true], actual: $result, message: 'the stored answer wins');
		$this->assertSame(expected: ['save:eventRegistration:r-1'], actual: $host->calls);
		$this->assertSame(
			expected: ['id' => 'r-1', 'status' => 'cancelled', 'name' => 'Sam', 'cancelledAt' => '2026-12-27T10:00:00+00:00'],
			actual: $host->savedPayload,
			message: 'status and time set, waitlist position gone, the rest kept'
		);
	}//end testACancelledRegistrationIsStampedAndLosesItsWaitlistPosition()

	/**
	 * When the store answers nothing, the cancelled registration itself is returned.
	 *
	 * @return void
	 */
	public function testTheCancelledRegistrationIsReturnedWhenTheStoreAnswersNothing(): void {
		$host = $this->host(event: null, promoted: null, saved: null);

		$result = $this->call(host: $host, method: 'saveCancelled', args: [['id' => 'r-2', 'status' => 'confirmed'], 'r-2']);

		$this->assertSame(expected: 'cancelled', actual: $result['status']);
		$this->assertSame(expected: '2026-12-27T10:00:00+00:00', actual: $result['cancelledAt']);
	}//end testTheCancelledRegistrationIsReturnedWhenTheStoreAnswersNothing()

	/**
	 * A confirmed seat that frees up promotes the first waitlisted registration, then renumbers and syncs.
	 *
	 * @return void
	 */
	public function testAFreedConfirmedSeatPromotesTheWaitlistThenRenumbersAndSyncs(): void {
		$host = $this->host(event: ['id' => 'e-1'], promoted: ['id' => 'r-9', 'status' => 'confirmed']);

		$result = $this->call(host: $host, method: 'refillEvent', args: ['e-1', 'confirmed']);

		$this->assertSame(expected: ['id' => 'r-9', 'status' => 'confirmed'], actual: $result);
		$this->assertSame(expected: ['event:e-1', 'promote', 'renumber:e-1', 'syncFull'], actual: $host->calls);
	}//end testAFreedConfirmedSeatPromotesTheWaitlistThenRenumbersAndSyncs()

	/**
	 * Cancelling a waitlisted registration frees no seat: nobody is promoted, the list is renumbered.
	 *
	 * @return void
	 */
	public function testCancellingAWaitlistedRegistrationPromotesNobody(): void {
		$host = $this->host(event: ['id' => 'e-1'], promoted: ['id' => 'r-9']);

		$result = $this->call(host: $host, method: 'refillEvent', args: ['e-1', 'waitlisted']);

		$this->assertNull(actual: $result);
		$this->assertSame(expected: ['event:e-1', 'renumber:e-1', 'syncFull'], actual: $host->calls);
	}//end testCancellingAWaitlistedRegistrationPromotesNobody()

	/**
	 * An event that no longer exists is left alone: nothing is promoted, renumbered or synced.
	 *
	 * @return void
	 */
	public function testAMissingEventIsLeftAlone(): void {
		$host = $this->host(event: null, promoted: ['id' => 'r-9']);

		$result = $this->call(host: $host, method: 'refillEvent', args: ['gone', 'confirmed']);

		$this->assertNull(actual: $result);
		$this->assertSame(expected: ['event:gone'], actual: $host->calls);
	}//end testAMissingEventIsLeftAlone()
}//end class
