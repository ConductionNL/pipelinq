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
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $e) use ($listener): void {
				if ($listener !== null) {
					$listener($e);
				}
			}
		);

		return new HumaniqTimeEntryClient($dispatcher, $event);
	}//end client()

	/**
	 * Without humaniq nothing is dispatched and the answer says unavailable.
	 *
	 * @return void
	 */
	public function testWithoutHumaniqNothingIsBooked(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$client = new HumaniqTimeEntryClient($dispatcher, 'OCA\\Humaniq\\Event\\NoSuchEvent');

		$this->assertFalse($client->canBook());
		$outcome = $client->book(['user' => 'jan']);
		$this->assertFalse($outcome['booked']);
		$this->assertSame('unavailable', $outcome['code']);
	}//end testWithoutHumaniqNothingIsBooked()

	/**
	 * The request reaches humaniq as sent, from pipelinq, and the entry id comes back.
	 *
	 * @return void
	 */
	public function testABookingAnswersTheEntryId(): void {
		$seen = null;
		$client = $this->client(
			static function (FakeTimeEntryRequestedEvent $e) use (&$seen): void {
				$seen = [$e->sourceApp, $e->request];
				$e->setAnswer(['entry' => ['id' => 'te-1', 'hours' => 4.0], 'created' => true]);
			}
		);

		$outcome = $client->book(['user' => 'jan', 'hours' => 4.0]);

		$this->assertSame(['pipelinq', ['user' => 'jan', 'hours' => 4.0]], $seen);
		$this->assertSame(['booked' => true, 'entryId' => 'te-1', 'created' => true, 'code' => '', 'reason' => ''], $outcome);
	}//end testABookingAnswersTheEntryId()

	/**
	 * An object that already had its entry answers created false.
	 *
	 * @return void
	 */
	public function testAnExistingEntryAnswersNotCreated(): void {
		$client = $this->client(static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['entry' => ['id' => 'te-1'], 'created' => false]));

		$outcome = $client->book([]);
		$this->assertTrue($outcome['booked']);
		$this->assertFalse($outcome['created']);
	}//end testAnExistingEntryAnswersNotCreated()

	/**
	 * A refusal comes back with humaniq's code and reason.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsCode(): void {
		$client = $this->client(static fn (FakeTimeEntryRequestedEvent $e) => $e->refuse('no-employee', 'Geen medewerker.'));

		$this->assertSame(
			['booked' => false, 'entryId' => '', 'created' => false, 'code' => 'no-employee', 'reason' => 'Geen medewerker.'],
			$this->client(static fn (FakeTimeEntryRequestedEvent $e) => $e->refuse('no-employee', 'Geen medewerker.'))->book([])
		);
		$this->assertFalse($client->book([])['booked']);
	}//end testARefusalKeepsItsCode()

	/**
	 * Nobody answering, an answer without an id and a throwing listener are all unavailable.
	 *
	 * @return void
	 */
	public function testNoUsableAnswerIsUnavailable(): void {
		$this->assertSame('unavailable', $this->client(null)->book([])['code']);
		$this->assertSame('unavailable', $this->client(static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['entry' => ['id' => ' ']]))->book([])['code']);
		$this->assertSame('unavailable', $this->client(static fn (FakeTimeEntryRequestedEvent $e) => $e->setAnswer(['created' => true]))->book([])['code']);

		$thrown = $this->client(
			static function (): void {
				throw new RuntimeException('down');
			}
		)->book([]);
		$this->assertFalse($thrown['booked']);
		$this->assertSame('the booking failed: down', $thrown['reason']);
	}//end testNoUsableAnswerIsUnavailable()

	/**
	 * A class that is no event is never dispatched.
	 *
	 * @return void
	 */
	public function testANonEventClassIsNotDispatched(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$client = new HumaniqTimeEntryClient($dispatcher, NotAnEvent::class);

		$this->assertSame('the time entry event is not an event', $client->book([])['reason']);
	}//end testANonEventClassIsNotDispatched()
}//end class

