<?php

/**
 * Pipelinq WalkInQueueService.
 *
 * Walk-in queue management for the appointment-booking surface (member 09 of 12).
 * Owns WalkInTicket creation, the waiting -> called -> served / abandoned state
 * machine, ETA computation from the schedule gaps surfaced by AvailabilityService
 * (member 02), and the rebalance routine fired by the WalkInQueueRebalanceJob
 * after a Booking completes (member 04 event).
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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WalkInQueueServiceInterface;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCA\Pipelinq\Util\AppointmentServiceLookup;
use OCA\Pipelinq\Service\Support\ByteTruncate;
use OCA\Pipelinq\Util\ConfiguredRegisterId;
use OCA\Pipelinq\Util\EntityIdOf;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Service\Support\WithoutSelf;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * WalkInQueueService — walk-in ticket lifecycle and queue rebalance.
 *
 * Ticket state machine:
 *   waiting -> called -> served
 *   waiting -> abandoned
 *   called  -> abandoned
 *   served / abandoned are terminal.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyMethods)           small single-purpose
 *  methods (ticket CRUD/state-machine + ETA computation + candidate filtering
 *  + accessors); each is individually under the complexity threshold.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) owns the full walk-in
 *  ticket lifecycle (create/call/serve/abandon), ETA computation, and
 *  rebalance in one cohesive service; splitting would scatter one
 *  transactional concern.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class WalkInQueueService implements WalkInQueueServiceInterface {
	use EntityIdOf;
	use NullablePayloadToArray;
	use ConfiguredRegisterId;
	use AppointmentServiceLookup;
	use InjectedObjectService;
	use ByteTruncate;
	use WithoutSelf;

	/**
	 * App-config key for the WalkInTicket schema id/slug.
	 *
	 * @var string
	 */
	public const TICKET_SCHEMA_KEY = 'walkInTicket_schema';

	/**
	 * App-config key for the Service schema id/slug.
	 *
	 * @var string
	 */
	public const SERVICE_SCHEMA_KEY = 'service_schema';

	/**
	 * Allowed statuses (matches walkInTicket schema enum).
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = [
		'waiting',
		'called',
		'served',
		'abandoned',
	];

	/**
	 * Schema slug whose `x-openregister-lifecycle` declares the ticket status graph.
	 *
	 * @var string
	 */
	private const TICKET_SCHEMA_SLUG = 'walkInTicket';

	/**
	 * Fallback ticket state-machine adjacency map, used only when the schema
	 * declaration is unreadable. The canonical source of truth is the walkInTicket
	 * schema's `x-openregister-lifecycle` annotation (ADR-031), which OpenRegister's
	 * LifecycleValidationListener also enforces on save. This constant must mirror it.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const FALLBACK_TRANSITIONS = [
		'waiting' => ['called', 'abandoned'],
		'called' => ['served', 'abandoned'],
		'served' => [],
		'abandoned' => [],
	];

	/**
	 * Maximum number of waiting tickets the rebalance / list operations read.
	 *
	 * @var int
	 */
	public const QUEUE_PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param AvailabilityService $availabilityService Member 02 — ETA computation source.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private AvailabilityService $availabilityService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Create a new WalkInTicket.
	 *
	 * The ticket starts in `waiting` with `arrivedAt: now` (UTC ISO-8601) and
	 * `estimatedReadyAt` derived from the earliest free slot returned by
	 * AvailabilityService for the requested service (when serviceId is provided
	 * and the service resolves). When no service is provided or no schedule is
	 * configured, `estimatedReadyAt` is left unset.
	 *
	 * @param array<string, mixed> $data Ticket payload (displayName, customerId,
	 *                                   phone, serviceId).
	 *
	 * @return string The new WalkInTicket UUID.
	 *
	 * @throws InvalidArgumentException If displayName is missing.
	 * @throws RuntimeException If OpenRegister is unavailable.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 *
	 * @orphaned-write-capability exclude no UI yet — the walk-in operator view is
	 * openspec change walk-in-queue-page (a manifest page that reads and writes
	 * walkInTicket objects directly against OpenRegister, ADR-022), so this
	 * wrapper has no caller by design rather than by omission. callNext, callTicket,
	 * serveTicket and abandonTicket are equally caller-less; only rebalance()
	 * is live. Deleting the five wrappers is the agreed remedy and means
	 * deleting their unit tests too, which is not a change to make on a gate's
	 * say-so — pipelinq#764 item 5 carries that decision.
	 */
	public function createTicket(array $data): string {
		$displayName = trim((string)($data['displayName'] ?? ''));
		if ($displayName === '') {
			throw new InvalidArgumentException('displayName is required');
		}

		$nowIso  = $this->nowIso();
		$payload = array_merge(
			[
				'displayName' => $this->truncate(value: $displayName, max: 255),
				'arrivedAt' => $nowIso,
				'status' => 'waiting',
				'queueNumber' => $this->nextQueueNumber(today: substr($nowIso, 0, 10)),
			],
			$this->optionalTicketFields(data: $data)
		);

		$saved = $this->insertTicket(payload: $payload);
		$uuid = $this->idOf(object: $saved);
		if ($uuid === '') {
			throw new RuntimeException('WalkInTicket save returned no id');
		}

		return $uuid;
	}//end createTicket()

	/**
	 * The customer, office, phone, service and its estimatedReadyAt of a new ticket, each only when given.
	 *
	 * @param array<string, mixed> $data The create input.
	 *
	 * @return array<string, string> The fields.
	 */
	private function optionalTicketFields(array $data): array {
		$fields = array_filter(
			[
				'customerId' => self::trimmedField(data: $data, key: 'customerId'),
				'locationId' => self::trimmedField(data: $data, key: 'locationId'),
				'phone' => $this->truncate(value: self::trimmedField(data: $data, key: 'phone'), max: 32),
			],
			static fn (string $value): bool => $value !== ''
		);

		return array_merge($fields, $this->serviceFields(serviceId: trim((string)($data['serviceId'] ?? ''))));
	}//end optionalTicketFields()

	/**
	 * One input field as a trimmed string; '' when absent.
	 *
	 * @param array<string, mixed> $data The create input.
	 * @param string               $key  The field.
	 *
	 * @return string The trimmed value.
	 */
	private static function trimmedField(array $data, string $key): string {
		return trim((string)($data[$key] ?? ''));
	}//end trimmedField()

	/**
	 * The service of a new ticket and when it is expected to be ready, each only when known.
	 *
	 * @param string $serviceId The service id, trimmed; '' for none.
	 *
	 * @return array<string, string> The serviceId and estimatedReadyAt fields.
	 */
	private function serviceFields(string $serviceId): array {
		if ($serviceId === '') {
			return [];
		}

		$fields = ['serviceId' => $serviceId];
		$eta    = $this->computeEstimatedReadyAt(serviceId: $serviceId);
		if ($eta !== '') {
			$fields['estimatedReadyAt'] = $eta;
		}

		return $fields;
	}//end serviceFields()

	/**
	 * Call the first waiting ticket in the queue (oldest arrivedAt).
	 *
	 * Transitions the ticket from `waiting` to `called` and stamps the
	 * (optional) assignedResourceId. Returns the ticket UUID, or empty when the
	 * queue is empty.
	 *
	 * With a location, only the tickets taken at that office are considered, so an
	 * employee at one office never calls in a customer waiting at another.
	 *
	 * @param string $assignedResourceId Optional resource id taking the ticket.
	 * @param string $locationId         Optional office whose queue is called from; '' for every office.
	 *
	 * @return string The transitioned ticket UUID, or '' when the queue is empty.
	 *
	 * @spec openspec/changes/desk-appointments/specs/appointment-booking/spec.md
	 */
	public function callNext(string $assignedResourceId = '', string $locationId = ''): string {
		$waiting = $this->listByStatus(status: 'waiting', locationId: trim($locationId));
		if ($waiting === []) {
			return '';
		}

		$waiting = self::oldestFirst(tickets: $waiting);

		$first = $waiting[0];
		$ticket = $this->ticketAsArray(value: $first);
		$uuid = $this->idOf(object: $first);
		if ($uuid === '') {
			return '';
		}

		$this->callTicket(ticketId: $uuid, assignedResourceId: $assignedResourceId, preloaded: $ticket);
		return $uuid;
	}//end callNext()

	/**
	 * The tickets ordered by arrival, the longest waiting first.
	 *
	 * @param array<int, array<string, mixed>> $tickets The tickets.
	 *
	 * @return array<int, array<string, mixed>> The ordered tickets.
	 */
	private static function oldestFirst(array $tickets): array {
		usort(
			$tickets,
			static fn (array $left, array $right): int => strcmp((string)($left['arrivedAt'] ?? ''), (string)($right['arrivedAt'] ?? ''))
		);

		return $tickets;
	}//end oldestFirst()

	/**
	 * Transition a specific ticket from `waiting` to `called`.
	 *
	 * @param string $ticketId Ticket UUID.
	 * @param string $assignedResourceId Optional resource id.
	 * @param array<string, mixed>|null $preloaded Optional already-fetched ticket payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the transition is rejected.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function callTicket(string $ticketId, string $assignedResourceId = '', ?array $preloaded = null): void {
		$ticket = $preloaded ?? $this->loadTicket(ticketId: $ticketId);
		$current = (string)($ticket['status'] ?? '');
		$this->assertTransitionAllowed(from: $current, to: 'called');

		$ticket['status'] = 'called';
		if ($assignedResourceId !== '') {
			$ticket['assignedResourceId'] = $assignedResourceId;
		}

		$this->saveTicket(payload: $this->stripSelf(payload: $ticket), uuid: $ticketId);
	}//end callTicket()

	/**
	 * Mark a (called or waiting) ticket as `served`.
	 *
	 * Stamps `actualServedAt` to the current UTC ISO timestamp.
	 *
	 * @param string $ticketId Ticket UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the transition is rejected.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function serveTicket(string $ticketId): void {
		$ticket = $this->loadTicket(ticketId: $ticketId);
		$current = (string)($ticket['status'] ?? '');
		$this->assertTransitionAllowed(from: $current, to: 'served');

		$ticket['status'] = 'served';
		$ticket['actualServedAt'] = $this->nowIso();

		$this->saveTicket(payload: $this->stripSelf(payload: $ticket), uuid: $ticketId);
	}//end serveTicket()

	/**
	 * Mark a (waiting or called) ticket as `abandoned`.
	 *
	 * @param string $ticketId Ticket UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the transition is rejected.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function abandonTicket(string $ticketId): void {
		$ticket = $this->loadTicket(ticketId: $ticketId);
		$current = (string)($ticket['status'] ?? '');
		$this->assertTransitionAllowed(from: $current, to: 'abandoned');

		$ticket['status'] = 'abandoned';

		$this->saveTicket(payload: $this->stripSelf(payload: $ticket), uuid: $ticketId);
	}//end abandonTicket()

	/**
	 * Rebalance estimatedReadyAt for all waiting tickets.
	 *
	 * Recomputed from the current schedule (AvailabilityService) so customers
	 * see live ETAs as scheduled appointments complete. Errors per ticket are
	 * logged and swallowed — the rebalance is best-effort.
	 *
	 * @return int The number of tickets touched.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	#[Override]
	public function rebalance(): int {
		$waiting = $this->listByStatus(status: 'waiting');
		if ($waiting === []) {
			return 0;
		}

		$touched = 0;
		foreach ($waiting as $row) {
			if ($this->rebalanceTicket(row: $row) === true) {
				$touched++;
			}
		}

		if ($touched > 0) {
			$this->logger->info(
				'Pipelinq: walk-in queue rebalanced',
				['updated' => $touched, 'total' => count($waiting)]
			);
		}

		return $touched;
	}//end rebalance()

	/**
	 * Recompute + persist a single waiting ticket's estimatedReadyAt.
	 *
	 * @param array<string, mixed>|object $row The ticket row from listByStatus.
	 *
	 * @return bool True when the ticket was updated, false when skipped/unchanged/failed.
	 */
	private function rebalanceTicket(array|object $row): bool {
		$ticket = $this->ticketAsArray(value: $row);
		$uuid = $this->idOf(object: $row);
		if ($uuid === '') {
			return false;
		}

		$eta = $this->etaOf(ticket: $ticket, uuid: $uuid);
		if ($eta === '' || $eta === (string)($ticket['estimatedReadyAt'] ?? '')) {
			return false;
		}

		$ticket['estimatedReadyAt'] = $eta;
		return $this->saveRebalanced(ticket: $ticket, uuid: $uuid);
	}//end rebalanceTicket()

	/**
	 * The ticket's estimatedReadyAt as its service's schedule gives it now, or
	 * '' when it has no service or the estimate failed.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 * @param string               $uuid   Its id, for the log.
	 *
	 * @return string The new estimate.
	 */
	private function etaOf(array $ticket, string $uuid): string {
		$serviceId = (string)($ticket['serviceId'] ?? '');
		if ($serviceId === '') {
			// No service link — no schedule-derived ETA possible.
			return '';
		}

		try {
			$eta = $this->computeEstimatedReadyAt(serviceId: $serviceId);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: walk-in rebalance ETA failed', ['ticket' => $uuid, 'service' => $serviceId]);
			return '';
		}

		return $eta;
	}//end etaOf()

	/**
	 * Save a rebalanced ticket.
	 *
	 * @param array<string, mixed> $ticket The ticket with its new estimate.
	 * @param string               $uuid   Its id.
	 *
	 * @return bool True when saved, false (logged) when the save failed.
	 */
	private function saveRebalanced(array $ticket, string $uuid): bool {
		try {
			$this->saveTicket(payload: $this->stripSelf(payload: $ticket), uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: walk-in rebalance save failed', ['ticket' => $uuid]);
			return false;
		}

		return true;
	}//end saveRebalanced()

	/**
	 * Assert that a ticket status transition is permitted.
	 *
	 * @param string $from Current status.
	 * @param string $to Target status.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When rejected.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function assertTransitionAllowed(string $from, string $to): void {
		$allowed = self::allowedTransitions();
		if (isset($allowed[$from]) === false) {
			throw new InvalidArgumentException(
				sprintf('Unknown WalkInTicket status: %s', $from)
			);
		}

		if (in_array($to, $allowed[$from], true) === false) {
			throw new InvalidArgumentException(
				sprintf('Invalid WalkInTicket transition: %s -> %s', $from, $to)
			);
		}
	}//end assertTransitionAllowed()

	/**
	 * WalkInTicket state-machine adjacency map.
	 *
	 * Derived from the walkInTicket schema's `x-openregister-lifecycle` declaration
	 * (ADR-031) — the single source of truth that OpenRegister's
	 * LifecycleValidationListener also enforces on save. `fullAdjacencyFor()` seeds
	 * a key for every declared state, so terminal states (served/abandoned) appear
	 * with an empty target list — preserving the "unknown status" vs "invalid
	 * transition" distinction in {@see assertTransitionAllowed()}. Falls back to the
	 * mirrored constant only when the declaration is unreadable.
	 *
	 * @return array<string, array<int, string>>
	 * @spec openspec/specs/appointment-booking/spec.md#REQ-APT-012
	 */
	public static function allowedTransitions(): array {
		$graph = (new SchemaLifecycleGraph())->fullAdjacencyFor(schemaSlug: self::TICKET_SCHEMA_SLUG);
		if ($graph === []) {
			return self::FALLBACK_TRANSITIONS;
		}

		return $graph;
	}//end allowedTransitions()

	/**
	 * Compute estimatedReadyAt for a given service from today's free slots.
	 *
	 * Picks the earliest free slot of any candidate resource for the service
	 * today. Returns ISO-8601 UTC timestamp or '' when no slot can be derived.
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return string ISO-8601 UTC timestamp, or '' when undeterminable.
	 */
	private function computeEstimatedReadyAt(string $serviceId): string {
		$service = $this->timedService(serviceId: $serviceId);
		if ($service === null) {
			return '';
		}

		$duration   = (int)$service['durationMinutes'];
		$candidates = $this->loadCandidateResources(service: $service);
		if ($candidates === []) {
			return '';
		}

		$date = $this->todayLocalDate();
		$earliest = $this->findEarliestSlotStart(
			candidates: $candidates,
			date: $date,
			duration: $duration,
			serviceId: $serviceId
		);

		if ($earliest === null) {
			return '';
		}

		return $this->localTimeToUtcIso(date: $date, hhmm: $earliest);
	}//end computeEstimatedReadyAt()

	/**
	 * The service when it exists and has a positive durationMinutes, else null.
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return array<string, mixed>|null The service.
	 */
	private function timedService(string $serviceId): ?array {
		if ($serviceId === '') {
			return null;
		}

		$service = $this->loadServiceQuiet(serviceId: $serviceId);
		if ($service === null || (int)($service['durationMinutes'] ?? 0) <= 0) {
			return null;
		}

		return $service;
	}//end timedService()

	/**
	 * Find the earliest free-slot start time across a set of candidate resources.
	 *
	 * @param array<int, string> $candidates Candidate resource ids.
	 * @param string $date YYYY-MM-DD to check.
	 * @param int $duration Required service duration in minutes.
	 * @param string $serviceId Service id (for warning-log context only).
	 *
	 * @return string|null The earliest HH:MM start time, or null when none found.
	 */
	private function findEarliestSlotStart(array $candidates, string $date, int $duration, string $serviceId): ?string {
		$earliest = null;
		foreach ($candidates as $resourceId) {
			try {
				$slots = $this->availabilityService->computeAvailability(
					resourceId: $resourceId,
					date: $date,
					serviceDurationMinutes: $duration
				);
			} catch (\Throwable $e) {
				$this->logger->warning(
					'Pipelinq: walk-in ETA availability lookup failed',
					['service' => $serviceId, 'resource' => $resourceId]
				);
				continue;
			}

			$earliest = $this->earlierStart(slots: $slots, earliest: $earliest);
		}//end foreach

		return $earliest;
	}//end findEarliestSlotStart()

	/**
	 * The earliest non-empty slot start among these slots and the earliest found so far.
	 *
	 * @param array<int, array{startTime: string, endTime: string, durationMinutes: int}> $slots    One resource's free slots.
	 * @param string|null                          $earliest The earliest HH:MM start so far, or null.
	 *
	 * @return string|null The earliest HH:MM start, or null when none is known.
	 */
	private function earlierStart(array $slots, ?string $earliest): ?string {
		foreach ($slots as $slot) {
			if (self::startsBefore(startTime: $slot['startTime'], earliest: $earliest) === true) {
				$earliest = $slot['startTime'];
			}
		}

		return $earliest;
	}//end earlierStart()

	/**
	 * Whether a slot start is known and earlier than the earliest start so far.
	 *
	 * @param string      $startTime The slot's HH:MM start, or '' when it has none.
	 * @param string|null $earliest  The earliest HH:MM start so far, or null.
	 *
	 * @return bool True when the start is the new earliest.
	 */
	private static function startsBefore(string $startTime, ?string $earliest): bool {
		if ($startTime === '') {
			return false;
		}

		return $earliest === null || strcmp($startTime, $earliest) < 0;
	}//end startsBefore()

	/**
	 * Read all tickets with a given status (best-effort, capped by QUEUE_PAGE_SIZE).
	 *
	 * @param string $status     One of self::STATUSES.
	 * @param string $locationId Only the tickets taken at this office; '' for every office.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function listByStatus(string $status, string $locationId = ''): array {
		$filters = ['status' => $status];
		if ($locationId !== '') {
			$filters['locationId'] = $locationId;
		}

		return ($this->ticketRows(
			query: ['filters' => $filters],
			onFailure: fn () => $this->logger->warning('Pipelinq: walk-in queue lookup failed', ['status' => $status])
		) ?? []);
	}//end listByStatus()

	/**
	 * The tickets a query finds (at most QUEUE_PAGE_SIZE), as arrays.
	 *
	 * @param array<string, mixed>     $query     `filters`, and optionally `order`.
	 * @param callable(\Throwable):void $onFailure Logs a failed read.
	 *
	 * @return list<array<string, mixed>>|null The tickets; null when the register or schema is not configured or the read failed.
	 */
	private function ticketRows(array $query, callable $onFailure): array|null {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::TICKET_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return null;
		}

		$config = ['filters' => $query['filters'], 'register' => $register, 'schema' => $schema, 'limit' => self::QUEUE_PAGE_SIZE] + $query;
		try {
			$rows = $this->getObjectService()->findAll(config: $config);
		} catch (\Throwable $e) {
			$onFailure($e);
			return null;
		}

		return $this->arraysOf(rows: $rows);
	}//end ticketRows()

	/**
	 * The rows that read as arrays; none when the answer is no list.
	 *
	 * @param mixed $rows What findAll answered.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	private function arraysOf(mixed $rows): array {
		if (is_array($rows) === false) {
			return [];
		}

		$out = [];
		foreach (array_values($rows) as $row) {
			$arr = $this->toArray(object: $row);
			if ($arr !== null) {
				$out[] = $arr;
			}
		}

		return $out;
	}//end arraysOf()

	/**
	 * The next queue number of the day: one more than the highest number a
	 * ticket that arrived today carries, so the first visitor of a day gets 1.
	 *
	 * @param string $today The day, `Y-m-d` (UTC, as `arrivedAt` is stored).
	 *
	 * @return int The number for the next ticket.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-walk-in-visitor-gets-a-queue-number
	 */
	private function nextQueueNumber(string $today): int {
		$tickets = $this->ticketRows(
			query: ['filters' => ['arrivedAt' => ['gte' => $today . 'T00:00:00+00:00']], 'order' => ['arrivedAt' => 'DESC']],
			onFailure: fn (\Throwable $e) => $this->logger->warning('Pipelinq: walk-in queue number lookup failed', ['exception' => $e->getMessage()])
		);
		return (self::highestNumber(tickets: ($tickets ?? []), today: $today) + 1);
	}//end nextQueueNumber()

	/**
	 * The highest queue number among the tickets that arrived on a day; 0 for none.
	 *
	 * @param list<array<string, mixed>> $tickets The tickets.
	 * @param string                     $today   The day, `Y-m-d`.
	 *
	 * @return int The highest number.
	 */
	private static function highestNumber(array $tickets, string $today): int {
		$highest = 0;
		foreach ($tickets as $ticket) {
			// The day is checked here too: a backend that ignores the filter
			// must not carry yesterday's numbers into today.
			if (substr((string)($ticket['arrivedAt'] ?? ''), 0, 10) === $today) {
				$highest = max($highest, (int)($ticket['queueNumber'] ?? 0));
			}
		}

		return $highest;
	}//end highestNumber()

	/**
	 * Load a WalkInTicket by id, throwing when not found.
	 *
	 * @param string $ticketId Ticket UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException If empty.
	 * @throws RuntimeException If not found.
	 */
	private function loadTicket(string $ticketId): array {
		if ($ticketId === '') {
			throw new InvalidArgumentException('ticketId must be a non-empty string');
		}

		$register = $this->registerId();
		$schema = $this->schemaId(key: self::TICKET_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('WalkInTicket register/schema not configured');
		}

		try {
			$found = $this->getObjectService()->find(
				id: $ticketId,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: walk-in ticket load failed', ['ticket' => $ticketId]);
			throw new RuntimeException('WalkInTicket lookup failed', 0, $e);
		}

		$data = $this->toArray(object: $found);
		if ($data === null) {
			throw new RuntimeException(sprintf('WalkInTicket %s not found', $ticketId));
		}

		return $data;
	}//end loadTicket()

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

		return $this->findServiceObject(serviceId: $serviceId, failure: 'Pipelinq: walk-in service load failed');
	}//end loadServiceQuiet()

	/**
	 * Resolve candidate resource ids for a service (working subset for ETA).
	 *
	 * For the walk-in ETA we use the service's requiredResourceTypes filter
	 * against active+bookable resources. EligibilityService is not consulted
	 * here — skill matching is enforced when the walk-in is actually called
	 * (operator action) rather than for the ETA preview.
	 *
	 * @param array<string, mixed> $service Service entity.
	 *
	 * @return array<int, string>
	 */
	private function loadCandidateResources(array $service): array {
		$register = $this->registerId();
		$schema = $this->schemaId(key: 'resource_schema');
		$requiredTypes = $this->resolveRequiredTypes(service: $service);

		if ($register === '' || $schema === '') {
			return [];
		}

		$candidates = [];
		foreach ($this->fetchResourceRows(register: $register, schema: $schema) as $row) {
			$id = $this->candidateId(row: $row, requiredTypes: $requiredTypes);
			if ($id !== '') {
				$candidates[] = $id;
			}
		}

		return $candidates;
	}//end loadCandidateResources()

	/**
	 * The id of a resource row that is a candidate for the service.
	 *
	 * @param mixed             $row           The resource row.
	 * @param array<int,string> $requiredTypes The service's required resource types.
	 *
	 * @return string The id, or '' when the row is no candidate or has no id.
	 */
	private function candidateId(mixed $row, array $requiredTypes): string {
		$resource = $this->toArray(object: $row);
		if ($resource === null || $this->isCandidateResource(resource: $resource, requiredTypes: $requiredTypes) === false) {
			return '';
		}

		return $this->idOf(object: $resource);
	}//end candidateId()

	/**
	 * Normalise a service's `requiredResourceTypes` filter.
	 *
	 * @param array<string, mixed> $service Service entity.
	 *
	 * @return array<int, string>
	 */
	private function resolveRequiredTypes(array $service): array {
		$requiredTypes = ($service['requiredResourceTypes'] ?? []);
		if (is_array($requiredTypes) === false) {
			return [];
		}

		return $requiredTypes;
	}//end resolveRequiredTypes()

	/**
	 * Fetch resource rows for candidate resolution (best-effort, empty on failure).
	 *
	 * @param string $register The register id.
	 * @param string $schema The resource schema id.
	 *
	 * @return array<int, array<string, mixed>|object>
	 */
	private function fetchResourceRows(string $register, string $schema): array {
		try {
			$rows = $this->getObjectService()->findAll(
				config: [
					'filters' => [],
					'register' => $register,
					'schema' => $schema,
					'limit' => self::QUEUE_PAGE_SIZE,
				]
			);
		} catch (\Throwable $e) {
			return [];
		}

		if (is_array($rows) === false) {
			return [];
		}

		return array_values($rows);
	}//end fetchResourceRows()

	/**
	 * Whether a resource qualifies as a walk-in ETA candidate.
	 *
	 * Bookable, active, and (when the service declares required types) of a
	 * matching type.
	 *
	 * @param array<string, mixed> $resource The resource entity.
	 * @param array<int, string> $requiredTypes The service's requiredResourceTypes filter.
	 *
	 * @return bool
	 */
	private function isCandidateResource(array $resource, array $requiredTypes): bool {
		if (($resource['bookable'] ?? true) === false) {
			return false;
		}

		$status = (string)($resource['status'] ?? 'active');
		if ($status !== 'active') {
			return false;
		}

		if ($requiredTypes !== []) {
			$type = (string)($resource['type'] ?? '');
			if (in_array($type, $requiredTypes, true) === false) {
				return false;
			}
		}

		return true;
	}//end isCandidateResource()

	/**
	 * Create a WalkInTicket and return the stored object.
	 *
	 * @param array<string, mixed> $payload WalkInTicket payload.
	 *
	 * @return array<string, mixed>|object
	 */
	private function insertTicket(array $payload): array|object {
		return $this->getObjectService()->saveObject(
			object: $payload,
			options: $this->ticketSaveOptions(uuid: null)
		);
	}//end insertTicket()

	/**
	 * Update an existing WalkInTicket.
	 *
	 * @param array<string, mixed> $payload WalkInTicket payload.
	 * @param string $uuid UUID of the WalkInTicket to update.
	 *
	 * @return void
	 */
	private function saveTicket(array $payload, string $uuid): void {
		$this->getObjectService()->saveObject(
			object: $payload,
			options: $this->ticketSaveOptions(uuid: $uuid)
		);
	}//end saveTicket()

	/**
	 * Build the save options that target the WalkInTicket register and schema.
	 *
	 * @param string|null $uuid UUID for updates, null to create.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @throws RuntimeException When the register or schema is not configured.
	 */
	private function ticketSaveOptions(?string $uuid): ObjectSaveOptions {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::TICKET_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('WalkInTicket register/schema not configured');
		}

		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $register, schema: $schema),
			uuid: $uuid
		);
	}//end ticketSaveOptions()

	/**
	 * Ensure a row is normalised as a plain array (for in-memory mutation).
	 *
	 * @param array<string, mixed>|object $value Row from listByStatus.
	 *
	 * @return array<string, mixed>
	 */
	private function ticketAsArray(array|object $value): array {
		$arr = $this->toArray(object: $value);
		return ($arr ?? []);
	}//end ticketAsArray()

	/**
	 * Compose a UTC ISO-8601 timestamp from a date + local HH:MM time.
	 *
	 * The AvailabilityService publishes free slots in the resource's local
	 * working-hours frame; we record it as UTC for storage consistency with
	 * arrivedAt / actualServedAt (and to keep clients timezone-agnostic).
	 *
	 * @param string $date YYYY-MM-DD.
	 * @param string $hhmm HH:MM in local working hours.
	 *
	 * @return string ISO-8601 UTC timestamp, or '' on parse failure.
	 */
	private function localTimeToUtcIso(string $date, string $hhmm): string {
		$composed = ($date . 'T' . $hhmm . ':00');
		try {
			$timestamp = new DateTimeImmutable($composed, new DateTimeZone('UTC'));
		} catch (\Throwable $e) {
			return '';
		}

		return $timestamp->format('Y-m-d\TH:i:sP');
	}//end localTimeToUtcIso()

	/**
	 * Today's date in local (UTC) format YYYY-MM-DD.
	 *
	 * @return string
	 */
	private function todayLocalDate(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
	}//end todayLocalDate()

	/**
	 * Now in ISO-8601 UTC.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end nowIso()
}//end class
