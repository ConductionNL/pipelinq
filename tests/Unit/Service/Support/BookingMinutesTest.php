<?php

/**
 * Unit tests for the BookingMinutes trait: bookable minutes, minutes within a window and the booked share.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Arithmetic helper of the booking figures, the figures' own spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\Support\BookingMinutes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The minute arithmetic behind a resource's utilisation.
 */
class BookingMinutesTest extends TestCase {

	/**
	 * A host of the trait with the constants and the moment reader the trait expects.
	 *
	 * @return object The host, exposing the trait's methods publicly.
	 */
	private function host(): object {
		return new class () {
			use BookingMinutes;

			private const NOT_TAKING_PLACE = ['cancelled-by-customer', 'cancelled-by-business', 'rescheduled'];

			private const WEEK_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

			private function moment(mixed $value): ?DateTimeImmutable {
				if (is_string($value) === false || $value === '') {
					return null;
				}

				return new DateTimeImmutable($value, new DateTimeZone('UTC'));
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}

			public static function shareOf(int $booked, int $bookable): ?int {
				return self::share($booked, $bookable);
			}
		};
	}

	/**
	 * Working hours of a week: Monday 09:00-17:00 (480) and Tuesday 09:00-12:00 plus 13:00-17:00 (420).
	 *
	 * @return array<string, mixed> The resource.
	 */
	private function resource(): array {
		return ['workingHours' => [
			['day' => 'Monday', 'openTime' => '09:00', 'closeTime' => '17:00'],
			['day' => 'tuesday', 'openTime' => '09:00', 'closeTime' => '12:00'],
			['day' => 'tuesday', 'openTime' => '13:00', 'closeTime' => '17:00'],
			['day' => 'wednesday', 'openTime' => '17:00', 'closeTime' => '09:00'],
		]];
	}

	/**
	 * A week adds the open minutes of every day, a closing time before the opening time counts nothing.
	 *
	 * @return void
	 */
	public function testBookableMinutesSumTheWeek(): void {
		$week = new DateTimeImmutable('2026-12-21');

		$this->assertSame(900, $this->host()->call('bookableMinutes', $this->resource(), $week));
	}

	/**
	 * A vacation day takes its minutes out, an open-ended vacation covers its start day only.
	 *
	 * @return void
	 */
	public function testVacationRemovesTheDay(): void {
		$week = new DateTimeImmutable('2026-12-21');
		$resource = $this->resource() + ['vacations' => [['startDate' => '2026-12-21T00:00:00Z']]];

		$this->assertSame(420, $this->host()->call('bookableMinutes', $resource, $week));

		$resource = $this->resource() + ['vacations' => [['startDate' => '2026-12-21', 'endDate' => '2026-12-22']]];
		$this->assertSame(0, $this->host()->call('bookableMinutes', $resource, $week));
	}

	/**
	 * No resource or no working hours means no bookable minutes.
	 *
	 * @return void
	 */
	public function testNoResourceOrHoursIsZero(): void {
		$week = new DateTimeImmutable('2026-12-21');

		$this->assertSame(0, $this->host()->call('bookableMinutes', null, $week));
		$this->assertSame(0, $this->host()->call('bookableMinutes', ['workingHours' => 'x'], $week));
	}

	/**
	 * Clock times read as minutes, anything that is no clock reads as null.
	 *
	 * @return array<string, array{0: string, 1: int|null}>
	 */
	public static function clocks(): array {
		return [
			'morning' => ['09:30', 570],
			'single digit hour' => ['9:05', 545],
			'midnight end' => ['24:00', 1440],
			'past midnight is capped' => ['24:30', 1440],
			'hour too high' => ['25:00', null],
			'minute too high' => ['10:60', null],
			'not a clock' => ['noon', null],
			'empty' => ['', null],
		];
	}

	/**
	 * A clock time becomes minutes since midnight.
	 *
	 * @param string   $time     The clock time.
	 * @param int|null $expected The minutes.
	 *
	 * @return void
	 */
	#[DataProvider('clocks')]
	public function testMinutesOfClock(string $time, ?int $expected): void {
		$this->assertSame($expected, $this->host()->call('minutesOfClock', $time));
	}

	/**
	 * An assignment counts only the minutes inside the window.
	 *
	 * @return void
	 */
	public function testMinutesWithinCutsTheAssignmentToTheWindow(): void {
		$window = [new DateTimeImmutable('2026-12-21 09:00', new DateTimeZone('UTC')), new DateTimeImmutable('2026-12-21 12:00', new DateTimeZone('UTC'))];
		$host = $this->host();

		$this->assertSame(180, $host->call('minutesWithin', ['startAt' => '2026-12-21 08:00', 'endAt' => '2026-12-21 13:00'], $window));
		$this->assertSame(60, $host->call('minutesWithin', ['startAt' => '2026-12-21 11:00', 'endAt' => '2026-12-21 14:00'], $window));
		$this->assertSame(0, $host->call('minutesWithin', ['startAt' => '2026-12-21 12:00', 'endAt' => '2026-12-21 14:00'], $window));
		$this->assertSame(0, $host->call('minutesWithin', ['startAt' => '', 'endAt' => '2026-12-21 14:00'], $window));
	}

	/**
	 * Only the assignments of the named resource are returned.
	 *
	 * @return void
	 */
	public function testAssignmentsOfOneResource(): void {
		$booking = ['resourceAssignments' => [
			['resourceId' => 'r1', 'n' => 1],
			['resourceId' => 'r2', 'n' => 2],
			'junk',
			['resourceId' => 'r1', 'n' => 3],
		]];
		$host = $this->host();

		$this->assertSame([['resourceId' => 'r1', 'n' => 1], ['resourceId' => 'r1', 'n' => 3]], $host->call('assignmentsOf', $booking, 'r1'));
		$this->assertSame([], $host->call('assignmentsOf', ['resourceAssignments' => 'x'], 'r1'));
	}

	/**
	 * A cancelled or rescheduled booking does not take place, any other does.
	 *
	 * @return void
	 */
	public function testTakesPlace(): void {
		$host = $this->host();

		$this->assertFalse($host->call('takesPlace', ['status' => 'cancelled-by-customer']));
		$this->assertFalse($host->call('takesPlace', ['status' => 'rescheduled']));
		$this->assertTrue($host->call('takesPlace', ['status' => 'confirmed']));
		$this->assertTrue($host->call('takesPlace', []));
	}

	/**
	 * The share is a rounded percentage, and null without bookable minutes.
	 *
	 * @return void
	 */
	public function testShare(): void {
		$host = $this->host();

		$this->assertSame(50, $host::shareOf(450, 900));
		$this->assertSame(33, $host::shareOf(1, 3));
		$this->assertSame(120, $host::shareOf(12, 10));
		$this->assertNull($host::shareOf(5, 0));
	}
}//end class
