<?php

/**
 * Pipelinq BookingService.
 *
 * Booking lifecycle for the appointment-booking surface (member 04 of 12).
 * Owns create / confirm / reschedule / cancel / no-show / complete with a
 * validated state machine, statusHistory audit trail (ADR-005), cancellation
 * policy enforcement, and AvailabilityCache invalidation on every write.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 * @spec openspec/specs/appointment-booking/spec.md
 * @spec openspec/specs/appointment-booking/spec.md
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\BackgroundJob\WalkInQueueRebalanceJob;
use OCA\Pipelinq\Kernel\Contracts\BookingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCA\Pipelinq\Util\AppointmentServiceLookup;
use OCA\Pipelinq\Service\Support\ByteTruncate;
use OCA\Pipelinq\Util\ConfiguredRegisterId;
use OCA\Pipelinq\Util\EntityIdOf;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Service\Support\WithoutSelf;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * BookingService — booking lifecycle service.
 *
 * Composes member 02 (AvailabilityService) for slot lookups and validates a
 * strict status state machine. Payment fee charging (member 08) and email
 * dispatch (member 07) are seams: the service appends the intent to
 * `statusHistory` and invokes the optional seam when injected, never blocking
 * on its absence.
 *
 * Status state machine:
 *   pending-deposit -> confirmed
 *   pending-deposit -> cancelled-by-customer | cancelled-by-business
 *   confirmed       -> completed | no-show | cancelled-by-customer | cancelled-by-business | rescheduled
 *   rescheduled is a terminal state (the new booking lives in its own row).
 *   cancelled-*, completed, no-show are terminal.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Cohesive booking-lifecycle service; splitting would fragment one state machine.
 * @SuppressWarnings(PHPMD.TooManyMethods)           Cohesive booking-lifecycle service; splitting would fragment one state machine.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Cohesive booking-lifecycle service; splitting would fragment one state machine.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class BookingService implements BookingServiceInterface {
	use EntityIdOf;
	use NullablePayloadToArray;
	use ConfiguredRegisterId;
	use AppointmentServiceLookup;
	use InjectedObjectService;
	use ByteTruncate;
	use WithoutSelf;

	/**
	 * Schema slug whose `x-openregister-lifecycle` declares the Booking status graph.
	 *
	 * @var string
	 */
	private const BOOKING_SCHEMA_SLUG = 'appointmentBooking';

	/**
	 * App-config key for the Service schema id/slug.
	 *
	 * @var string
	 */
	public const SERVICE_SCHEMA_KEY = 'service_schema';

	/**
	 * App-config key for the customer schema id/slug.
	 *
	 * Customers are Nextcloud contacts but a denormalised mirror lives in the
	 * pipelinq register for query speed and to carry lifetime metrics (no-show
	 * count, lifetime value). Empty means the mirror lookup is skipped.
	 *
	 * @var string
	 */
	public const CUSTOMER_SCHEMA_KEY = 'contact_schema';

	/**
	 * Allowed status values (matches schema enum in 45-appointment-booking.json).
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = [
		'pending-deposit',
		'confirmed',
		'completed',
		'no-show',
		'cancelled-by-customer',
		'cancelled-by-business',
		'rescheduled',
	];

	/**
	 * Booking sources mirrored from the Booking schema enum.
	 *
	 * @var array<int, string>
	 */
	public const SOURCES = ['portal', 'admin', 'phone', 'walk-in', 'import'];

	/**
	 * Sentinel used in `changedBy` when no user session is available (cron, CLI).
	 *
	 * @var string
	 */
	public const ACTOR_SYSTEM = 'system';

	/**
	 * Optional payment seam (member 08).
	 *
	 * Implementations expose `chargeNoShowFee(string $bookingId, float $amount): void`
	 * and `chargeCancellationFee(string $bookingId, float $amount): void`. When
	 * unset the booking still transitions; the fee is queued in statusHistory.
	 *
	 * @var object|null
	 */
	private ?object $paymentProvider = null;

	/**
	 * Optional email seam (member 07).
	 *
	 * Implementations expose `sendConfirmation(string $bookingId): void`.
	 *
	 * @var object|null
	 */
	private ?object $emailProvider = null;

	/**
	 * Optional calendar seam (member 10).
	 *
	 * Implementations expose `pushBookingEvent(string $bookingId): void`. Called
	 * after every transition into `confirmed` (create-as-confirmed, deposit
	 * cleared confirm, reschedule). When unset the calendar mirror is skipped
	 * silently — the booking still transitions and persists.
	 *
	 * @var object|null
	 */
	private ?object $calendarProvider = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param IUserSession $userSession The current user session (ADR-005).
	 * @param AvailabilityService $availabilityService Member 02 — invalidated on every write.
	 * @param EligibilityService $eligibilityService Member 03 — skill-eligible resource filter.
	 * @param LoggerInterface $logger The logger.
	 * @param IJobList $jobList The background-job list (member 09 rebalance is deferred to it).
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IUserSession $userSession,
		private AvailabilityService $availabilityService,
		private EligibilityService $eligibilityService,
		private LoggerInterface $logger,
		private IJobList $jobList,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Inject a payment provider seam (member 08).
	 *
	 * @param object|null $provider Provider exposing `chargeNoShowFee`/`chargeCancellationFee`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function setPaymentProvider(?object $provider): void {
		$this->paymentProvider = $provider;
	}//end setPaymentProvider()

	/**
	 * Inject an email provider seam (member 07).
	 *
	 * @param object|null $provider Provider exposing `sendConfirmation(string)`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function setEmailProvider(?object $provider): void {
		$this->emailProvider = $provider;
	}//end setEmailProvider()

	/**
	 * Inject a calendar provider seam (member 10).
	 *
	 * @param object|null $provider Provider exposing `pushBookingEvent(string)`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function setCalendarProvider(?object $provider): void {
		$this->calendarProvider = $provider;
	}//end setCalendarProvider()

	/**
	 * Create a new Booking.
	 *
	 * Validates the customer + service references, normalises the source enum,
	 * snapshots the deposit amount from the Service, picks the initial status
	 * (pending-deposit when the Service requires a deposit, otherwise confirmed)
	 * and appends the first statusHistory entry. The new Booking UUID is
	 * returned to the caller (portal controller or admin UI).
	 *
	 * @param array<string, mixed> $data Booking payload (customerId, serviceId, startAt, endAt, resourceAssignments, notes).
	 * @param string $source One of {@see self::SOURCES}.
	 *
	 * @return string The new Booking UUID.
	 *
	 * @throws InvalidArgumentException If validation fails.
	 * @throws RuntimeException If OpenRegister is unavailable.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function createBooking(array $data, string $source): string {
		$fields = $this->requiredBookingFields(data: $data);
		$draft = array_merge($data, $fields, ['source' => $this->normaliseSource(source: $source)]);

		$payload = $this->newBookingPayload(draft: $draft, service: $this->loadService(serviceId: $fields['serviceId']));
		$uuid = $this->saveNewBooking(payload: $payload, failure: 'Booking save returned no id');

		$this->invalidateAvailability(payload: $payload);

		if ($payload['status'] === 'confirmed') {
			$this->dispatchConfirmationEmail(bookingId: $uuid);
			$this->pushCalendarEvent(bookingId: $uuid);
		}

		return $uuid;
	}//end createBooking()

	/**
	 * The trimmed required fields of a new booking, refused unless all are
	 * present and form a valid time window.
	 *
	 * @param array<string, mixed> $data The booking request.
	 *
	 * @return array{customerId: string, serviceId: string, startAt: string, endAt: string}
	 *
	 * @throws InvalidArgumentException If a field is missing or the window is invalid.
	 */
	private function requiredBookingFields(array $data): array {
		$fields = [];
		foreach (['customerId', 'serviceId', 'startAt', 'endAt'] as $key) {
			$fields[$key] = trim((string)($data[$key] ?? ''));
		}

		if (in_array('', $fields, true) === true) {
			throw new InvalidArgumentException('customerId, serviceId, startAt and endAt are required');
		}

		$this->assertBookingWindow(startAt: $fields['startAt'], endAt: $fields['endAt']);

		return $fields;
	}//end requiredBookingFields()

	/**
	 * Refuse a booking window that is not two ISO-8601 moments in order.
	 *
	 * @param string $startAt The start.
	 * @param string $endAt   The end.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the window is invalid.
	 */
	private function assertBookingWindow(string $startAt, string $endAt): void {
		if ($this->isValidIso(value: $startAt) === false || $this->isValidIso(value: $endAt) === false) {
			throw new InvalidArgumentException('startAt and endAt must be ISO-8601 timestamps');
		}

		if (strtotime($startAt) >= strtotime($endAt)) {
			throw new InvalidArgumentException('startAt must be earlier than endAt');
		}
	}//end assertBookingWindow()

	/**
	 * The payload of a new booking: its slot, initial status and history,
	 * notes, source and the deposit snapshotted from the Service.
	 *
	 * @param array<string, mixed> $draft   The request with its trimmed fields and normalised source.
	 * @param array<string, mixed> $service The booked Service.
	 *
	 * @return array<string, mixed>
	 */
	private function newBookingPayload(array $draft, array $service): array {
		$status = $this->initialStatus(service: $service);

		$payload = $this->bookingSlot(draft: $draft);
		$payload['status'] = $status;
		$payload['statusHistory'] = $this->creationHistory(status: $status, source: $draft['source']);
		$payload['notes'] = (string)($draft['notes'] ?? '');
		$payload['internalNotes'] = (string)($draft['internalNotes'] ?? '');
		$payload['source'] = $draft['source'];
		$payload['depositAmount'] = max(0.0, (float)($service['depositAmount'] ?? 0.0));

		return $payload;
	}//end newBookingPayload()

	/**
	 * Who, what, with which resources and when a new booking is for.
	 *
	 * @param array<string, mixed> $draft The request with its trimmed fields.
	 *
	 * @return array<string, mixed>
	 */
	private function bookingSlot(array $draft): array {
		return [
			'customerId' => $draft['customerId'],
			'serviceId' => $draft['serviceId'],
			'resourceAssignments' => $this->normaliseAssignments(value: ($draft['resourceAssignments'] ?? [])),
			'startAt' => $draft['startAt'],
			'endAt' => $draft['endAt'],
		];
	}//end bookingSlot()

	/**
	 * The status a new booking starts in: pending-deposit when the Service
	 * requires a positive deposit, otherwise confirmed.
	 *
	 * @param array<string, mixed> $service The booked Service.
	 *
	 * @return string
	 */
	private function initialStatus(array $service): string {
		if ((bool)($service['requiresDeposit'] ?? false) === true && (float)($service['depositAmount'] ?? 0.0) > 0.0) {
			return 'pending-deposit';
		}

		return 'confirmed';
	}//end initialStatus()

	/**
	 * The first statusHistory entry of a new booking.
	 *
	 * @param string $status The initial status.
	 * @param string $source The normalised source.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function creationHistory(string $status, string $source): array {
		return $this->appendHistory(
			history: [],
			status: $status,
			changedAt: $this->nowIso(),
			reason: sprintf('Booking created via %s', $source)
		);
	}//end creationHistory()

	/**
	 * Save a new booking and answer its id.
	 *
	 * @param array<string, mixed> $payload The booking payload.
	 * @param string               $failure The message when the save answers no id.
	 *
	 * @return string The new Booking UUID.
	 *
	 * @throws RuntimeException When the save answers no id.
	 */
	private function saveNewBooking(array $payload, string $failure): string {
		$uuid = $this->idOf(object: $this->insertBooking(payload: $payload));
		if ($uuid === '') {
			throw new RuntimeException($failure);
		}

		return $uuid;
	}//end saveNewBooking()

	/**
	 * Compute available slots for a service on a date.
	 *
	 * Resolves the Service's required resource types and durations, then asks
	 * the AvailabilityService for each candidate resource's free slots and
	 * merges them. Eligibility (skills, member 03) is consulted when its seam
	 * has been wired into the AvailabilityService via {@see filterByEligibility}.
	 *
	 * @param string $serviceId Service UUID/slug.
	 * @param string $date ISO date `YYYY-MM-DD`.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int, resourceId: string}>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function getAvailableSlots(string $serviceId, string $date): array {
		return $this->getPartySlots(serviceId: $serviceId, party: ['date' => $date, 'persons' => 1]);
	}//end getAvailableSlots()

	/**
	 * Compute available slots for a party of one or more persons.
	 *
	 * The slot grows per extra person; a party above the service's maximum is refused.
	 *
	 * @param string                            $serviceId Service UUID/slug.
	 * @param array{date: string, persons: int} $party     The ISO date `YYYY-MM-DD` and how many persons come.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int, resourceId: string}>
	 *
	 * @throws \InvalidArgumentException When more persons come than the service allows.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function getPartySlots(string $serviceId, array $party): array {
		$date = $party['date'];
		if ($serviceId === '' || $this->isValidDate(value: $date) === false) {
			return [];
		}

		$service = $this->onlineService(serviceId: $serviceId, date: $date);
		if ($service === null || (int)($service['durationMinutes'] ?? 0) <= 0) {
			return [];
		}

		$service['durationMinutes'] = (new PartySlotDuration())->minutes(service: $service, persons: $party['persons']);

		return $this->slotsForResources(service: $service, date: $date);
	}//end getPartySlots()

	/**
	 * The Service, when it exists and is offered online.
	 *
	 * @param string $serviceId Service UUID/slug.
	 * @param string $date      ISO date, for the log line.
	 *
	 * @return array<string, mixed>|null The Service, or null when it has no public availability.
	 */
	private function onlineService(string $serviceId, string $date): ?array {
		try {
			$service = $this->loadService(serviceId: $serviceId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: service lookup failed in getAvailableSlots',
				['service' => $serviceId, 'date' => $date]
			);
			return null;
		}

		// A service that is not offered online has no public availability to
		// report. The portal's `services()` list already filters on
		// `bookableOnline: true`, and `createBookingFromPortal()` refuses a
		// service without it -- but this path did neither, so an anonymous
		// caller who supplied any serviceId could read the free/busy pattern
		// of a service the portal never offers. Same check its two siblings
		// make, applied here.
		if (($service['bookableOnline'] ?? false) !== true) {
			return null;
		}

		return $service;
	}//end onlineService()

	/**
	 * The free slots of every candidate resource for a Service on a date.
	 *
	 * @param array<string, mixed> $service The Service.
	 * @param string               $date    ISO date `YYYY-MM-DD`.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int, resourceId: string}>
	 */
	private function slotsForResources(array $service, string $date): array {
		$duration = (int)($service['durationMinutes'] ?? 0);
		$merged = [];
		foreach ($this->loadCandidateResources(service: $service) as $resourceId) {
			$slots = $this->availabilityService->computeAvailability(
				resourceId: $resourceId,
				date: $date,
				serviceDurationMinutes: $duration
			);
			$merged = array_merge($merged, $this->tagSlots(slots: $slots, resourceId: $resourceId));
		}

		return $merged;
	}//end slotsForResources()

	/**
	 * Tag a resource's slots with its id.
	 *
	 * @param array<int, array<string, mixed>> $slots      The resource's slots.
	 * @param string                           $resourceId The resource id.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int, resourceId: string}>
	 */
	private function tagSlots(array $slots, string $resourceId): array {
		$tagged = [];
		foreach ($slots as $slot) {
			$tagged[] = [
				'startTime' => $slot['startTime'],
				'endTime' => $slot['endTime'],
				'durationMinutes' => $slot['durationMinutes'],
				'resourceId' => $resourceId,
			];
		}

		return $tagged;
	}//end tagSlots()

	/**
	 * Confirm a pending-deposit booking.
	 *
	 * Sets `confirmationSentAt` (member 07 marks the seam) and appends a
	 * statusHistory entry. No-op when the booking is already confirmed.
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $reason Human-readable reason (e.g. "Deposit cleared").
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function confirmBooking(string $bookingId, string $reason): void {
		$booking = $this->loadBooking(bookingId: $bookingId);
		$current = (string)($booking['status'] ?? '');
		if ($current === 'confirmed') {
			return;
		}

		$this->assertTransitionAllowed(from: $current, to: 'confirmed');

		$nowIso = $this->nowIso();
		$booking['status'] = 'confirmed';
		$booking['statusHistory'] = $this->appendHistory(
			history: ($booking['statusHistory'] ?? []),
			status: 'confirmed',
			changedAt: $nowIso,
			reason: $reason
		);
		$booking['confirmationSentAt'] = $nowIso;

		$this->saveBooking(payload: $this->stripSelf(payload: $booking), uuid: $bookingId);
		$this->invalidateAvailability(payload: $booking);
		$this->dispatchConfirmationEmail(bookingId: $bookingId);
		$this->pushCalendarEvent(bookingId: $bookingId);
	}//end confirmBooking()

	/**
	 * Reschedule a booking to a new start time.
	 *
	 * Creates a new Booking carrying the original's customer + service +
	 * resource assignments (shifted by the delta) with `previousBookingId`
	 * pointing at the original; the original is transitioned to `rescheduled`.
	 * The new Booking starts in `confirmed` status (deposit considered paid on
	 * the original) and the old slot is freed via AvailabilityCache invalidation.
	 *
	 * @param string $bookingId Original Booking UUID.
	 * @param string $newStartAt New ISO-8601 start timestamp.
	 *
	 * @return string The new Booking UUID.
	 *
	 * @throws InvalidArgumentException If validation fails.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function rescheduleBooking(string $bookingId, string $newStartAt): string {
		if ($this->isValidIso(value: $newStartAt) === false) {
			throw new InvalidArgumentException('newStartAt must be an ISO-8601 timestamp');
		}

		$move = $this->planReschedule(bookingId: $bookingId, newStartAt: $newStartAt);
		$newPayload = $this->rescheduledPayload(move: $move);
		$newUuid = $this->saveNewBooking(payload: $newPayload, failure: 'Reschedule save returned no id');

		// Transition the original to `rescheduled` (terminal branch).
		$original = $this->markRescheduled(move: $move, newUuid: $newUuid);

		// Free the old slot AND warm-bust the new slot.
		$this->invalidateAvailability(payload: $original);
		$this->invalidateAvailability(payload: $newPayload);

		// Move the calendar mirror to the new booking (the provider drops any
		// existing leaf events linked to the original UUID and creates fresh
		// VEVENTs tied to the new booking — guaranteeing reschedule = move).
		$this->pushCalendarEvent(bookingId: $newUuid);

		return $newUuid;
	}//end rescheduleBooking()

	/**
	 * Load the original booking and work out how far it moves.
	 *
	 * @param string $bookingId  Original Booking UUID.
	 * @param string $newStartAt New ISO-8601 start timestamp.
	 *
	 * @return BookingReschedule
	 *
	 * @throws InvalidArgumentException If the original may not move, has no window, or does not move.
	 */
	private function planReschedule(string $bookingId, string $newStartAt): BookingReschedule {
		$original = $this->loadBooking(bookingId: $bookingId);
		$this->assertTransitionAllowed(from: (string)($original['status'] ?? ''), to: 'rescheduled');

		return new BookingReschedule(
			bookingId: $bookingId,
			original: $original,
			newStartAt: $newStartAt,
			deltaSeconds: $this->rescheduleDelta(original: $original, newStartAt: $newStartAt),
			changedAt: $this->nowIso()
		);
	}//end planReschedule()

	/**
	 * How many seconds a booking moves to start at a new moment.
	 *
	 * @param array<string, mixed> $original   The original booking.
	 * @param string               $newStartAt New ISO-8601 start timestamp.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException If the original has no window or would not move.
	 */
	private function rescheduleDelta(array $original, string $newStartAt): int {
		$originalStart = (string)($original['startAt'] ?? '');
		if ($originalStart === '' || (string)($original['endAt'] ?? '') === '') {
			throw new InvalidArgumentException('original booking is missing startAt/endAt');
		}

		$deltaSeconds = (strtotime($newStartAt) - strtotime($originalStart));
		if ($deltaSeconds === 0) {
			throw new InvalidArgumentException('newStartAt must differ from current startAt');
		}

		return $deltaSeconds;
	}//end rescheduleDelta()

	/**
	 * The payload of the booking a reschedule creates.
	 *
	 * @param BookingReschedule $move The reschedule.
	 *
	 * @return array<string, mixed>
	 */
	private function rescheduledPayload(BookingReschedule $move): array {
		$original = $move->original;

		$payload = $this->rescheduledSlot(move: $move);
		$payload['status'] = 'confirmed';
		$payload['statusHistory'] = $this->rescheduledHistory(move: $move);
		$payload['notes'] = (string)($original['notes'] ?? '');
		$payload['internalNotes'] = (string)($original['internalNotes'] ?? '');
		$payload['source'] = (string)($original['source'] ?? 'portal');
		$payload['depositAmount'] = (float)($original['depositAmount'] ?? 0.0);
		$payload['previousBookingId'] = $move->bookingId;

		return $payload;
	}//end rescheduledPayload()

	/**
	 * The first statusHistory entry of the booking a reschedule creates.
	 *
	 * @param BookingReschedule $move The reschedule.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function rescheduledHistory(BookingReschedule $move): array {
		return $this->appendHistory(
			history: [],
			status: 'confirmed',
			changedAt: $move->changedAt,
			reason: sprintf('Rescheduled from %s', $move->bookingId)
		);
	}//end rescheduledHistory()

	/**
	 * The original's customer, Service and resources, moved to the new start.
	 *
	 * @param BookingReschedule $move The reschedule.
	 *
	 * @return array<string, mixed>
	 */
	private function rescheduledSlot(BookingReschedule $move): array {
		$original = $move->original;

		return [
			'customerId' => (string)($original['customerId'] ?? ''),
			'serviceId' => (string)($original['serviceId'] ?? ''),
			'resourceAssignments' => $this->shiftedAssignments(move: $move),
			'startAt' => $move->newStartAt,
			'endAt' => $this->shiftIso(iso: (string)($original['endAt'] ?? ''), seconds: $move->deltaSeconds),
		];
	}//end rescheduledSlot()

	/**
	 * The original's resource assignments, shifted by the move.
	 *
	 * @param BookingReschedule $move The reschedule.
	 *
	 * @return array<int, array{stepIndex: int, resourceId: string, startAt: string, endAt: string}>
	 */
	private function shiftedAssignments(BookingReschedule $move): array {
		$shifted = [];
		foreach (($move->original['resourceAssignments'] ?? []) as $assignment) {
			if (is_array($assignment) === false) {
				continue;
			}

			$shifted[] = [
				'stepIndex' => (int)($assignment['stepIndex'] ?? 0),
				'resourceId' => (string)($assignment['resourceId'] ?? ''),
				'startAt' => $this->shiftIso(iso: (string)($assignment['startAt'] ?? ''), seconds: $move->deltaSeconds),
				'endAt' => $this->shiftIso(iso: (string)($assignment['endAt'] ?? ''), seconds: $move->deltaSeconds),
			];
		}

		return $shifted;
	}//end shiftedAssignments()

	/**
	 * Transition the original booking to `rescheduled` and save it.
	 *
	 * @param BookingReschedule $move    The reschedule.
	 * @param string            $newUuid The booking that replaces it.
	 *
	 * @return array<string, mixed> The original as transitioned.
	 */
	private function markRescheduled(BookingReschedule $move, string $newUuid): array {
		$original = $move->original;
		$original['status'] = 'rescheduled';
		$original['statusHistory'] = $this->appendHistory(
			history: ($original['statusHistory'] ?? []),
			status: 'rescheduled',
			changedAt: $move->changedAt,
			reason: sprintf('Rescheduled to booking %s', $newUuid)
		);
		$this->saveBooking(payload: $this->stripSelf(payload: $original), uuid: $move->bookingId);

		return $original;
	}//end markRescheduled()

	/**
	 * Cancel a booking with policy enforcement.
	 *
	 * The policy is read from the linked Service: `free` never charges,
	 * `always-charge` charges within the cancellation window, `charge-deposit`
	 * forfeits the deposit when cancelled inside the window. Staff cancellations
	 * (cancelledBy != customerId) ALWAYS skip the charge (REQ-APT-009 scenario 3).
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $reason Customer-supplied reason (echoed into statusHistory).
	 * @param string $cancelledBy Identifier of the actor cancelling (customer id, user id, or 'system').
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function cancelBooking(string $bookingId, string $reason, string $cancelledBy): void {
		$booking = $this->loadBooking(bookingId: $bookingId);

		$isCustomerCancel = ($cancelledBy === (string)($booking['customerId'] ?? ''));
		$targetStatus = $this->cancelStatus(isCustomerCancel: $isCustomerCancel);
		$this->assertTransitionAllowed(from: (string)($booking['status'] ?? ''), to: $targetStatus);

		$service = $this->loadServiceQuiet(serviceId: (string)($booking['serviceId'] ?? ''));
		$shouldCharge = $this->shouldChargeCancellation(booking: $booking, service: $service, isCustomerCancel: $isCustomerCancel);
		$chargeAmount = $this->cancellationChargeAmount(booking: $booking, service: $service);

		$booking = $this->cancelled(booking: $booking, cancel: ['status' => $targetStatus, 'reason' => $reason, 'by' => $cancelledBy]);
		$this->saveBooking(payload: $this->stripSelf(payload: $booking), uuid: $bookingId);
		$this->invalidateAvailability(payload: $booking);

		if ($shouldCharge === true && $chargeAmount > 0.0) {
			$this->chargeCancellationFee(bookingId: $bookingId, amount: $chargeAmount);
		}
	}//end cancelBooking()

	/**
	 * The cancelled status: by the customer when they cancel themselves, else by the business.
	 *
	 * @param bool $isCustomerCancel Whether the customer cancels.
	 *
	 * @return string
	 */
	private function cancelStatus(bool $isCustomerCancel): string {
		if ($isCustomerCancel === true) {
			return 'cancelled-by-customer';
		}

		return 'cancelled-by-business';
	}//end cancelStatus()

	/**
	 * The booking marked cancelled: status, reason, moment, actor and a history entry.
	 *
	 * @param array<string, mixed>                              $booking The stored booking.
	 * @param array{status: string, reason: string, by: string} $cancel  The cancellation.
	 *
	 * @return array<string, mixed>
	 */
	private function cancelled(array $booking, array $cancel): array {
		$nowIso = $this->nowIso();
		$reason = $this->truncate(value: $cancel['reason'], max: 1000);

		$booking['status'] = $cancel['status'];
		$booking['cancellationReason'] = $reason;
		$booking['cancelledAt'] = $nowIso;
		$booking['cancelledBy'] = $this->cancelActor(cancelledBy: $cancel['by']);
		$booking['statusHistory'] = $this->appendHistory(
			history: ($booking['statusHistory'] ?? []),
			status: $cancel['status'],
			changedAt: $nowIso,
			reason: $reason
		);

		return $booking;
	}//end cancelled()

	/**
	 * Who cancelled: the given actor, or the system when none is given.
	 *
	 * @param string $cancelledBy The cancelling user id, possibly empty.
	 *
	 * @return string
	 */
	private function cancelActor(string $cancelledBy): string {
		if ($cancelledBy === '') {
			return self::ACTOR_SYSTEM;
		}

		return $cancelledBy;
	}//end cancelActor()

	/**
	 * Mark a booking as a no-show.
	 *
	 * Increments the customer's lifetime no-show count and (when wired) queues
	 * the no-show fee through the payment seam — but the fee is OPTIONAL: when
	 * the customer has no payment method on file the no-show is still recorded
	 * (REQ-APT-011 scenario 2).
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $staffUserId Staff user UID (echoed into statusHistory).
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function markNoShow(string $bookingId, string $staffUserId): void {
		$booking = $this->loadBooking(bookingId: $bookingId);
		$current = (string)($booking['status'] ?? '');

		$this->assertTransitionAllowed(from: $current, to: 'no-show');

		$nowIso = $this->nowIso();
		$actor = $staffUserId;
		if ($actor === '') {
			$actor = $this->actorUid();
		}

		$booking['status'] = 'no-show';
		$booking['statusHistory'] = $this->appendHistoryWithActor(
			history: ($booking['statusHistory'] ?? []),
			entry: ['status' => 'no-show', 'changedAt' => $nowIso, 'changedBy' => $actor, 'reason' => 'No-show marked by staff']
		);

		$this->saveBooking(payload: $this->stripSelf(payload: $booking), uuid: $bookingId);
		$this->invalidateAvailability(payload: $booking);

		$this->incrementCustomerNoShowCount(customerId: (string)($booking['customerId'] ?? ''));

		$service = $this->loadServiceQuiet(serviceId: (string)($booking['serviceId'] ?? ''));
		$fee = (float)($service['noShowFee'] ?? 0.0);
		if ($fee > 0.0) {
			$this->chargeNoShowFee(bookingId: $bookingId, amount: $fee);
		}
	}//end markNoShow()

	/**
	 * Mark a confirmed booking as completed.
	 *
	 * @param string $bookingId Booking UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the booking cannot be transitioned.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function completeBooking(string $bookingId): void {
		$booking = $this->loadBooking(bookingId: $bookingId);
		$current = (string)($booking['status'] ?? '');

		$this->assertTransitionAllowed(from: $current, to: 'completed');

		$nowIso = $this->nowIso();
		$booking['status'] = 'completed';
		$booking['statusHistory'] = $this->appendHistory(
			history: ($booking['statusHistory'] ?? []),
			status: 'completed',
			changedAt: $nowIso,
			reason: 'Service completed'
		);

		$this->saveBooking(payload: $this->stripSelf(payload: $booking), uuid: $bookingId);
		$this->invalidateAvailability(payload: $booking);
		$this->rebalanceWalkInQueue();
	}//end completeBooking()

	/**
	 * Schedule the walk-in queue rebalance (member 09).
	 *
	 * The rebalance recomputes ETAs for every waiting walk-in ticket so the
	 * queue panel reflects the freshly freed slot. It is DEFERRED to
	 * {@see WalkInQueueRebalanceJob}, which is what
	 * `openspec/specs/appointment-booking/spec.md` ("Queue rebalances as
	 * appointments complete") requires: *the WalkInQueueRebalanceJob MUST
	 * recalculate `estimatedReadyAt` for all waiting tickets*.
	 *
	 * It used to call `WalkInQueueService::rebalance()` inline. That walked up
	 * to `WalkInQueueService::QUEUE_PAGE_SIZE` (200) waiting tickets and did an
	 * availability computation plus a `saveObject()` for EACH — up to 200
	 * object writes inside the HTTP request that completes one booking, with
	 * every error swallowed. Request latency scaled with queue depth and a
	 * total failure of the rebalance was invisible to the caller. That is the
	 * openregister#2420 family: a synchronous write fan-out on a request path.
	 *
	 * `IJobList::add()` is idempotent for an identical (class, argument) pair,
	 * so N completions in one cron window collapse to ONE queued rebalance —
	 * which is also strictly more correct, since the rebalance is a whole-queue
	 * recomputation and running it once after the last completion produces the
	 * same ETAs as running it after each.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	private function rebalanceWalkInQueue(): void {
		try {
			$this->jobList->add(WalkInQueueRebalanceJob::class);
		} catch (\Throwable $e) {
			// Enqueueing is best-effort: the booking completion has already
			// been persisted and must not be rolled back because the ETA
			// refresh could not be scheduled.
			$this->logger->warning(
				'Pipelinq: could not schedule the walk-in queue rebalance',
				['exception' => $e->getMessage()]
			);
		}
	}//end rebalanceWalkInQueue()

	/**
	 * Assert that a status transition is permitted by the state machine.
	 *
	 * @param string $from Current status.
	 * @param string $to Target status.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the transition is rejected.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function assertTransitionAllowed(string $from, string $to): void {
		$allowed = self::allowedTransitions();
		if (isset($allowed[$from]) === false) {
			throw new InvalidArgumentException(
				sprintf('Unknown source status: %s', $from)
			);
		}

		if (in_array($to, $allowed[$from], true) === false) {
			throw new InvalidArgumentException(
				sprintf('Invalid status transition: %s -> %s', $from, $to)
			);
		}
	}//end assertTransitionAllowed()

	/**
	 * The state-machine adjacency map.
	 *
	 * Derived from the Booking schema's `x-openregister-lifecycle` declaration
	 * (ADR-031) — the single source of truth that OpenRegister's
	 * LifecycleValidationListener also enforces on save. `fullAdjacencyFor()` seeds
	 * a key for every declared state, so terminal states (completed / no-show /
	 * cancelled-* / rescheduled) appear with an empty target list — preserving the
	 * "Unknown source status" vs "Invalid status transition" distinction in
	 * {@see assertTransitionAllowed()}. Falls back to the mirrored constant only
	 * when the declaration is unreadable, so a broken register file never regresses.
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 * @spec openspec/specs/openregister-integration/spec.md
	 */
	public static function allowedTransitions(): array {
		$graph = (new SchemaLifecycleGraph())->fullAdjacencyFor(schemaSlug: self::BOOKING_SCHEMA_SLUG);
		if ($graph === []) {
			return self::FALLBACK_TRANSITIONS;
		}

		return $graph;
	}//end allowedTransitions()

	/**
	 * Fallback state-machine adjacency map used only when the schema declaration
	 * is unreadable. The canonical source of truth is the Booking schema's
	 * `x-openregister-lifecycle` annotation (ADR-031); this constant must mirror it.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const FALLBACK_TRANSITIONS = [
		'pending-deposit' => [
			'confirmed',
			'cancelled-by-customer',
			'cancelled-by-business',
			'rescheduled',
		],
		'confirmed' => [
			'completed',
			'no-show',
			'cancelled-by-customer',
			'cancelled-by-business',
			'rescheduled',
		],
		'completed' => [],
		'no-show' => [],
		'cancelled-by-customer' => [],
		'cancelled-by-business' => [],
		'rescheduled' => [],
	];

	/**
	 * Decide whether a cancellation triggers a charge.
	 *
	 * Free policy: never charges. Always-charge: charges within the window.
	 * Charge-deposit: forfeits the deposit within the window. Staff cancellations
	 * always skip the charge (REQ-APT-009 scenario 3).
	 *
	 * @param array<string, mixed> $booking Booking entity.
	 * @param array<string, mixed>|null $service Service entity (null when unresolved).
	 * @param bool $isCustomerCancel True when the customer (not staff) cancelled.
	 *
	 * @return bool
	 */
	private function shouldChargeCancellation(array $booking, ?array $service, bool $isCustomerCancel): bool {
		if ($isCustomerCancel === false || $service === null) {
			return false;
		}

		$policy = (string)($service['cancellationPolicy'] ?? 'free');
		if ($policy === 'free') {
			return false;
		}

		$windowHours = (int)($service['cancellationHoursBefore'] ?? 24);
		$startAt = (string)($booking['startAt'] ?? '');
		if ($startAt === '') {
			return false;
		}

		$secondsUntilStart = (strtotime($startAt) - strtotime($this->nowIso()));
		$windowSeconds = ($windowHours * 3600);
		return ($secondsUntilStart < $windowSeconds);
	}//end shouldChargeCancellation()

	/**
	 * Resolve the cancellation charge amount.
	 *
	 * For `charge-deposit` it is the booking's snapshot depositAmount;
	 * for `always-charge` it is the service price; otherwise zero.
	 *
	 * @param array<string, mixed> $booking Booking entity.
	 * @param array<string, mixed>|null $service Service entity (or null).
	 *
	 * @return float
	 */
	private function cancellationChargeAmount(array $booking, ?array $service): float {
		if ($service === null) {
			return 0.0;
		}

		$policy = (string)($service['cancellationPolicy'] ?? 'free');
		if ($policy === 'charge-deposit') {
			$deposit = (float)($booking['depositAmount'] ?? ($service['depositAmount'] ?? 0.0));
			return max(0.0, $deposit);
		}

		if ($policy === 'always-charge') {
			return max(0.0, (float)($service['price'] ?? 0.0));
		}

		return 0.0;
	}//end cancellationChargeAmount()

	/**
	 * Append a statusHistory entry signed with the current user UID.
	 *
	 * @param array<int, mixed> $history Existing history.
	 * @param string $status New status.
	 * @param string $changedAt ISO timestamp.
	 * @param string $reason Human-readable reason.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function appendHistory(array $history, string $status, string $changedAt, string $reason): array {
		return $this->appendHistoryWithActor(
			history: $history,
			entry: ['status' => $status, 'changedAt' => $changedAt, 'changedBy' => $this->actorUid(), 'reason' => $reason]
		);
	}//end appendHistory()

	/**
	 * Append a statusHistory entry with an explicit `changedBy`.
	 *
	 * @param array<int, mixed>     $history Existing history.
	 * @param array<string, string> $entry   The new entry: status, changedAt, changedBy (UID, customer id, or 'system') and reason.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function appendHistoryWithActor(array $history, array $entry): array {
		$entries = [];
		foreach ($history as $previous) {
			if (is_array($previous) === true) {
				$entries[] = [
					'status' => (string)($previous['status'] ?? ''),
					'changedAt' => (string)($previous['changedAt'] ?? ''),
					'changedBy' => (string)($previous['changedBy'] ?? ''),
					'reason' => (string)($previous['reason'] ?? ''),
				];
			}
		}

		$entries[] = $entry;
		return $entries;
	}//end appendHistoryWithActor()

	/**
	 * Current actor's Nextcloud UID, falling back to `system` for cron/CLI.
	 *
	 * ADR-005: the audit trail records the UID, never the display name.
	 *
	 * @return string
	 */
	private function actorUid(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::ACTOR_SYSTEM;
		}

		$uid = $user->getUID();
		if ($uid === '') {
			return self::ACTOR_SYSTEM;
		}

		return $uid;
	}//end actorUid()

	/**
	 * Load a Booking by id, throwing when not found.
	 *
	 * @param string $bookingId Booking UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException If empty.
	 * @throws RuntimeException If not found.
	 */
	private function loadBooking(string $bookingId): array {
		if ($bookingId === '') {
			throw new InvalidArgumentException('bookingId must be a non-empty string');
		}

		$register = $this->registerId();
		$schema = $this->schemaId(key: self::BOOKING_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('Booking register/schema not configured');
		}

		$data = $this->toArray(object: $this->findBooking(bookingId: $bookingId, register: $register, schema: $schema));
		if ($data === null) {
			throw new RuntimeException(sprintf('Booking %s not found', $bookingId));
		}

		return $data;
	}//end loadBooking()

	/**
	 * Find a booking object.
	 *
	 * @param string $bookingId Booking UUID.
	 * @param string $register The register id.
	 * @param string $schema The booking schema id.
	 *
	 * @return mixed The found object.
	 *
	 * @throws RuntimeException If the lookup fails.
	 */
	private function findBooking(string $bookingId, string $register, string $schema) {
		try {
			return $this->getObjectService()->find(
				id: $bookingId,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: booking load failed', ['booking' => $bookingId]);
			throw new RuntimeException('Booking lookup failed', 0, $e);
		}
	}//end findBooking()

	/**
	 * Load a Service by id (throwing).
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When empty.
	 * @throws RuntimeException When the service cannot be resolved.
	 */
	private function loadService(string $serviceId): array {
		$service = $this->loadServiceQuiet(serviceId: $serviceId);
		if ($service === null) {
			throw new RuntimeException(sprintf('Service %s not found', $serviceId));
		}

		return $service;
	}//end loadService()

	/**
	 * Load a Service by id without throwing.
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadServiceQuiet(string $serviceId): ?array {
		if ($serviceId === '') {
			return null;
		}

		return $this->findServiceObject(serviceId: $serviceId, failure: 'Pipelinq: service load failed');
	}//end loadServiceQuiet()

	/**
	 * Resolve candidate resource ids for a Service.
	 *
	 * Delegates to EligibilityService (member 03) for skill-aware filtering —
	 * the single source of truth per ADR-012 — and then narrows the result to
	 * resources whose `type` matches one of the Service's
	 * `requiredResourceTypes` (empty filter = no constraint), active status and
	 * `bookable: true`.
	 *
	 * @param array<string, mixed> $service Service entity.
	 *
	 * @return array<int, string>
	 */
	private function loadCandidateResources(array $service): array {
		$serviceId = $this->idOf(object: $service);
		if ($serviceId === '') {
			return [];
		}

		return $this->candidateIds(
			resources: $this->eligibleResources(serviceId: $serviceId),
			requiredTypes: $this->requiredResourceTypes(service: $service)
		);
	}//end loadCandidateResources()

	/**
	 * The ids of the eligible resources that may take the booking, in order.
	 *
	 * @param array<int|string, mixed> $resources     The eligible resources.
	 * @param array<int|string, mixed> $requiredTypes The required resource types.
	 *
	 * @return array<int, string>
	 */
	private function candidateIds(array $resources, array $requiredTypes): array {
		$candidates = [];
		foreach ($resources as $resource) {
			$id = $this->candidateId(resource: $resource, requiredTypes: $requiredTypes);
			if ($id !== '') {
				$candidates[] = $id;
			}
		}

		return $candidates;
	}//end candidateIds()

	/**
	 * The resources eligible for a Service; none when the lookup fails.
	 *
	 * @param string $serviceId The Service id.
	 *
	 * @return array<int|string, mixed>
	 */
	private function eligibleResources(string $serviceId): array {
		try {
			return $this->eligibilityService->getEligibleResources(serviceId: $serviceId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: eligibility lookup failed',
				['service' => $serviceId]
			);
			return [];
		}
	}//end eligibleResources()

	/**
	 * The resource types a Service requires; empty means any type.
	 *
	 * @param array<string, mixed> $service The Service.
	 *
	 * @return array<int|string, mixed>
	 */
	private function requiredResourceTypes(array $service): array {
		$requiredTypes = ($service['requiredResourceTypes'] ?? []);
		if (is_array($requiredTypes) === false) {
			return [];
		}

		return $requiredTypes;
	}//end requiredResourceTypes()

	/**
	 * The id of a resource that may take the booking, or '' when it may not.
	 *
	 * @param mixed                    $resource      An eligible resource.
	 * @param array<int|string, mixed> $requiredTypes The required resource types.
	 *
	 * @return string
	 */
	private function candidateId(mixed $resource, array $requiredTypes): string {
		if ($this->isOfferable(resource: $resource, requiredTypes: $requiredTypes) === false) {
			return '';
		}

		return $this->idOf(object: $resource);
	}//end candidateId()

	/**
	 * Whether a resource is bookable, active and of a required type.
	 *
	 * @param mixed                    $resource      An eligible resource.
	 * @param array<int|string, mixed> $requiredTypes The required resource types.
	 *
	 * @return bool
	 */
	private function isOfferable(mixed $resource, array $requiredTypes): bool {
		if (($resource['bookable'] ?? true) === false || (string)($resource['status'] ?? 'active') !== 'active') {
			return false;
		}

		return $requiredTypes === [] || in_array((string)($resource['type'] ?? ''), $requiredTypes, true) === true;
	}//end isOfferable()

	/**
	 * Increment the customer's lifetime no-show count.
	 *
	 * Best-effort: when the customer mirror schema is unconfigured or the
	 * lookup fails, the no-show is still recorded on the Booking — only the
	 * lifetime counter is skipped (REQ-APT-011 scenario 2 tolerance).
	 *
	 * @param string $customerId Customer UUID.
	 *
	 * @return void
	 */
	private function incrementCustomerNoShowCount(string $customerId): void {
		if ($customerId === '') {
			return;
		}

		$register = $this->registerId();
		$schema = $this->schemaId(key: self::CUSTOMER_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return;
		}

		$data = $this->loadCustomerData(customerId: $customerId, register: $register, schema: $schema);
		if ($data === null) {
			return;
		}

		$this->saveNoShow(data: $data, customerId: $customerId, register: $register, schema: $schema);
	}//end incrementCustomerNoShowCount()

	/**
	 * Load a customer's data for the no-show count.
	 *
	 * @param string $customerId Customer UUID.
	 * @param string $register The register id.
	 * @param string $schema The customer schema id.
	 *
	 * @return array<string, mixed>|null The data, or null when the load fails or finds nothing.
	 */
	private function loadCustomerData(string $customerId, string $register, string $schema): array|null {
		try {
			$customer = $this->getObjectService()->find(
				id: $customerId,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: customer load for no-show failed', ['customer' => $customerId]);
			return null;
		}

		return $this->toArray(object: $customer);
	}//end loadCustomerData()

	/**
	 * Raise a customer's no-show count by one and save it, logging a failure.
	 *
	 * @param array<string, mixed> $data The customer data.
	 * @param string $customerId Customer UUID.
	 * @param string $register The register id.
	 * @param string $schema The customer schema id.
	 *
	 * @return void
	 */
	private function saveNoShow(array $data, string $customerId, string $register, string $schema): void {
		$count = (int)($data['noShowCount'] ?? 0);
		$data['noShowCount'] = ($count + 1);

		try {
			$this->getObjectService()->saveObject(
				object: $this->stripSelf(payload: $data),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $customerId
				)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: customer no-show count save failed',
				['customer' => $customerId]
			);
		}
	}//end saveNoShow()

	/**
	 * Create a Booking and return the stored object.
	 *
	 * @param array<string, mixed> $payload Booking payload.
	 *
	 * @return array<string, mixed>|object
	 */
	private function insertBooking(array $payload): array|object {
		return $this->getObjectService()->saveObject(
			object: $payload,
			options: $this->bookingSaveOptions(uuid: null)
		);
	}//end insertBooking()

	/**
	 * Update an existing Booking.
	 *
	 * @param array<string, mixed> $payload Booking payload.
	 * @param string $uuid UUID of the Booking to update.
	 *
	 * @return void
	 */
	private function saveBooking(array $payload, string $uuid): void {
		$this->getObjectService()->saveObject(
			object: $payload,
			options: $this->bookingSaveOptions(uuid: $uuid)
		);
	}//end saveBooking()

	/**
	 * Build the save options that target the Booking register and schema.
	 *
	 * @param string|null $uuid UUID for updates, null to create.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @throws RuntimeException When the register or schema is not configured.
	 */
	private function bookingSaveOptions(?string $uuid): ObjectSaveOptions {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::BOOKING_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('Booking register/schema not configured');
		}

		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $register, schema: $schema),
			uuid: $uuid
		);
	}//end bookingSaveOptions()

	/**
	 * Invalidate AvailabilityCache rows for every resource the booking touches.
	 *
	 * The booking may span multiple resources (multiStep services); each
	 * assignment is invalidated by date. Errors are swallowed — the cache is
	 * a regenerable read-side optimisation.
	 *
	 * @param array<string, mixed> $payload Booking payload.
	 *
	 * @return void
	 */
	private function invalidateAvailability(array $payload): void {
		foreach ($this->invalidationTargets(payload: $payload) as [$resourceId, $date]) {
			$this->invalidateDay(resourceId: $resourceId, date: $date);
		}
	}//end invalidateAvailability()

	/**
	 * The distinct resource and day pairs a booking touches, in assignment order.
	 *
	 * @param array<string, mixed> $payload Booking payload.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private function invalidationTargets(array $payload): array {
		$assignments = ($payload['resourceAssignments'] ?? []);
		if (is_array($assignments) === false) {
			return [];
		}

		$targets = [];
		foreach ($assignments as $assignment) {
			$day = $this->assignmentDay(assignment: $assignment);
			if ($day !== null) {
				$targets[$day[0] . '|' . $day[1]] = $day;
			}
		}

		return $targets;
	}//end invalidationTargets()

	/**
	 * The resource and day of one assignment, or null when it has neither.
	 *
	 * @param mixed $assignment A resource assignment.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function assignmentDay(mixed $assignment): ?array {
		if (is_array($assignment) === false) {
			return null;
		}

		$resourceId = (string)($assignment['resourceId'] ?? '');
		$startAt = (string)($assignment['startAt'] ?? '');
		if ($resourceId === '' || $startAt === '') {
			return null;
		}

		return [$resourceId, substr($startAt, 0, 10)];
	}//end assignmentDay()

	/**
	 * Invalidate one resource's cached availability for one day.
	 *
	 * Errors are swallowed: the cache is a regenerable read-side optimisation.
	 *
	 * @param string $resourceId The resource id.
	 * @param string $date       The day, `YYYY-MM-DD`.
	 *
	 * @return void
	 */
	private function invalidateDay(string $resourceId, string $date): void {
		try {
			$this->availabilityService->invalidateCache(resourceId: $resourceId, date: $date);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: availability invalidation failed',
				['resource' => $resourceId, 'date' => $date]
			);
		}
	}//end invalidateDay()

	/**
	 * Dispatch a confirmation email via the optional seam (member 07).
	 *
	 * @param string $bookingId Booking UUID.
	 *
	 * @return void
	 */
	private function dispatchConfirmationEmail(string $bookingId): void {
		if ($this->emailProvider === null) {
			return;
		}

		if (method_exists($this->emailProvider, 'sendConfirmation') === false) {
			return;
		}

		try {
			// @phpstan-ignore-next-line dynamic provider seam
			$this->emailProvider->sendConfirmation($bookingId);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: confirmation email seam failed', ['booking' => $bookingId]);
		}
	}//end dispatchConfirmationEmail()

	/**
	 * Push the confirmed Booking to the staff calendar via the leaf (member 10).
	 *
	 * Best-effort: a missing provider, a missing method, or a leaf failure is
	 * absorbed — the booking still persists and the customer still gets their
	 * confirmation. Only the calendar mirror is lost.
	 *
	 * @param string $bookingId Booking UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	private function pushCalendarEvent(string $bookingId): void {
		if ($this->calendarProvider === null) {
			return;
		}

		if (method_exists($this->calendarProvider, 'pushBookingEvent') === false) {
			return;
		}

		try {
			// @phpstan-ignore-next-line dynamic provider seam (member 10 leaf bridge).
			$this->calendarProvider->pushBookingEvent($bookingId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: calendar push seam failed',
				['booking' => $bookingId]
			);
		}
	}//end pushCalendarEvent()

	/**
	 * Queue the no-show fee through the payment seam (member 08).
	 *
	 * @param string $bookingId Booking UUID.
	 * @param float $amount Fee amount.
	 *
	 * @return void
	 */
	private function chargeNoShowFee(string $bookingId, float $amount): void {
		if ($this->paymentProvider === null) {
			return;
		}

		if (method_exists($this->paymentProvider, 'chargeNoShowFee') === false) {
			return;
		}

		try {
			// @phpstan-ignore-next-line dynamic provider seam
			$this->paymentProvider->chargeNoShowFee($bookingId, $amount);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: no-show fee charge failed',
				['booking' => $bookingId, 'amount' => $amount]
			);
		}
	}//end chargeNoShowFee()

	/**
	 * Queue a cancellation fee through the payment seam (member 08).
	 *
	 * @param string $bookingId Booking UUID.
	 * @param float $amount Fee amount.
	 *
	 * @return void
	 */
	private function chargeCancellationFee(string $bookingId, float $amount): void {
		if ($this->paymentProvider === null) {
			return;
		}

		if (method_exists($this->paymentProvider, 'chargeCancellationFee') === false) {
			return;
		}

		try {
			// @phpstan-ignore-next-line dynamic provider seam
			$this->paymentProvider->chargeCancellationFee($bookingId, $amount);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: cancellation fee charge failed',
				['booking' => $bookingId, 'amount' => $amount]
			);
		}
	}//end chargeCancellationFee()

	/**
	 * Normalise the resourceAssignments payload list.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function normaliseAssignments(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$out = [];
		foreach ($value as $assignment) {
			if (is_array($assignment) === false) {
				continue;
			}

			$out[] = [
				'stepIndex' => (int)($assignment['stepIndex'] ?? 0),
				'resourceId' => (string)($assignment['resourceId'] ?? ''),
				'startAt' => (string)($assignment['startAt'] ?? ''),
				'endAt' => (string)($assignment['endAt'] ?? ''),
			];
		}

		return $out;
	}//end normaliseAssignments()

	/**
	 * Normalise the booking source value against the allowed enum.
	 *
	 * @param string $source Raw source value.
	 *
	 * @return string
	 */
	private function normaliseSource(string $source): string {
		$lower = strtolower(trim($source));
		if (in_array($lower, self::SOURCES, true) === true) {
			return $lower;
		}

		return 'portal';
	}//end normaliseSource()

	/**
	 * True when the value is a parseable ISO-8601 datetime.
	 *
	 * @param string $value Candidate string.
	 *
	 * @return bool
	 */
	private function isValidIso(string $value): bool {
		if ($value === '') {
			return false;
		}

		$timestamp = strtotime($value);
		return ($timestamp !== false);
	}//end isValidIso()

	/**
	 * True when the value is a YYYY-MM-DD date.
	 *
	 * @param string $value Candidate.
	 *
	 * @return bool
	 */
	private function isValidDate(string $value): bool {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
			return false;
		}

		return ((bool)strtotime($value));
	}//end isValidDate()

	/**
	 * Shift an ISO timestamp by N seconds.
	 *
	 * @param string $iso Source timestamp.
	 * @param int $seconds Delta in seconds (positive or negative).
	 *
	 * @return string
	 */
	private function shiftIso(string $iso, int $seconds): string {
		if ($iso === '') {
			return '';
		}

		$timestamp = strtotime($iso);
		if ($timestamp === false) {
			return $iso;
		}

		$shifted = ($timestamp + $seconds);
		$dateTime = (new DateTimeImmutable('@' . $shifted))->setTimezone(new DateTimeZone('UTC'));
		return $dateTime->format('Y-m-d\TH:i:sP');
	}//end shiftIso()

	/**
	 * Now in ISO-8601 UTC.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end nowIso()
}//end class
