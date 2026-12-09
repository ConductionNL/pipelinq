<?php

/**
 * Unit tests for BookingLinkLog.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BookingLink
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The list of appointments booked through a user's link.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkLog::class)]
class BookingLinkLogTest extends TestCase {

	/**
	 * The user preferences, uid => stored list.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * The log over an in-memory preference store.
	 *
	 * @return BookingLinkLog The log.
	 */
	private function log(): BookingLinkLog {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = ''): string => ($this->prefs[$uid] ?? $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value): void {
				$this->assertSame(expected: 'pipelinq', actual: $app);
				$this->assertSame(expected: BookingLinkLog::KEY, actual: $key);
				$this->prefs[$uid] = $value;
			}
		);

		return new BookingLinkLog(config: $config);
	}//end log()

	/**
	 * Only the most recent bookings are kept, each owner has their own list, and the latest appointment comes first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheMostRecentBookingsAreKeptPerOwner(): void {
		$log = $this->log();
		for ($day = 1; $day <= (BookingLinkLog::KEEP + 2); $day++) {
			$start = sprintf('2026-12-%02dT10:00:00+01:00', $day);
			$log->record(owner: 'daan', booking: ['start' => $start, 'end' => $start, 'name' => 'Booker ' . $day]);
		}

		$log->record(owner: 'pieter', booking: ['start' => '2026-11-17T10:30:00+01:00', 'end' => '2026-11-17T11:00:00+01:00', 'name' => 'Sanne']);

		$daan = $log->recent(owner: 'daan');
		$this->assertCount(expectedCount: BookingLinkLog::KEEP, haystack: $daan);
		$this->assertSame(expected: 'Booker 22', actual: $daan[0]['name']);
		$this->assertSame(expected: 'Booker 3', actual: end($daan)['name']);
		$this->assertSame(expected: ['Sanne'], actual: array_column($log->recent(owner: 'pieter'), 'name'));
	}//end testTheMostRecentBookingsAreKeptPerOwner()

	/**
	 * Text is trimmed and clipped, an unknown way of meeting is kept as not said, and nothing else is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAnEntryKeepsOnlyWhatTheListShows(): void {
		$log = $this->log();
		$log->record(
			owner: 'daan',
			booking: [
				'start' => '2026-11-24T10:00:00+01:00',
				'end' => '2026-11-24T10:30:00+01:00',
				'name' => '  Anna  ',
				'email' => 'anna@example.org',
				'channel' => 'pigeon',
				'subject' => str_repeat('x', 300),
			]
		);

		$entry = $log->recent(owner: 'daan')[0];
		$this->assertSame(expected: ['start', 'end', 'name', 'channel', 'subject', 'status'], actual: array_keys($entry));
		$this->assertSame(expected: BookingLinkLog::BOOKED, actual: $entry['status']);
		$this->assertSame(expected: 'Anna', actual: $entry['name']);
		$this->assertSame(expected: '', actual: $entry['channel']);
		$this->assertSame(expected: 120, actual: mb_strlen($entry['subject']));
		$this->assertStringNotContainsString(needle: 'anna@example.org', haystack: $this->prefs['daan']);
	}//end testAnEntryKeepsOnlyWhatTheListShows()

	/**
	 * A damaged preference reads as no bookings, a damaged entry is skipped, and nothing is there before the first booking.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testADamagedListReadsAsNothing(): void {
		$this->assertSame(expected: [], actual: $this->log()->recent(owner: 'daan'));

		$this->prefs['daan'] = '{not json';
		$this->assertSame(expected: [], actual: $this->log()->recent(owner: 'daan'));

		$this->prefs['daan'] = (string)json_encode([['start' => 5], 'x', ['start' => '2026-11-24T10:00:00+01:00', 'name' => 'Anna']]);
		$this->assertSame(
			expected: [['start' => '2026-11-24T10:00:00+01:00', 'end' => '', 'name' => 'Anna', 'channel' => '', 'subject' => '', 'status' => 'booked']],
			actual: $this->log()->recent(owner: 'daan')
		);
	}//end testADamagedListReadsAsNothing()

	/**
	 * A booking gets a random reference that finds it again with the event's UID; the list shows neither.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testABookingIsFoundByItsReference(): void {
		$log = $this->log();
		$booking = ['start' => '2026-11-24T10:00:00+01:00', 'end' => '2026-11-24T10:30:00+01:00', 'name' => 'Anna', 'uid' => 'event-1'];
		$first = $log->record(owner: 'daan', booking: $booking);
		$second = $log->record(owner: 'daan', booking: ['name' => 'Bram', 'uid' => 'event-2'] + $booking);

		$this->assertMatchesRegularExpression(pattern: '/^[a-f0-9]{32}$/', string: $first);
		$this->assertNotSame(expected: $first, actual: $second);
		$found = $log->find(owner: 'daan', ref: $first);
		$this->assertSame(expected: ['Anna', 'event-1', 'booked', $first], actual: [$found['name'], $found['uid'], $found['status'], $found['ref']]);
		$this->assertSame(expected: 'Bram', actual: $log->find(owner: 'daan', ref: $second)['name']);

		$this->assertNull(actual: $log->find(owner: 'pieter', ref: $first));
		$this->assertNull(actual: $log->find(owner: 'daan', ref: str_repeat('0', 32)));
		$this->assertNull(actual: $log->find(owner: 'daan', ref: 'not-a-reference'));
		$this->assertNull(actual: $log->find(owner: 'daan', ref: ''));
		$this->assertArrayNotHasKey(key: 'ref', array: $log->recent(owner: 'daan')[0]);
		$this->assertArrayNotHasKey(key: 'uid', array: $log->recent(owner: 'daan')[0]);
	}//end testABookingIsFoundByItsReference()

	/**
	 * A cancelled booking stays listed as cancelled, and cannot be cancelled twice; the others stand.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testACancelledBookingStaysListedAsCancelled(): void {
		$log = $this->log();
		$anna = $log->record(owner: 'daan', booking: ['start' => '2026-11-24T10:00:00+01:00', 'end' => '2026-11-24T10:30:00+01:00', 'name' => 'Anna']);
		$log->record(owner: 'daan', booking: ['start' => '2026-11-25T10:00:00+01:00', 'end' => '2026-11-25T10:30:00+01:00', 'name' => 'Bram']);

		$this->assertTrue(condition: $log->markCancelled(owner: 'daan', ref: $anna));
		$this->assertFalse(condition: $log->markCancelled(owner: 'daan', ref: $anna));
		$this->assertFalse(condition: $log->markCancelled(owner: 'daan', ref: str_repeat('a', 32)));
		$this->assertFalse(condition: $log->markCancelled(owner: 'daan', ref: 'x'));

		$this->assertSame(
			expected: ['Bram' => 'booked', 'Anna' => 'cancelled'],
			actual: array_column($log->recent(owner: 'daan'), 'status', 'name')
		);
		$this->assertSame(expected: BookingLinkLog::CANCELLED, actual: $log->find(owner: 'daan', ref: $anna)['status']);
	}//end testACancelledBookingStaysListedAsCancelled()


	/**
	 * A booking whose start cannot be read sorts after every dated one.
	 *
	 * @return void
	 */
	public function testAnUnreadableStartSortsLast(): void {
		$log = $this->log();
		$log->record(owner: 'daan', booking: ['start' => 'some day', 'end' => '', 'name' => 'Undated']);
		$log->record(owner: 'daan', booking: ['start' => '2026-01-05T10:00:00+01:00', 'end' => '', 'name' => 'Early']);
		$log->record(owner: 'daan', booking: ['start' => '2026-03-05T10:00:00+01:00', 'end' => '', 'name' => 'Late']);

		$this->assertSame(expected: ['Late', 'Early', 'Undated'], actual: array_column($log->recent(owner: 'daan'), 'name'));
	}//end testAnUnreadableStartSortsLast()
}//end class
