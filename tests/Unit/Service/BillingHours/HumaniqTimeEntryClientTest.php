<?php

/**
 * Unit tests for HumaniqTimeEntryClient.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BillingHours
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
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BillingHours;

use OCA\Pipelinq\Service\HumaniqTimeEntryClient;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins how pipelinq reads humaniq's answer to a booking.
 */
final class HumaniqTimeEntryClientTest extends TestCase {

	/**
	 * A client whose dispatcher runs the given listener.
	 *
	 * @param callable|null $listener Answers the event; null answers nothing.
	 * @param string        $event    The event class.
	 *
	 * @return HumaniqTimeEntryClient The client.
	 */
	private function client(?callable $listener, string $event = FakeTimeEntryRequestedEvent::class): HumaniqTimeEntryClient {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $e) use ($listener): void {
				if ($listener !== null) {
					$listener($e);
				}
			}
		);

		return new HumaniqTimeEntryClient(dispatcher: $dispatcher, bookEvent: $event);
	}//end client()

	/**
	 * Without humaniq nothing is dispatched and the answer says unavailable.
	 *
	 * @return void
	 */
	public function testWithoutHumaniqNothingIsBooked(): void {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$client = new HumaniqTimeEntryClient(dispatcher: $dispatcher, bookEvent: 'OCA\\Humaniq\\Event\\NoSuchEvent');

		$this->assertFalse(condition: $client->canBook());
		$outcome = $client->book(['user' => 'jan']);
		$this->assertFalse(condition: $outcome['booked']);
		$this->assertSame(expected: 'unavailable', actual: $outcome['code']);
	}//end testWithoutHumaniqNothingIsBooked()

	/**
	 * The request reaches humaniq as sent, from pipelinq, and the entry id comes back.
	 *
	 * @return void
	 */
	public function testABookingAnswersTheEntryId(): void {
		$seen = null;
		$client = $this->client(
			listener: static function (FakeTimeEntryRequestedEvent $e) use (&$seen): void {
				$seen = [$e->sourceApp, $e->request];
				$e->setAnswer(['entry' => ['id' => 'te-1', 'hours' => 4.0], 'created' => true]);
			}
		);

		$outcome = $client->book(['user' => 'jan', 'hours' => 4.0]);

		$this->assertSame(expected: ['pipelinq', ['user' => 'jan', 'hours' => 4.0]], actual: $seen);
		$this->assertSame(expected: ['booked' => true, 'entryId' => 'te-1', 'created' => true, 'code' => '', 'reason' => ''], actual: $outcome);
	}//end testABookingAnswersTheEntryId()

	/**
	 * An object that already had its entry answers created false.
	 *
	 * @return void
	 */
	public function testAnExistingEntryAnswersNotCreated(): void {
		$client = $this->client(listener: static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['entry' => ['id' => 'te-1'], 'created' => false]));

		$outcome = $client->book([]);
		$this->assertTrue(condition: $outcome['booked']);
		$this->assertFalse(condition: $outcome['created']);
	}//end testAnExistingEntryAnswersNotCreated()

	/**
	 * A refusal comes back with humaniq's code and reason.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsCode(): void {
		$client = $this->client(listener: static fn (FakeTimeEntryRequestedEvent $e) => $e->refuse('no-employee', 'Geen medewerker.'));

		$this->assertSame(
			expected: ['booked' => false, 'entryId' => '', 'created' => false, 'code' => 'no-employee', 'reason' => 'Geen medewerker.'],
			actual: $this->client(listener: static fn (FakeTimeEntryRequestedEvent $e) => $e->refuse('no-employee', 'Geen medewerker.'))->book([])
		);
		$this->assertFalse(condition: $client->book([])['booked']);
	}//end testARefusalKeepsItsCode()

	/**
	 * Nobody answering, an answer without an id and a throwing listener are all unavailable.
	 *
	 * @return void
	 */
	public function testNoUsableAnswerIsUnavailable(): void {
		$blankId = static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['entry' => ['id' => ' ']]);
		$noEntry = static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['created' => true]);
		$this->assertSame(expected: 'unavailable', actual: $this->client(listener: null)->book([])['code']);
		$this->assertSame(expected: 'unavailable', actual: $this->client(listener: $blankId)->book([])['code']);
		$this->assertSame(expected: 'unavailable', actual: $this->client(listener: $noEntry)->book([])['code']);

		$thrown = $this->client(
			listener: static function (): void {
				throw new RuntimeException('down');
			}
		)->book([]);
		$this->assertFalse(condition: $thrown['booked']);
		$this->assertSame(expected: 'the booking failed: down', actual: $thrown['reason']);
	}//end testNoUsableAnswerIsUnavailable()

	/**
	 * A class that is no event is never dispatched.
	 *
	 * @return void
	 */
	public function testANonEventClassIsNotDispatched(): void {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$client = new HumaniqTimeEntryClient(dispatcher: $dispatcher, bookEvent: NotAnEvent::class);

		$this->assertSame(expected: 'the time entry event is not an event', actual: $client->book([])['reason']);
	}//end testANonEventClassIsNotDispatched()
}//end class

