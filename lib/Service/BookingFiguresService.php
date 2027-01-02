<?php

/**
 * Pipelinq BookingFiguresService.
 *
 * How busy an appointment resource is (REQ-SRG-004): its bookings this week and
 * the share of its bookable time (working hours this week minus vacations) those
 * bookings fill. A service's figures (REQ-SRG-003) come from the report engine.
 * All data is read from OpenRegister.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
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
 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-a-service-page-shows-how-busy-the-service-is-req-srg-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BookingFiguresServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Week figures for appointment resources (a service's figures come from the report engine, see AppointmentFiguresReader).
 *
 * A booking that was cancelled or rescheduled did not take place, so it is
 * neither counted nor filling bookable time. A no-show did take its slot and is
 * counted. "This week" is the ISO week (Monday 00:00 up to the next Monday) in
 * the server's time zone.
 *
 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-a-resource-page-shows-how-much-of-its-bookable-time-is-booked-req-srg-004
 */
class BookingFiguresService implements BookingFiguresServiceInterface {
	use \OCA\Pipelinq\Service\Support\BookingMinutes;
	use NullablePayloadToArray;

	/**
	 * App-config key of the booking schema.
	 *
	 * @var string
	 */
	public const BOOKING_SCHEMA_KEY = 'booking_schema';

	/**
	 * App-config key of the resource schema.
	 *
	 * @var string
	 */
	public const RESOURCE_SCHEMA_KEY = 'resource_schema';

	/**
	 * Booking statuses of bookings that did not take place.
	 *
	 * @var array<int, string>
	 */
	private const NOT_TAKING_PLACE = ['cancelled-by-customer', 'cancelled-by-business', 'rescheduled'];

	/**
	 * Week day names in ISO order (Monday first), as resource working hours name them.
	 *
	 * @var array<int, string>
	 */
	private const WEEK_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     Holds the register and schema ids.
	 * @param ITimeFactory           $timeFactory   The current time.
	 * @param LoggerInterface        $logger        Logs failed reads.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether a moment lies in a half-open range.
	 *
	 * @param DateTimeImmutable                       $at    The moment.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $range From (inclusive) and to (exclusive).
	 *
	 * @return bool
	 */
	private function within(DateTimeImmutable $at, array $range): bool {
		return $at >= $range[0] && $at < $range[1];
	}//end within()

	/**
	 * A resource's bookings this week and the share of its bookable time they fill.
	 *
	 * Bookable time is the resource's working hours on each day of this week,
	 * skipping the days a vacation covers. The share is a whole percentage of
	 * booked over bookable minutes, and null when there is no bookable time, so
	 * a resource on vacation all week shows its count without a share.
	 *
	 * @param string $resourceId The resource id.
	 *
	 * @return array{bookingsThisWeek: int, bookedMinutes: int, bookableMinutes: int, bookedShare: int|null}
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-a-resource-page-shows-how-much-of-its-bookable-time-is-booked-req-srg-004
	 */
	#[Override]
	public function resourceFigures(string $resourceId): array {
		$week = $this->week();
		[$count, $booked] = $this->tally(resourceId: $resourceId, window: $week);
		$bookable = $this->bookableMinutes(resource: $this->resource(resourceId: $resourceId), weekStart: $week[0]);
		return [
			'bookingsThisWeek' => $count,
			'bookedMinutes' => $booked,
			'bookableMinutes' => $bookable,
			'bookedShare' => self::share(booked: $booked, bookable: $bookable),
		];
	}//end resourceFigures()

	/**
	 * How many of the resource's bookings start this week, and how many of its
	 * assigned minutes fall in the week.
	 *
	 * @param string                                            $resourceId The resource id.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window     The week, from (inclusive) and to (exclusive).
	 *
	 * @return array{0: int, 1: int} The count and the booked minutes.
	 */
	private function tally(string $resourceId, array $window): array {
		$count = 0;
		$booked = 0;
		foreach ($this->resourceBookings(resourceId: $resourceId) as [$startAt, $assignments]) {
			if ($startAt !== null && $this->within(at: $startAt, range: $window) === true) {
				$count++;
			}

			foreach ($assignments as $assignment) {
				$booked += $this->minutesWithin(assignment: $assignment, window: $window);
			}
		}

		return [$count, $booked];
	}//end tally()

	/**
	 * The bookings that take place and assign the resource, each with its start (null without one) and those assignments.
	 *
	 * @param string $resourceId The resource id.
	 *
	 * @return iterable<int, array{0: DateTimeImmutable|null, 1: list<array<string, mixed>>}>
	 */
	private function resourceBookings(string $resourceId): iterable {
		foreach ($this->bookings(filters: []) as $booking) {
			if ($this->takesPlace(booking: $booking) === false) {
				continue;
			}

			$assignments = $this->assignmentsOf(booking: $booking, resourceId: $resourceId);
			if ($assignments !== []) {
				yield [$this->moment(value: ($booking['startAt'] ?? null)), $assignments];
			}
		}
	}//end resourceBookings()

	/**
	 * A date-time value as a moment, in the server's time zone when it names none.
	 *
	 * @param mixed $value An ISO 8601 date-time.
	 *
	 * @return DateTimeImmutable|null Null when it is not a date-time.
	 */
	private function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value, $this->now()->getTimezone());
		} catch (\Exception $e) {
			return null;
		}
	}//end moment()

	/**
	 * Monday 00:00 of this week and of the next.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
	 */
	private function week(): array {
		$start = $this->now()->modify('monday this week')->setTime(0, 0);

		return [$start, $start->modify('+7 days')];
	}//end week()

	/**
	 * The current time.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return $this->timeFactory->now();
	}//end now()

	/**
	 * The stored bookings matching equality filters; none when unconfigured or unreadable.
	 *
	 * @param array<string, string> $filters The record filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function bookings(array $filters): array {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::BOOKING_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$rows = $this->objectService->findAll(
				config: ['filters' => array_merge(['register' => $register, 'schema' => $schema], $filters)]
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: booking list failed for booking figures', ['exception' => $e]);
			return [];
		}

		$out = [];
		foreach ($rows as $row) {
			$booking = $this->toArray(object: $row);
			if ($booking !== null) {
				$out[] = $booking;
			}
		}

		return $out;
	}//end bookings()

	/**
	 * One resource; null when unconfigured, absent or unreadable.
	 *
	 * @param string $resourceId The resource id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function resource(string $resourceId): ?array {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::RESOURCE_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$row = $this->objectService->find(id: $resourceId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: resource load failed for booking figures', ['resource' => $resourceId]);
			return null;
		}

		return $this->toArray(object: $row);
	}//end resource()

	/**
	 * The configured register id.
	 *
	 * @return string Empty when unconfigured; OpenRegister is then not called unscoped.
	 */
	private function registerId(): string {
		$register = $this->registerResolver->resolve();
		if ($register === '') {
			$this->logger->debug('Pipelinq: no register configured, booking figures stay empty');
		}

		return $register;
	}//end registerId()

	/**
	 * A configured schema id.
	 *
	 * @param string $key The app-config key.
	 *
	 * @return string
	 */
	private function schemaId(string $key): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
	}//end schemaId()
}//end class
