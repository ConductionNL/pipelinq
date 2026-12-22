<?php

/**
 * Unit tests for BookingLinkService and OwnCalendar.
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

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCA\Pipelinq\Service\BookingLink\BookingLinkConfirmation;
use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCA\Pipelinq\Service\BookingLink\BookingLinkOwner;
use OCA\Pipelinq\Service\BookingLink\BookingLinkService;
use OCA\Pipelinq\Service\BookingLink\BookingLinkTokens;
use OCA\Pipelinq\Service\BookingLink\OwnCalendar;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarEventBuilder;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * A calendar that takes events and says whether it is shared and writable.
 */
interface BookableTestCalendar extends ICreateFromString, ICalendarIsShared, ICalendarIsWritable {
}//end interface

/**
 * The free slots behind a booking link, and a booking landing in the owner's calendar.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkService::class)]
#[CoversClass(OwnCalendar::class)]
#[CoversClass(BookingLinkTokens::class)]
#[CoversClass(BookingLinkOwner::class)]
#[CoversClass(BookingLinkChoices::class)]
#[CoversClass(BookingLinkLog::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkText::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkBooking::class)]
class BookingLinkServiceTest extends TestCase {

	/**
	 * Daan's link.
	 *
	 * @var string
	 */
	private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz012345';

	/**
	 * Daan's zone.
	 *
	 * @var string
	 */
	private const ZONE = 'Europe/Amsterdam';

	/**
	 * Events in Daan's calendars, per calendar uri.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $events = [];

	/**
	 * The calendars the last search was limited to.
	 *
	 * @var array<int, string>
	 */
	private array $searched = [];

	/**
	 * What the event builder was given, and where it wrote.
	 *
	 * @var array<string, mixed>
	 */
	private array $built = [];

	/**
	 * Daan's calendars: uri => [shared, writable].
	 *
	 * @var array<string, array{0: bool, 1: bool}>
	 */
	private array $calendars = ['personal' => [false, true], 'team' => [true, true]];

	/**
	 * The current time: Monday 23 November 2026, 08:00 in Amsterdam.
	 *
	 * @var string
	 */
	private string $now = '2026-11-23T08:00:00+01:00';

	/**
	 * The confirmations mailed: per booking the owner, the booking and the invitation.
	 *
	 * @var array<int, array{owner: string, booking: array<string, mixed>, ics: string}>
	 */
	private array $confirmed = [];

	/**
	 * Daan's booking link choices: preference key => value.
	 *
	 * @var array<string, string>
	 */
	private array $choices = [];

	/**
	 * A local moment as a calendar search returns it.
	 *
	 * @param string $local `Y-m-d H:i` in Daan's zone.
	 *
	 * @return array<int, array<int, mixed>> The property value.
	 */
	private static function at(string $local): array {
		return [[new DateTimeImmutable($local, new DateTimeZone(self::ZONE)), []]];
	}//end at()

	/**
	 * The service over Daan's link and calendars.
	 *
	 * @return BookingLinkService The service.
	 */
	private function service(): BookingLinkService {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = ''): string => match ($app . '/' . $key) {
				'core/timezone' => self::ZONE,
				'pipelinq/' . BookingLinkTokens::KEY => self::TOKEN,
				default => ($this->choices[$key] ?? $default),
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value): void {
				$this->choices[$key] = $value;
			}
		);
		$config->method('getUsersForUserValue')->willReturnCallback(
			static fn (string $app, string $key, string $value): array => array_values(array_filter(['daan'], static fn (): bool => $value === self::TOKEN))
		);

		$daan = $this->createMock(originalClassName: IUser::class);
		$daan->method('getUID')->willReturn('daan');
		$daan->method('isEnabled')->willReturn(true);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnMap([['daan', $daan]]);
		$users->method('getDisplayName')->willReturnMap([['daan', 'Daan Verbeek']]);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => (new DateTimeImmutable($this->now))->getTimestamp());

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('getUserLanguage')->willReturn('nl');
		$factory->method('get')->willReturn($l10n);

		return new BookingLinkService(
			tokens: new BookingLinkTokens(config: $config, random: $this->createMock(originalClassName: ISecureRandom::class), users: $users),
			calendar: new OwnCalendar(calendars: $this->manager(), log: new BookingLinkLog(config: $config), confirmation: $this->confirmation()),
			time: $time,
			owners: new BookingLinkOwner(config: $config, users: $users, l10n: $factory, choices: new BookingLinkChoices(config: $config))
		);
	}//end service()

	/**
	 * A calendar manager over Daan's calendars and events.
	 *
	 * @return IManager The manager.
	 */
	private function manager(): IManager {
		$manager = $this->createMock(originalClassName: IManager::class);
		$manager->method('getCalendarsForPrincipal')->willReturnCallback(
			function (string $principal): array {
				$this->assertSame(expected: 'principals/users/daan', actual: $principal);
				$list = [];
				foreach ($this->calendars as $uri => [$shared, $writable]) {
					$calendar = $this->createMock(originalClassName: BookableTestCalendar::class);
					$calendar->method('getUri')->willReturn($uri);
					$calendar->method('isShared')->willReturn($shared);
					$calendar->method('isWritable')->willReturn($writable);
					$calendar->method('isDeleted')->willReturn(false);
					$list[] = $calendar;
				}

				return $list;
			}
		);
		$manager->method('newQuery')->willReturnCallback(
			function (): ICalendarQuery {
				$this->searched = [];
				$query = $this->createMock(originalClassName: ICalendarQuery::class);
				$query->method('addSearchCalendar')->willReturnCallback(
					function (string $uri): void {
						$this->searched[] = $uri;
					}
				);
				return $query;
			}
		);
		$manager->method('searchForPrincipal')->willReturnCallback(
			function (): array {
				$results = [];
				foreach ($this->searched as $uri) {
					foreach (($this->events[$uri] ?? []) as $event) {
						$results[] = ['calendar-uri' => $uri, 'objects' => [$event]];
					}
				}

				return $results;
			}
		);
		$manager->method('createEventBuilder')->willReturnCallback(fn (): ICalendarEventBuilder => $this->builder());

		return $manager;
	}//end manager()

	/**
	 * A confirmation that records what it would mail.
	 *
	 * @return BookingLinkConfirmation The confirmation.
	 */
	private function confirmation(): BookingLinkConfirmation {
		$confirmation = $this->createMock(originalClassName: BookingLinkConfirmation::class);
		$confirmation->method('confirm')->willReturnCallback(
			function (string $owner, array $booking, string $ics): void {
				$this->confirmed[] = ['owner' => $owner, 'booking' => $booking, 'ics' => $ics];
			}
		);
		return $confirmation;
	}//end confirmation()

	/**
	 * An event builder that records what it is given.
	 *
	 * @return ICalendarEventBuilder The builder.
	 */
	private function builder(): ICalendarEventBuilder {
		$builder = $this->createMock(originalClassName: ICalendarEventBuilder::class);
		$record = function (string $field) use ($builder): \Closure {
			return function (mixed $value) use ($field, $builder): ICalendarEventBuilder {
				$this->built[$field] = $value;
				return $builder;
			};
		};
		$builder->method('setStartDate')->willReturnCallback($record('start'));
		$builder->method('setEndDate')->willReturnCallback($record('end'));
		$builder->method('setSummary')->willReturnCallback($record('summary'));
		$builder->method('setDescription')->willReturnCallback($record('description'));
		$builder->method('toIcs')->willReturnCallback(fn (): string => 'BEGIN:VCALENDAR ' . ($this->built['summary'] ?? '') . ' END:VCALENDAR');
		$builder->method('createInCalendar')->willReturnCallback(
			function (ICreateFromString $calendar): string {
				$this->built['calendar'] = $calendar->getUri();
				return 'booked.ics';
			}
		);

		return $builder;
	}//end builder()

	/**
	 * Anna books a start through a link.
	 *
	 * @param BookingLinkService $service The service.
	 * @param string             $start   The start she sends.
	 * @param string             $name    The name she gives.
	 * @param string             $token   The link she holds.
	 *
	 * @return string The outcome.
	 */
	private static function anna(BookingLinkService $service, string $start, string $name = 'Anna', string $token = self::TOKEN): string {
		return $service->book(token: $token, start: $start, booker: ['name' => $name, 'email' => 'anna@example.org']);
	}//end anna()

	/**
	 * The local start times of the slots of a day.
	 *
	 * @param array<int, array{start: string, end: string}>|null $slots The slots.
	 *
	 * @return array<int, string> `H:i` per slot.
	 */
	private static function starts(?array $slots): array {
		return array_map(
			static fn (array $slot): string => (new DateTimeImmutable($slot['start']))->setTimezone(new DateTimeZone(self::ZONE))->format('H:i'),
			($slots ?? [])
		);
	}//end starts()

	/**
	 * The board's scenario: a meeting on Tuesday at 11:00 is not offered, and 10:00 books into the calendar.
	 *
	 * @return void
	 */
	public function testABusyHourIsNotOfferedAndABookingLandsInTheCalendar(): void {
		$this->events['personal'] = [
			['DTSTART' => self::at(local: '2026-11-24 11:00'), 'DTEND' => self::at(local: '2026-11-24 12:00'), 'SUMMARY' => [['Steering group', []]]],
		];
		$service = $this->service();

		$starts = self::starts(slots: $service->slots(token: self::TOKEN, date: '2026-11-24'));

		$this->assertSame(expected: ['personal'], actual: $this->searched);
		$this->assertCount(expectedCount: 14, haystack: $starts);
		$this->assertSame(expected: '09:00', actual: $starts[0]);
		$this->assertSame(expected: '16:30', actual: $starts[13]);
		$this->assertNotContains(needle: '11:00', haystack: $starts);
		$this->assertNotContains(needle: '11:30', haystack: $starts);
		$this->assertContains(needle: '10:00', haystack: $starts);

		$anna = ['name' => ' Anna de Boer ', 'email' => 'anna@example.org'];
		$outcome = $service->book(token: self::TOKEN, start: '2026-11-24T10:00:00+01:00', booker: $anna);

		$this->assertSame(expected: BookingLinkService::BOOKED, actual: $outcome);
		$this->assertSame(expected: 'personal', actual: $this->built['calendar']);
		$this->assertSame(expected: 'Meeting with Anna de Boer', actual: $this->built['summary']);
		$this->assertStringContainsString(needle: 'anna@example.org', haystack: $this->built['description']);
		$this->assertInstanceOf(expected: DateTimeInterface::class, actual: $this->built['start']);
		$startUtc = (new DateTimeImmutable('@' . $this->built['start']->getTimestamp()))->format(DATE_ATOM);
		$this->assertSame(expected: '2026-11-24T09:00:00+00:00', actual: $startUtc);
		$this->assertSame(expected: 1800, actual: $this->built['end']->getTimestamp() - $this->built['start']->getTimestamp());
	}//end testABusyHourIsNotOfferedAndABookingLandsInTheCalendar()

	/**
	 * Nextcloud's calendar search gives a property allowed once as one
	 * [value, parameters] pair, not a list of pairs; such an event blocks its
	 * hour too (it used to fail the slots page with a 500).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
	 */
	public function testAnEventInNextcloudsSearchShapeBlocksItsHour(): void {
		$zone = new DateTimeZone(self::ZONE);
		$this->events['personal'] = [[
			'DTSTART' => [new DateTimeImmutable('2026-11-24 11:00', $zone), []],
			'DTEND'   => [new DateTimeImmutable('2026-11-24 12:00', $zone), []],
			'SUMMARY' => [['Overleg team', []]],
		], [
			'DTSTART' => [new DateTimeImmutable('2026-11-24 14:00', $zone), []],
			'DTEND'   => [new DateTimeImmutable('2026-11-24 15:00', $zone), []],
			'STATUS'  => ['CANCELLED', []],
		]];

		$starts = self::starts(slots: $this->service()->slots(token: self::TOKEN, date: '2026-11-24'));

		$this->assertNotContains(needle: '11:00', haystack: $starts);
		$this->assertNotContains(needle: '11:30', haystack: $starts);
		$this->assertContains(needle: '10:00', haystack: $starts);
		$this->assertContains(needle: '14:00', haystack: $starts);
	}//end testAnEventInNextcloudsSearchShapeBlocksItsHour()

	/**
	 * A busy hour cannot be booked, even when the booker sends it.
	 *
	 * @return void
	 */
	public function testABusySlotIsRefused(): void {
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-24 11:00'), 'DTEND' => self::at(local: '2026-11-24 12:00')]];

		$anna = ['name' => 'Anna', 'email' => 'anna@example.org'];
		$outcome = $this->service()->book(token: self::TOKEN, start: '2026-11-24T11:00:00+01:00', booker: $anna);

		$this->assertSame(expected: BookingLinkService::NOT_FREE, actual: $outcome);
		$this->assertArrayNotHasKey(key: 'calendar', array: $this->built);
	}//end testABusySlotIsRefused()

	/**
	 * A start between two slots, or outside the working day, is not a free slot.
	 *
	 * @return void
	 */
	public function testAStartOffTheSlotGridIsRefused(): void {
		$service = $this->service();

		$this->assertSame(expected: BookingLinkService::NOT_FREE, actual: self::anna(service: $service, start: '2026-11-24T10:10:00+01:00'));
		$this->assertSame(expected: BookingLinkService::NOT_FREE, actual: self::anna(service: $service, start: '2026-11-24T18:00:00+01:00'));
	}//end testAStartOffTheSlotGridIsRefused()

	/**
	 * Events in a shared calendar, events marked free and cancelled events do not block a slot.
	 *
	 * @return void
	 */
	public function testOnlyBusyEventsOfOwnCalendarsBlock(): void {
		$this->events['team'] = [['DTSTART' => self::at(local: '2026-11-24 09:00'), 'DTEND' => self::at(local: '2026-11-24 10:00')]];
		$this->events['personal'] = [
			['DTSTART' => self::at(local: '2026-11-24 13:00'), 'DTEND' => self::at(local: '2026-11-24 14:00'), 'TRANSP' => [['TRANSPARENT', []]]],
			['DTSTART' => self::at(local: '2026-11-24 14:00'), 'DTEND' => self::at(local: '2026-11-24 15:00'), 'STATUS' => [['CANCELLED', []]]],
			['DTSTART' => self::at(local: '2026-11-24 15:00')],
		];

		$starts = self::starts(slots: $this->service()->slots(token: self::TOKEN, date: '2026-11-24'));

		$this->assertContains(needle: '09:00', haystack: $starts);
		$this->assertContains(needle: '13:00', haystack: $starts);
		$this->assertContains(needle: '14:00', haystack: $starts);
		$this->assertNotContains(needle: '15:00', haystack: $starts);
		$this->assertCount(expectedCount: 15, haystack: $starts);
	}//end testOnlyBusyEventsOfOwnCalendarsBlock()

	/**
	 * Today offers only the slots still to come.
	 *
	 * @return void
	 */
	public function testTodayOffersOnlyLaterSlots(): void {
		$this->now = '2026-11-23T12:10:00+01:00';

		$starts = self::starts(slots: $this->service()->slots(token: self::TOKEN, date: '2026-11-23'));

		$this->assertSame(expected: '12:30', actual: $starts[0]);
		$this->assertCount(expectedCount: 9, haystack: $starts);
	}//end testTodayOffersOnlyLaterSlots()

	/**
	 * A weekend day, a past day, a day beyond the horizon and a malformed date have no slots.
	 *
	 * @return void
	 */
	public function testDaysThatCannotBeBookedHaveNoSlots(): void {
		$service = $this->service();

		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2026-11-28'));
		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2026-11-20'));
		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2027-03-01'));
		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2026-11-31'));
		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: 'tomorrow'));
		$this->assertNotSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2027-01-22'));
	}//end testDaysThatCannotBeBookedHaveNoSlots()

	/**
	 * A link nobody holds lists nothing and books nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownLinkIsRefused(): void {
		$service = $this->service();
		$other = str_repeat('q', 32);

		$this->assertNull(actual: $service->slots(token: $other, date: '2026-11-24'));
		$outcome = self::anna(service: $service, start: '2026-11-24T10:00:00+01:00', token: $other);
		$this->assertSame(expected: BookingLinkService::UNKNOWN_LINK, actual: $outcome);
		$this->assertArrayNotHasKey(key: 'calendar', array: $this->built);
	}//end testAnUnknownLinkIsRefused()

	/**
	 * A booking without a name, with a wrong address or without a moment is refused.
	 *
	 * @return void
	 */
	public function testAnIncompleteBookingIsRefused(): void {
		$service = $this->service();
		$start = '2026-11-24T10:00:00+01:00';

		$this->assertSame(expected: BookingLinkService::INVALID, actual: self::anna(service: $service, start: $start, name: '  '));
		$this->assertSame(expected: BookingLinkService::INVALID, actual: self::anna(service: $service, start: $start, name: str_repeat('a', 121)));
		$wrongAddress = $service->book(token: self::TOKEN, start: $start, booker: ['name' => 'Anna', 'email' => 'not an address']);
		$this->assertSame(expected: BookingLinkService::INVALID, actual: $wrongAddress);
		$this->assertSame(expected: BookingLinkService::INVALID, actual: self::anna(service: $service, start: 'Tuesday'));
		$this->assertArrayNotHasKey(key: 'calendar', array: $this->built);
	}//end testAnIncompleteBookingIsRefused()

	/**
	 * Without an own writable calendar nothing is written.
	 *
	 * @return void
	 */
	public function testNoWritableCalendarWritesNothing(): void {
		$this->calendars = ['personal' => [false, false], 'team' => [true, true]];

		$anna = ['name' => 'Anna', 'email' => 'anna@example.org'];
		$outcome = $this->service()->book(token: self::TOKEN, start: '2026-11-24T10:00:00+01:00', booker: $anna);

		$this->assertSame(expected: BookingLinkService::NO_CALENDAR, actual: $outcome);
		$this->assertArrayNotHasKey(key: 'calendar', array: $this->built);
	}//end testNoWritableCalendarWritesNothing()

	/**
	 * A user with only shared calendars is free all day, and is not searched at all.
	 *
	 * @return void
	 */
	public function testOnlySharedCalendarsMeanNoSearch(): void {
		$this->calendars = ['team' => [true, true]];
		$this->events['team'] = [['DTSTART' => self::at(local: '2026-11-24 09:00'), 'DTEND' => self::at(local: '2026-11-24 17:00')]];

		$this->assertCount(expectedCount: 16, haystack: $this->service()->slots(token: self::TOKEN, date: '2026-11-24'));
		$this->assertSame(expected: [], actual: $this->searched);
	}//end testOnlySharedCalendarsMeanNoSearch()

	/**
	 * The recipient's page reads a working week: Monday to Friday with each day's free slots, the owner's name and zone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAWeekListsTheFreeSlotsOfEachWorkingDay(): void {
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-25 09:00'), 'DTEND' => self::at(local: '2026-11-25 17:00')]];

		$week = $this->service()->week(token: self::TOKEN, date: '2026-11-26');

		$this->assertSame(expected: 'Daan Verbeek', actual: $week['owner']);
		$this->assertSame(expected: self::ZONE, actual: $week['zone']);
		$this->assertSame(expected: 30, actual: $week['slotMinutes']);
		$this->assertSame(expected: '2026-11-23', actual: $week['monday']);
		$this->assertNull(actual: $week['previous']);
		$this->assertSame(expected: '2026-11-30', actual: $week['next']);
		$this->assertSame(expected: ['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'], actual: array_column($week['days'], 'date'));
		$this->assertCount(expectedCount: 16, haystack: $week['days'][1]['slots']);
		$this->assertSame(expected: [], actual: $week['days'][2]['slots']);
	}//end testAWeekListsTheFreeSlotsOfEachWorkingDay()

	/**
	 * A week before this one reads as this week, one past the horizon as the last bookable week, a malformed day as this week.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAWeekStaysWithinWhatCanBeBooked(): void {
		$service = $this->service();

		$this->assertSame(expected: '2026-11-23', actual: $service->week(token: self::TOKEN, date: '2026-11-02')['monday']);
		$this->assertSame(expected: '2026-11-23', actual: $service->week(token: self::TOKEN, date: 'soon')['monday']);
		$this->assertSame(expected: '2026-11-23', actual: $service->week(token: self::TOKEN, date: '')['monday']);
		$last = $service->week(token: self::TOKEN, date: '2027-06-01');
		$this->assertSame(expected: '2027-01-18', actual: $last['monday']);
		$this->assertNull(actual: $last['next']);
		$this->assertSame(expected: '2027-01-11', actual: $last['previous']);
		$this->assertNull(actual: $service->week(token: str_repeat('q', 32), date: ''));
	}//end testAWeekStaysWithinWhatCanBeBooked()

	/**
	 * A start is offered only while it is a free slot.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testOfferedNamesOnlyAFreeSlot(): void {
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-24 11:00'), 'DTEND' => self::at(local: '2026-11-24 12:00')]];
		$service = $this->service();

		$this->assertSame(
			expected: ['start' => '2026-11-24T10:00:00+01:00', 'end' => '2026-11-24T10:30:00+01:00'],
			actual: $service->offered(token: self::TOKEN, start: '2026-11-24T09:00:00+00:00')
		);
		$this->assertNull(actual: $service->offered(token: self::TOKEN, start: '2026-11-24T11:00:00+01:00'));
		$this->assertNull(actual: $service->offered(token: self::TOKEN, start: 'Tuesday'));
		$this->assertNull(actual: $service->offered(token: str_repeat('q', 32), start: '2026-11-24T10:00:00+01:00'));
	}//end testOfferedNamesOnlyAFreeSlot()

	/**
	 * What the booker says the meeting is about, and how, lands in the event's description.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheSubjectAndHowLandInTheDescription(): void {
		$service = $this->service();

		$sanne = ['name' => 'Sanne Visser', 'email' => 'sanne@example.org', 'subject' => ' Quote Kerkstraat 12 ', 'channel' => 'video'];
		$outcome = $service->book(token: self::TOKEN, start: '2026-11-24T10:00:00+01:00', booker: $sanne);

		$this->assertSame(expected: BookingLinkService::BOOKED, actual: $outcome);
		$this->assertSame(
			expected: "Booked through your booking link by Sanne Visser (sanne@example.org).\nAbout: Quote Kerkstraat 12\nHow: video call",
			actual: $this->built['description']
		);

		$jan = ['name' => 'Jan', 'email' => 'jan@example.org'];
		$service->book(token: self::TOKEN, start: '2026-11-24T10:30:00+01:00', booker: $jan + ['channel' => 'phone']);
		$this->assertSame(expected: "Booked through your booking link by Jan (jan@example.org).\nHow: phone call", actual: $this->built['description']);

		$service->book(token: self::TOKEN, start: '2026-11-24T13:00:00+01:00', booker: $jan + ['channel' => 'pigeon']);
		$this->assertSame(expected: 'Booked through your booking link by Jan (jan@example.org).', actual: $this->built['description']);
	}//end testTheSubjectAndHowLandInTheDescription()

	/**
	 * Hour-long appointments in the window without Friday (board PqBookingLink): 9:00 to 16:00, Monday to Thursday.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheOwnersDurationAndWindowShapeTheSlots(): void {
		$this->choices = ['booking_link_duration' => '60', 'booking_link_window' => 'mornings-to-four-no-friday'];
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-24 11:30'), 'DTEND' => self::at(local: '2026-11-24 12:00')]];
		$service = $this->service();

		$tuesday = self::starts(slots: $service->slots(token: self::TOKEN, date: '2026-11-24'));
		$this->assertSame(expected: ['09:00', '10:00', '12:00', '13:00', '14:00', '15:00'], actual: $tuesday);
		$this->assertSame(expected: [], actual: $service->slots(token: self::TOKEN, date: '2026-11-27'));

		$week = $service->week(token: self::TOKEN, date: '2026-11-24');
		$this->assertSame(expected: 60, actual: $week['slotMinutes']);
		$this->assertSame(expected: ['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26'], actual: array_column($week['days'], 'date'));

		$this->assertSame(expected: BookingLinkService::BOOKED, actual: self::anna(service: $service, start: '2026-11-24T15:00:00+01:00'));
		$this->assertSame(expected: '2026-11-24 16:00', actual: $this->built['end']->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d H:i'));
		$this->assertSame(expected: BookingLinkService::NOT_FREE, actual: self::anna(service: $service, start: '2026-11-24T09:30:00+01:00'));
	}//end testTheOwnersDurationAndWindowShapeTheSlots()

	/**
	 * Quarter-hour slots step by fifteen minutes and fill the working day.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testQuarterHourSlotsFillTheDay(): void {
		$this->choices = ['booking_link_duration' => '15'];

		$starts = self::starts(slots: $this->service()->slots(token: self::TOKEN, date: '2026-11-24'));

		$this->assertCount(expectedCount: 32, haystack: $starts);
		$this->assertSame(expected: ['09:00', '09:15'], actual: array_slice($starts, 0, 2));
		$this->assertSame(expected: '16:45', actual: end($starts));
	}//end testQuarterHourSlotsFillTheDay()

	/**
	 * When the owner meets by phone only or at the desk, that is written whatever the booker sent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheOwnersWayOfMeetingIsWritten(): void {
		$jan = ['name' => 'Jan', 'email' => 'jan@example.org', 'channel' => 'video'];

		$this->choices = ['booking_link_how' => 'desk'];
		$service = $this->service();
		$this->assertSame(expected: 'desk', actual: $service->week(token: self::TOKEN, date: '')['how']);
		$service->book(token: self::TOKEN, start: '2026-11-24T10:00:00+01:00', booker: $jan);
		$this->assertSame(expected: "Booked through your booking link by Jan (jan@example.org).\nHow: at the desk", actual: $this->built['description']);

		$this->choices = ['booking_link_how' => 'phone'];
		$this->service()->book(token: self::TOKEN, start: '2026-11-24T10:30:00+01:00', booker: $jan);
		$this->assertSame(expected: "Booked through your booking link by Jan (jan@example.org).\nHow: phone call", actual: $this->built['description']);

		$this->choices = ['booking_link_how' => 'carrier-pigeon', 'booking_link_duration' => '45'];
		$week = $this->service()->week(token: self::TOKEN, date: '');
		$this->assertSame(expected: 'phone-or-video', actual: $week['how']);
		$this->assertSame(expected: 30, actual: $week['slotMinutes']);
	}//end testTheOwnersWayOfMeetingIsWritten()

	/**
	 * Every booking that lands in the calendar is listed under "Booked through the link" (board
	 * PqBookingLink), the latest appointment first and without the booker's email address; a refused
	 * booking is not listed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testABookingIsListedAsBookedThroughTheLink(): void {
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-24 11:00'), 'DTEND' => self::at(local: '2026-11-24 12:00')]];
		$service = $this->service();

		$sanne = ['name' => 'Sanne Visser', 'email' => 'sanne@example.org', 'subject' => 'Quote Kerkstraat 12', 'channel' => 'phone'];
		$jan = ['name' => 'J. de Vries', 'email' => 'jan@example.org', 'subject' => 'Shed permit', 'channel' => 'video'];
		$janBooked = $service->book(token: self::TOKEN, start: '2026-11-26T09:30:00+01:00', booker: $jan);
		$sanneBooked = $service->book(token: self::TOKEN, start: '2026-11-24T10:30:00+01:00', booker: $sanne);
		$busyRefused = $service->book(token: self::TOKEN, start: '2026-11-24T11:00:00+01:00', booker: $sanne);
		$outcomes = [$janBooked, $sanneBooked, $busyRefused];
		$this->assertSame(expected: [BookingLinkService::BOOKED, BookingLinkService::BOOKED, BookingLinkService::NOT_FREE], actual: $outcomes);

		$this->assertStringNotContainsString(needle: 'example.org', haystack: $this->choices[BookingLinkLog::KEY]);
		$this->assertSame(
			expected: [
				[
					'start' => '2026-11-26T09:30:00+01:00',
					'end' => '2026-11-26T10:00:00+01:00',
					'name' => 'J. de Vries',
					'channel' => 'video',
					'subject' => 'Shed permit',
					'status' => 'booked',
				],
				[
					'start' => '2026-11-24T10:30:00+01:00',
					'end' => '2026-11-24T11:00:00+01:00',
					'name' => 'Sanne Visser',
					'channel' => 'phone',
					'subject' => 'Quote Kerkstraat 12',
					'status' => 'booked',
				],
			],
			actual: (new BookingLinkLog(config: $this->configOver()))->recent(owner: 'daan')
		);
	}//end testABookingIsListedAsBookedThroughTheLink()

	/**
	 * A booking that lands in the calendar is confirmed to both sides with the event as the invitation;
	 * a refused booking is not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testABookingThatLandsIsConfirmedToBothSides(): void {
		$this->events['personal'] = [['DTSTART' => self::at(local: '2026-11-24 11:00'), 'DTEND' => self::at(local: '2026-11-24 12:00')]];
		$service = $this->service();
		$sanne = ['name' => 'Sanne Visser', 'email' => 'sanne@example.org', 'subject' => 'Quote Kerkstraat 12', 'channel' => 'phone'];

		$booked = $service->book(token: self::TOKEN, start: '2026-11-24T10:30:00+01:00', booker: $sanne);
		$refused = $service->book(token: self::TOKEN, start: '2026-11-24T11:00:00+01:00', booker: $sanne);

		$this->assertSame(expected: [BookingLinkService::BOOKED, BookingLinkService::NOT_FREE], actual: [$booked, $refused]);
		$this->assertCount(expectedCount: 1, haystack: $this->confirmed);
		$this->assertSame(expected: 'daan', actual: $this->confirmed[0]['owner']);
		$this->assertSame(expected: 'BEGIN:VCALENDAR Meeting with Sanne Visser END:VCALENDAR', actual: $this->confirmed[0]['ics']);
		$booking = $this->confirmed[0]['booking'];
		$this->assertSame(
			expected: ['Sanne Visser', 'sanne@example.org', 'phone', 'Quote Kerkstraat 12'],
			actual: [$booking['name'], $booking['email'], $booking['channel'], $booking['subject']]
		);
		$this->assertSame(expected: '2026-11-24T10:30:00+01:00', actual: $booking['start']->format(DATE_ATOM));
		$this->assertSame(expected: '2026-11-24T11:00:00+01:00', actual: $booking['end']->format(DATE_ATOM));
		$this->assertSame(expected: self::TOKEN, actual: $booking['token']);
		$this->assertMatchesRegularExpression(pattern: '/^[a-f0-9]{32}$/', string: $booking['ref']);
		$listed = (new BookingLinkLog(config: $this->configOver()))->find(owner: 'daan', ref: $booking['ref']);
		$this->assertSame(expected: 'Sanne Visser', actual: $listed['name']);
	}//end testABookingThatLandsIsConfirmedToBothSides()

	/**
	 * A link names its owner's uid, display name and zone; a link nobody holds names nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testALinkNamesItsOwner(): void {
		$service = $this->service();

		$this->assertSame(expected: ['uid' => 'daan', 'name' => 'Daan Verbeek', 'zone' => self::ZONE], actual: $service->owner(token: self::TOKEN));
		$this->assertNull(actual: $service->owner(token: str_repeat('Z', 32)));
	}//end testALinkNamesItsOwner()

	/**
	 * The UID is read from the event's iCalendar text, also when its line is folded or has parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheEventsUidIsReadFromItsIcs(): void {
		$this->assertSame(expected: 'abc-123', actual: OwnCalendar::uidOf(ics: "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:abc-123\r\nEND:VEVENT\r\n"));
		$this->assertSame(expected: 'abcdef-123', actual: OwnCalendar::uidOf(ics: "BEGIN:VEVENT\r\nUID:abc\r\n def-123\r\nSUMMARY:x\r\n"));
		$this->assertSame(expected: 'x1', actual: OwnCalendar::uidOf(ics: "BEGIN:VEVENT\nuid;X-A=b:x1\nEND:VEVENT"));
		$this->assertSame(expected: '', actual: OwnCalendar::uidOf(ics: 'BEGIN:VCALENDAR END:VCALENDAR'));
	}//end testTheEventsUidIsReadFromItsIcs()

	/**
	 * A config that reads Daan's stored preferences.
	 *
	 * @return IConfig The config.
	 */
	private function configOver(): IConfig {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = ''): string => ($this->choices[$key] ?? $default)
		);
		return $config;
	}//end configOver()
}//end class
