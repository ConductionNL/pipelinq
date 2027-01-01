<?php

/**
 * BookingService edges: the loading failures, the system actor, the provider
 * seams that are absent or fail, the no-show count of the customer, and the
 * cancellation charge policies.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\EligibilityService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * BookingService against an in-memory object store.
 */
#[CoversClass(\OCA\Pipelinq\Service\BookingService::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingReschedule::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesTrait(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class BookingServiceCoverageTest extends TestCase {

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Objects find() returns, by id; a Throwable is thrown instead.
	 *
	 * @var array<string, array<string, mixed>|\Throwable>
	 */
	private array $objects = [];

	/**
	 * Saves: uuid and payload.
	 *
	 * @var list<array{0: ?string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Uuids whose save throws.
	 *
	 * @var list<string>
	 */
	private array $saveFails = [];

	/**
	 * Warnings logged.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * The user's uid, or null for no user.
	 *
	 * @var string|null
	 */
	private ?string $uid = 'admin';

	/**
	 * Whether invalidateCache() throws.
	 *
	 * @var bool
	 */
	private bool $invalidateFails = false;

	/**
	 * Configure the register and schemas.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->config = [
			'register'        => 'pipelinq',
			'booking_schema'  => 'appointmentBooking',
			'service_schema'  => 'appointmentService',
			'resource_schema' => 'appointmentResource',
			'contact_schema'  => 'contact',
		];
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return BookingService
	 */
	private function service(): BookingService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default)
		);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($this->uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($this->uid);
		}

		$session->method('getUser')->willReturn($user);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (string|int $id): ?ObjectEntityInterface {
				$row = ($this->objects[(string)$id] ?? null);
				if ($row instanceof \Throwable) {
					throw $row;
				}

				return $row === null ? null : self::entity(id: (string)$id, row: $row);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array|object $payload, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntityInterface {
				$this->saved[] = [$options->uuid, $payload];
				if (in_array($options->uuid, $this->saveFails, true) === true) {
					throw new RuntimeException('save failed');
				}

				return self::entity(id: ($options->uuid ?? 'new-1'), row: []);
			}
		);

		$availability = $this->createMock(AvailabilityService::class);
		if ($this->invalidateFails === true) {
			$availability->method('invalidateCache')->willThrowException(new RuntimeException('cache down'));
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new BookingService(
			appConfig: $appConfig,
			userSession: $session,
			availabilityService: $availability,
			eligibilityService: $this->createMock(EligibilityService::class),
			logger: $logger,
			jobList: $this->createMock(IJobList::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end service()

	/**
	 * A row as the entity OpenRegister returns.
	 *
	 * @param string               $id  The uuid.
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(string $id, array $row): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($id);
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * An ISO time this many hours from now.
	 *
	 * @param int $hours The hours.
	 *
	 * @return string
	 */
	private static function inHours(int $hours): string {
		return (new DateTimeImmutable('+' . $hours . ' hours', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end inHours()

	/**
	 * A booking row.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function booking(array $overrides=[]): array {
		return array_merge(
			[
				'customerId'          => 'cust-1',
				'serviceId'           => 'svc-1',
				'startAt'             => self::inHours(2),
				'endAt'               => self::inHours(3),
				'status'              => 'confirmed',
				'statusHistory'       => [],
				'resourceAssignments' => [
					['resourceId' => 'res-1', 'startAt' => '2026-12-24T10:00:00+00:00'],
					'not an assignment',
					['resourceId' => 'res-2'],
				],
			],
			$overrides
		);
	}//end booking()

	/**
	 * The saved payload of the booking.
	 *
	 * @param string $uuid The booking.
	 *
	 * @return array<string, mixed>
	 */
	private function savedBooking(string $uuid): array {
		foreach ($this->saved as [$id, $payload]) {
			if ($id === $uuid) {
				return $payload;
			}
		}

		self::fail('Booking ' . $uuid . ' was not saved.');
	}//end savedBooking()

	/**
	 * Logged warning messages.
	 *
	 * @return list<string>
	 */
	private function warningMessages(): array {
		return array_column($this->warnings, 0);
	}//end warningMessages()

	/**
	 * A no-show without a staff user or session user is signed by the system;
	 * a failing customer lookup and fee charge are logged, not thrown.
	 *
	 * @return void
	 */
	public function testNoShowBySystemWithFailingCustomerLookupAndCharge(): void {
		$this->uid             = null;
		$this->invalidateFails = true;
		$this->objects         = [
			'b-1'    => self::booking(),
			'svc-1'  => ['noShowFee' => 12.5],
			'cust-1' => new RuntimeException('contact gone'),
		];
		$payment = new class {
			/**
			 * Fail to charge.
			 *
			 * @param string $bookingId The booking.
			 * @param float  $amount    The fee.
			 *
			 * @return void
			 */
			public function chargeNoShowFee(string $bookingId, float $amount): void {
				throw new RuntimeException('psp down');
			}
		};
		$service = $this->service();
		$service->setPaymentProvider(provider: $payment);

		$service->markNoShow(bookingId: 'b-1', staffUserId: '');

		$saved = $this->savedBooking(uuid: 'b-1');
		self::assertSame('no-show', $saved['status']);
		self::assertSame('system', $saved['statusHistory'][0]['changedBy']);
		self::assertCount(1, $this->saved);
		self::assertContains(['Pipelinq: customer load for no-show failed', ['customer' => 'cust-1']], $this->warnings);
		self::assertContains(['Pipelinq: no-show fee charge failed', ['booking' => 'b-1', 'amount' => 12.5]], $this->warnings);
		self::assertContains(
			['Pipelinq: availability invalidation failed', ['resource' => 'res-1', 'date' => '2026-12-24']],
			$this->warnings
		);
	}//end testNoShowBySystemWithFailingCustomerLookupAndCharge()

	/**
	 * A session user with an empty uid is the system too; the customer's count is
	 * incremented, a failing save of it logged, and a provider without the fee seam skipped.
	 *
	 * @return void
	 */
	public function testNoShowIncrementsCountAndLogsAFailingSave(): void {
		$this->uid       = '';
		$this->objects   = [
			'b-1'    => self::booking(),
			'svc-1'  => ['noShowFee' => 12.5],
			'cust-1' => ['name' => 'Jan', 'noShowCount' => 2],
		];
		$this->saveFails = ['cust-1'];
		$service         = $this->service();
		$service->setPaymentProvider(provider: new \stdClass());

		$service->markNoShow(bookingId: 'b-1', staffUserId: '');

		self::assertSame('system', $this->savedBooking(uuid: 'b-1')['statusHistory'][0]['changedBy']);
		self::assertSame(3, $this->savedBooking(uuid: 'cust-1')['noShowCount']);
		self::assertSame(['Pipelinq: customer no-show count save failed'], $this->warningMessages());
	}//end testNoShowIncrementsCountAndLogsAFailingSave()

	/**
	 * The session user signs a no-show; a missing customer or customer schema skips the count.
	 *
	 * @return void
	 */
	public function testNoShowSkipsTheCountWithoutCustomerOrSchema(): void {
		$this->uid     = 'clerk';
		$this->objects = ['b-1' => self::booking(), 'b-2' => self::booking(['customerId' => 'cust-x'])];
		$service       = $this->service();

		$service->markNoShow(bookingId: 'b-1', staffUserId: '');
		self::assertSame('clerk', $this->savedBooking(uuid: 'b-1')['statusHistory'][0]['changedBy']);

		$service->markNoShow(bookingId: 'b-2', staffUserId: 'staff-1');
		self::assertSame('staff-1', $this->savedBooking(uuid: 'b-2')['statusHistory'][0]['changedBy']);

		$this->config['contact_schema'] = '';
		$this->objects['b-3']           = self::booking();
		$this->objects['cust-1']        = ['noShowCount' => 0];
		$this->service()->markNoShow(bookingId: 'b-3', staffUserId: 'staff-1');

		$this->config['contact_schema'] = 'contact';
		$this->objects['b-4']           = self::booking(['customerId' => '']);
		$this->service()->markNoShow(bookingId: 'b-4', staffUserId: 'staff-1');

		self::assertSame(['b-1', 'b-2', 'b-3', 'b-4'], array_column($this->saved, 0));
		self::assertSame([], $this->warnings);
	}//end testNoShowSkipsTheCountWithoutCustomerOrSchema()

	/**
	 * A late customer cancellation under charge-deposit charges the booking's deposit;
	 * a failing charge is logged.
	 *
	 * @return void
	 */
	public function testLateCancellationChargesTheDepositAndLogsAFailingCharge(): void {
		$this->objects = [
			'b-1'   => self::booking(['depositAmount' => 15.0]),
			'svc-1' => ['cancellationPolicy' => 'charge-deposit', 'cancellationHoursBefore' => 24, 'depositAmount' => 40.0],
		];
		$payment = new class {
			/**
			 * The amounts asked.
			 *
			 * @var list<float>
			 */
			public array $amounts = [];

			/**
			 * Record, then fail.
			 *
			 * @param string $bookingId The booking.
			 * @param float  $amount    The fee.
			 *
			 * @return void
			 */
			public function chargeCancellationFee(string $bookingId, float $amount): void {
				$this->amounts[] = $amount;
				throw new RuntimeException('psp down');
			}
		};
		$service = $this->service();
		$service->setPaymentProvider(provider: $payment);

		$service->cancelBooking(bookingId: 'b-1', reason: 'Ziek', cancelledBy: 'cust-1');

		self::assertSame([15.0], $payment->amounts);
		self::assertSame('cancelled-by-customer', $this->savedBooking(uuid: 'b-1')['status']);
		self::assertSame(
			[['Pipelinq: cancellation fee charge failed', ['booking' => 'b-1', 'amount' => 15.0]]],
			$this->warnings
		);
	}//end testLateCancellationChargesTheDepositAndLogsAFailingCharge()

	/**
	 * Without a deposit on the booking, the service's deposit is charged; a provider
	 * without the cancellation seam is skipped.
	 *
	 * @return void
	 */
	public function testDepositFallsBackToTheServiceAndProviderWithoutSeamIsSkipped(): void {
		$this->objects = [
			'b-1'   => self::booking(),
			'svc-1' => ['cancellationPolicy' => 'charge-deposit', 'depositAmount' => 40.0],
		];
		$payment = new class {
			/**
			 * The amounts asked.
			 *
			 * @var list<float>
			 */
			public array $amounts = [];

			/**
			 * Record.
			 *
			 * @param string $bookingId The booking.
			 * @param float  $amount    The fee.
			 *
			 * @return void
			 */
			public function chargeCancellationFee(string $bookingId, float $amount): void {
				$this->amounts[] = $amount;
			}
		};
		$service = $this->service();
		$service->setPaymentProvider(provider: $payment);
		$service->cancelBooking(bookingId: 'b-1', reason: 'Ziek', cancelledBy: 'cust-1');
		self::assertSame([40.0], $payment->amounts);

		$this->objects['b-2'] = self::booking();
		$service->setPaymentProvider(provider: new \stdClass());
		$service->cancelBooking(bookingId: 'b-2', reason: 'Ziek', cancelledBy: 'cust-1');
		self::assertSame([40.0], $payment->amounts);
		self::assertSame([], $this->warnings);
	}//end testDepositFallsBackToTheServiceAndProviderWithoutSeamIsSkipped()

	/**
	 * A cancellation without an actor is the business's, signed by the system, and never charged.
	 *
	 * @return void
	 */
	public function testCancellationWithoutActorIsTheBusinessesBySystem(): void {
		$this->objects = [
			'b-1'   => self::booking(),
			'svc-1' => ['cancellationPolicy' => 'always-charge', 'price' => 50.0],
		];
		// A provider that records every charge, so the test can assert none was made.
		$payment = new class {
			public int $charges = 0;

			public function chargeCancellationFee(mixed ...$arguments): mixed {
				$this->charges++;
				return null;
			}
		};
		$service = $this->service();
		$service->setPaymentProvider(provider: $payment);

		$service->cancelBooking(bookingId: 'b-1', reason: 'Gesloten', cancelledBy: '');

		$saved = $this->savedBooking(uuid: 'b-1');
		self::assertSame('cancelled-by-business', $saved['status']);
		self::assertSame('system', $saved['cancelledBy']);
		self::assertSame(0, $payment->charges);
	}//end testCancellationWithoutActorIsTheBusinessesBySystem()

	/**
	 * A late always-charge cancellation without a payment provider is saved and not charged.
	 *
	 * @return void
	 */
	public function testLateCancellationWithoutPaymentProvider(): void {
		$this->objects = [
			'b-1'   => self::booking(),
			'svc-1' => ['cancellationPolicy' => 'always-charge', 'price' => 50.0, 'cancellationHoursBefore' => 24],
		];

		$this->service()->cancelBooking(bookingId: 'b-1', reason: 'x', cancelledBy: 'cust-1');

		self::assertSame('cancelled-by-customer', $this->savedBooking(uuid: 'b-1')['status']);
		self::assertSame([], $this->warnings);
	}//end testLateCancellationWithoutPaymentProvider()

	/**
	 * A customer cancellation of a booking without a start time, or without a service, is free.
	 *
	 * @return void
	 */
	public function testCancellationWithoutStartOrServiceIsFree(): void {
		$this->objects = [
			'b-1'   => self::booking(['startAt' => '']),
			'b-2'   => self::booking(['serviceId' => '']),
			'svc-1' => ['cancellationPolicy' => 'always-charge', 'price' => 50.0],
		];
		// A provider that records every charge, so the test can assert none was made.
		$payment = new class {
			public int $charges = 0;

			public function chargeCancellationFee(mixed ...$arguments): mixed {
				$this->charges++;
				return null;
			}
		};
		$service = $this->service();
		$service->setPaymentProvider(provider: $payment);

		$service->cancelBooking(bookingId: 'b-1', reason: 'x', cancelledBy: 'cust-1');
		$service->cancelBooking(bookingId: 'b-2', reason: 'x', cancelledBy: 'cust-1');

		self::assertSame('cancelled-by-customer', $this->savedBooking(uuid: 'b-1')['status']);
		self::assertSame('cancelled-by-customer', $this->savedBooking(uuid: 'b-2')['status']);
		self::assertSame(0, $payment->charges);
	}//end testCancellationWithoutStartOrServiceIsFree()

	/**
	 * Confirming logs a failing email or calendar seam, and skips providers without the seam.
	 *
	 * @return void
	 */
	public function testConfirmationSeamsThatFailOrAreAbsent(): void {
		$this->objects = [
			'b-1' => self::booking(['status' => 'pending-deposit', 'resourceAssignments' => 'none']),
			'b-2' => self::booking(['status' => 'pending-deposit']),
		];
		$failing = new class {
			/**
			 * Fail.
			 *
			 * @param string $bookingId The booking.
			 *
			 * @return void
			 */
			public function sendConfirmation(string $bookingId): void {
				throw new RuntimeException('smtp down');
			}

			/**
			 * Fail.
			 *
			 * @param string $bookingId The booking.
			 *
			 * @return void
			 */
			public function pushBookingEvent(string $bookingId): void {
				throw new RuntimeException('caldav down');
			}
		};
		$service = $this->service();
		$service->setEmailProvider(provider: $failing);
		$service->setCalendarProvider(provider: $failing);

		$service->confirmBooking(bookingId: 'b-1', reason: 'Aanbetaling ontvangen');

		self::assertSame('confirmed', $this->savedBooking(uuid: 'b-1')['status']);
		self::assertSame(
			[
				['Pipelinq: confirmation email seam failed', ['booking' => 'b-1']],
				['Pipelinq: calendar push seam failed', ['booking' => 'b-1']],
			],
			$this->warnings
		);

		$service->setEmailProvider(provider: new \stdClass());
		$service->setCalendarProvider(provider: new \stdClass());
		$service->confirmBooking(bookingId: 'b-2', reason: 'Aanbetaling ontvangen');
		self::assertSame('confirmed', $this->savedBooking(uuid: 'b-2')['status']);
		self::assertCount(2, $this->warnings);
	}//end testConfirmationSeamsThatFailOrAreAbsent()

	/**
	 * Loading a booking refuses an empty id, a missing configuration, a failing lookup and an absent booking.
	 *
	 * @return void
	 */
	public function testLoadingABookingFails(): void {
		$service = $this->service();
		try {
			$service->completeBooking(bookingId: '');
			self::fail('Expected InvalidArgumentException.');
		} catch (InvalidArgumentException $e) {
			self::assertSame('bookingId must be a non-empty string', $e->getMessage());
		}

		try {
			$service->completeBooking(bookingId: 'nope');
			self::fail('Expected RuntimeException.');
		} catch (RuntimeException $e) {
			self::assertSame('Booking nope not found', $e->getMessage());
		}

		$cause                = new RuntimeException('db down');
		$this->objects['b-9'] = $cause;
		try {
			$service->completeBooking(bookingId: 'b-9');
			self::fail('Expected RuntimeException.');
		} catch (RuntimeException $e) {
			self::assertSame('Booking lookup failed', $e->getMessage());
			self::assertSame($cause, $e->getPrevious());
		}

		self::assertSame([['Pipelinq: booking load failed', ['booking' => 'b-9']]], $this->warnings);

		$this->config['booking_schema'] = '';
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Booking register/schema not configured');
		$this->service()->completeBooking(bookingId: 'b-1');
	}//end testLoadingABookingFails()

	/**
	 * A status the lifecycle does not know is refused as an unknown source.
	 *
	 * @return void
	 */
	public function testUnknownSourceStatusIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown source status: archived');
		$this->service()->assertTransitionAllowed(from: 'archived', to: 'confirmed');
	}//end testUnknownSourceStatusIsRefused()

	/**
	 * Rescheduling keeps an end time it cannot read, and skips non-array assignments.
	 *
	 * @return void
	 */
	public function testRescheduleKeepsAnUnreadableEndTime(): void {
		$this->objects = [
			'b-1'   => self::booking(['endAt' => 'not a time']),
			'svc-1' => ['durationMinutes' => 30],
		];

		$newId = $this->service()->rescheduleBooking(bookingId: 'b-1', newStartAt: self::inHours(30));

		$payloads = array_column($this->saved, 1);
		self::assertSame('not a time', $payloads[0]['endAt']);
		self::assertSame('rescheduled', $payloads[1]['status']);
		self::assertSame([null, 'b-1'], array_column($this->saved, 0));
		self::assertSame('new-1', $newId);
	}//end testRescheduleKeepsAnUnreadableEndTime()


	/**
	 * A new booking keeps only the array assignments; a non-list becomes none.
	 *
	 * @return void
	 */
	public function testCreateBookingNormalisesTheAssignments(): void {
		$this->objects = ['svc-1' => ['durationMinutes' => 30]];
		$request       = [
			'customerId' => 'cust-1',
			'serviceId'  => 'svc-1',
			'startAt'    => self::inHours(2),
			'endAt'      => self::inHours(3),
		];

		$service = $this->service();
		$service->createBooking(
			data: $request + ['resourceAssignments' => ['not an assignment', ['stepIndex' => 1, 'resourceId' => 'res-1']]],
			source: 'admin'
		);
		$service->createBooking(data: $request + ['resourceAssignments' => 'res-1'], source: 'admin');

		$payloads = array_column($this->saved, 1);
		self::assertCount(1, $payloads[0]['resourceAssignments']);
		self::assertSame('res-1', $payloads[0]['resourceAssignments'][0]['resourceId']);
		self::assertSame([], $payloads[1]['resourceAssignments']);
	}//end testCreateBookingNormalisesTheAssignments()

	/**
	 * Without a booking schema a booking cannot be saved, and the caller is told so.
	 *
	 * @return void
	 */
	public function testCreateBookingWithoutABookingSchemaFails(): void {
		$this->config['booking_schema'] = '';
		$this->objects = ['svc-1' => ['durationMinutes' => 30]];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Booking register/schema not configured');

		$this->service()->createBooking(
			data: ['customerId' => 'cust-1', 'serviceId' => 'svc-1', 'startAt' => self::inHours(2), 'endAt' => self::inHours(3)],
			source: 'admin'
		);
	}//end testCreateBookingWithoutABookingSchemaFails()

	/**
	 * An empty new start is refused before anything is read.
	 *
	 * @return void
	 */
	public function testRescheduleRefusesAnEmptyStart(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('newStartAt must be an ISO-8601 timestamp');

		try {
			$this->service()->rescheduleBooking(bookingId: 'b-1', newStartAt: '');
		} finally {
			self::assertSame([], $this->saved);
		}
	}//end testRescheduleRefusesAnEmptyStart()
}//end class
