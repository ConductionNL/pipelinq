<?php

/**
 * Unit tests for BookingLinkAppointments.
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
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use DateTimeImmutable;
use OCA\Pipelinq\Service\BookingLink\BookingLinkAppointments;
use OCA\Pipelinq\Service\BookingLink\BookingLinkConfirmation;
use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCA\Pipelinq\Service\BookingLink\BookingLinkService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Seeing and cancelling an appointment from the address in its confirmation.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */
#[CoversClass(BookingLinkAppointments::class)]
#[CoversClass(BookingLinkLog::class)]
class BookingLinkAppointmentsTest extends TestCase {

	/**
	 * Daan's link.
	 *
	 * @var string
	 */
	private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz012345';

	/**
	 * Daan's stored preferences.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * The cancellations the owner was told of: per call the owner and the booking.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: int}>
	 */
	private array $told = [];

	/**
	 * Now.
	 *
	 * @var string
	 */
	private string $now = '2026-11-23T08:00:00+01:00';

	/**
	 * Reads of the preferences left before another request cancels every booking; null for never.
	 *
	 * @var int|null
	 */
	private ?int $readsBeforeRace = null;

	/**
	 * The log over Daan's preferences.
	 *
	 * @return BookingLinkLog The log.
	 */
	private function log(): BookingLinkLog {
		return new BookingLinkLog(config: $this->config());
	}//end log()

	/**
	 * A config over Daan's preferences.
	 *
	 * @return IConfig The config.
	 */
	private function config(): IConfig {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $default = ''): string {
				if ($this->readsBeforeRace === 0) {
					$this->prefs = str_replace('"status":"booked"', '"status":"cancelled"', $this->prefs);
					$this->readsBeforeRace = null;
				} elseif ($this->readsBeforeRace !== null) {
					$this->readsBeforeRace--;
				}

				return ($this->prefs[$key] ?? $default);
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value): void {
				$this->prefs[$key] = $value;
			}
		);
		return $config;
	}//end config()

	/**
	 * The appointments over Daan's link.
	 *
	 * @return BookingLinkAppointments The appointments.
	 */
	private function appointments(): BookingLinkAppointments {
		$bookings = $this->createMock(originalClassName: BookingLinkService::class);
		$bookings->method('owner')->willReturnCallback(
			static fn (string $token): ?array => match ($token) {
				self::TOKEN => ['uid' => 'daan', 'name' => 'Daan Verbeek', 'zone' => 'Europe/Amsterdam'],
				default => null,
			}
		);

		$confirmation = $this->createMock(originalClassName: BookingLinkConfirmation::class);
		$confirmation->method('cancelled')->willReturnCallback(
			function (string $owner, array $booking, DateTimeImmutable $stamp): bool {
				$this->told[] = [$owner, $booking, $stamp->getTimestamp()];
				return true;
			}
		);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => (new DateTimeImmutable($this->now))->getTimestamp());

		return new BookingLinkAppointments(
			bookings: $bookings,
			log: $this->log(),
			confirmation: $confirmation,
			time: $time
		);
	}//end appointments()

	/**
	 * Sanne's booking on Tuesday 24 November, 10:30.
	 *
	 * @return string Its reference.
	 */
	private function sanneBooked(): string {
		return $this->log()->record(
			owner: 'daan',
			booking: [
				'start' => '2026-11-24T10:30:00+01:00',
				'end' => '2026-11-24T11:00:00+01:00',
				'name' => 'Sanne Visser',
				'channel' => 'phone',
				'subject' => 'Quote Kerkstraat 12',
				'uid' => 'evt-sanne',
			]
		);
	}//end sanneBooked()

	/**
	 * The booker opens their appointment from the confirmation: who with, when, how and what about.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheBookerSeesTheirAppointment(): void {
		$ref = $this->sanneBooked();

		$this->assertSame(
			expected: [
				'state' => BookingLinkAppointments::OPEN,
				'owner' => 'Daan Verbeek',
				'zone' => 'Europe/Amsterdam',
				'appointment' => [
					'start' => '2026-11-24T10:30:00+01:00',
					'end' => '2026-11-24T11:00:00+01:00',
					'name' => 'Sanne Visser',
					'channel' => 'phone',
					'subject' => 'Quote Kerkstraat 12',
				],
			],
			actual: $this->appointments()->lookup(token: self::TOKEN, ref: $ref)
		);
	}//end testTheBookerSeesTheirAppointment()

	/**
	 * Cancelling marks it cancelled in the owner's list and tells the owner with the event's UID; it is cancelled once.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testCancellingTellsTheOwnerOnce(): void {
		$ref = $this->sanneBooked();
		$appointments = $this->appointments();

		$this->assertSame(expected: BookingLinkAppointments::CANCELLED_NOW, actual: $appointments->cancel(token: self::TOKEN, ref: $ref));
		$this->assertSame(expected: BookingLinkAppointments::CANCELLED, actual: $appointments->cancel(token: self::TOKEN, ref: $ref));

		$this->assertCount(expectedCount: 1, haystack: $this->told);
		[$owner, $booking, $stamp] = $this->told[0];
		$this->assertSame(expected: ['daan', 'evt-sanne', 'Sanne Visser'], actual: [$owner, $booking['uid'], $booking['name']]);
		$this->assertSame(expected: (new DateTimeImmutable($this->now))->getTimestamp(), actual: $stamp);
		$this->assertSame(expected: 'cancelled', actual: $this->log()->recent(owner: 'daan')[0]['status']);
		$this->assertSame(expected: BookingLinkAppointments::CANCELLED, actual: $appointments->lookup(token: self::TOKEN, ref: $ref)['state']);
	}//end testCancellingTellsTheOwnerOnce()

	/**
	 * When another request cancels between the read and the write, it is cancelled and nobody is told twice.
	 *
	 * @return void
	 */
	public function testACancellationThatLosesTheRaceIsAlreadyCancelled(): void {
		$ref = $this->sanneBooked();
		$appointments = $this->appointments();
		$this->readsBeforeRace = 1;

		$this->assertSame(expected: BookingLinkAppointments::CANCELLED, actual: $appointments->cancel(token: self::TOKEN, ref: $ref));
		$this->assertSame(expected: [], actual: $this->told);
	}//end testACancellationThatLosesTheRaceIsAlreadyCancelled()

	/**
	 * An appointment that has started cannot be cancelled here, and nobody is told.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAStartedAppointmentCannotBeCancelled(): void {
		$ref = $this->sanneBooked();
		$this->now = '2026-11-24T10:30:00+01:00';

		$this->assertSame(expected: BookingLinkAppointments::PAST, actual: $this->appointments()->lookup(token: self::TOKEN, ref: $ref)['state']);
		$this->assertSame(expected: BookingLinkAppointments::PAST, actual: $this->appointments()->cancel(token: self::TOKEN, ref: $ref));
		$this->assertSame(expected: [], actual: $this->told);
		$this->assertSame(expected: 'booked', actual: $this->log()->recent(owner: 'daan')[0]['status']);
	}//end testAStartedAppointmentCannotBeCancelled()

	/**
	 * Another link or a reference the list does not hold names no appointment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAnUnknownLinkOrReferenceNamesNothing(): void {
		$ref = $this->sanneBooked();
		$appointments = $this->appointments();

		$this->assertSame(expected: ['state' => BookingLinkAppointments::UNKNOWN_LINK], actual: $appointments->lookup(token: str_repeat('Z', 32), ref: $ref));
		$unknown = $appointments->lookup(token: self::TOKEN, ref: str_repeat('0', 32));
		$this->assertSame(expected: ['state' => BookingLinkAppointments::UNKNOWN_APPOINTMENT], actual: $unknown);
		$this->assertSame(expected: BookingLinkAppointments::UNKNOWN_LINK, actual: $appointments->cancel(token: str_repeat('Z', 32), ref: $ref));
		$this->assertSame(expected: BookingLinkAppointments::UNKNOWN_APPOINTMENT, actual: $appointments->cancel(token: self::TOKEN, ref: 'nope'));
		$this->assertSame(expected: [], actual: $this->told);
	}//end testAnUnknownLinkOrReferenceNamesNothing()
}//end class
