<?php

/**
 * Pipelinq SlaObjectUpdatedListener.
 *
 * Listens on OpenRegister `ObjectUpdatedEvent` and applies pause /
 * resume / re-evaluation / escalation to the embedded `slaStatus`.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Sla\MergesBreachEvents;
use OCA\Pipelinq\Listener\Support\SlaTrackedObjectStore;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * React to tracked-object updates: handle pause/resume, status
 * re-evaluation and escalation firing.
 *
 * ADR-078: the update is already stored when this runs. Policy loading,
 * target re-evaluation, escalation firing and the `slaStatus` write now
 * happen in {@see DeferredObjectListenerJob} under the acting user rather than
 * inside the update request.
 *
 * ⚠️ THIS LISTENER RE-ENTERS ITSELF, AND ONLY THE GUARD STOPS IT.
 * It reacts to `ObjectUpdatedEvent` and unconditionally writes
 * `slaStatus.lastEvaluatedAt = now` — a value that differs on every pass. Its
 * own `persist()` therefore raises another `ObjectUpdatedEvent` carrying an
 * object that satisfies every one of its entry conditions, with no idempotency
 * check anywhere that can stop it. Inline, that recursed on one request's
 * stack. Deferred, each turn would enqueue a fresh job, and since `cron.php`
 * runs one job per web call, that job would starve every other job on the
 * instance indefinitely.
 *
 * {@see DeferredWorkGuard} closes it: the deferred pass marks
 * `(sla-object-updated, uuid)` in flight, the write it makes re-enters
 * `handle()`, `handle()` sees the mark and returns without deferring.
 *
 * @implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Bridges the SLA engine,
 *  schema map, OR ObjectService, deferral service, app-config and logger — an
 *  irreducible set of collaborators for the update-time SLA lifecycle.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The total is the sum of small private steps; each method stays under the method thresholds.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-attainment-reporting
 */
class SlaObjectUpdatedListener implements IEventListener, DeferredObjectWork {
	use MergesBreachEvents;
	use SlaTrackedObjectStore;

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'sla-object-updated';

	/**
	 * Ticket subtypes that carry SLA tracking, mapped to the SLA type a policy's
	 * `appliesTo` names. Since unify-ticket-supertype both subtypes live on the
	 * single `ticket` schema and are told apart by the `ticketType`
	 * discriminator, so the schema's entity type (`ticket`) is never itself an
	 * SLA type. Mirrors SlaSweepSource::TICKET_TYPE_LABELS.
	 *
	 * No register declares a callback schema, so `callback` is not tracked.
	 *
	 * @var array<string, string>
	 */
	private const TICKET_TYPE_LABELS = [
		TicketServiceInterface::TYPE_REQUEST => 'request',
		TicketServiceInterface::TYPE_COMPLAINT => 'complaint',
	];

	/**
	 * Statuses commonly used to indicate "resolved" — used to short-circuit
	 * the resolution-target as `met`. Customisable via app-config
	 * `sla_resolved_statuses` (comma-separated).
	 *
	 * @var array<int, string>
	 */
	private const DEFAULT_RESOLVED_STATUSES = ['resolved', 'completed', 'closed', 'handled'];

	/**
	 * The SLA engine, once resolved.
	 *
	 * @var SlaEngineServiceInterface|null
	 */
	private ?SlaEngineServiceInterface $engine = null;

	/**
	 * Constructor.
	 *
	 * The SLA engine is resolved from the container in the deferred run only:
	 * this listener runs on every object update of every app, and building
	 * the engine for the rest is work nobody asked for.
	 *
	 * @param SchemaMapServiceInterface $schemaMapService Schema → entity-type map.
	 * @param ContainerInterface $container DI container (OR ObjectService, SLA engine).
	 * @param IAppConfig $appConfig App config.
	 * @param ListenerDeferralService $deferral The actor-forwarding deferral service.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private SchemaMapServiceInterface $schemaMapService,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ListenerDeferralService $deferral,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The SLA engine, resolved on first use.
	 *
	 * @return SlaEngineServiceInterface
	 */
	private function engine(): SlaEngineServiceInterface {
		if ($this->engine === null) {
			$this->engine = $this->container->get(SlaEngineServiceInterface::class);
		}

		return $this->engine;
	}//end engine()

	/**
	 * Handle a dispatched event.
	 *
	 * Does no SLA work: filters and queues the re-evaluation.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		try {
			$entry = $this->deferralEntry(entity: $event->getNewObject());
			if ($entry === null) {
				return;
			}

			$this->deferral->defer(jobClass: DeferredObjectListenerJob::class, entry: $entry, dedupeKey: self::HANDLER_KEY . '|' . $entry['uuid']);
		} catch (Throwable $e) {
			$this->logger->warning('SlaObjectUpdatedListener: SLA update could not be queued (non-blocking)', ['error' => $e->getMessage()]);
		}//end try
	}//end handle()

	/**
	 * The deferred-work entry for an updated object, or null when it carries no SLA to re-evaluate.
	 *
	 * @param object $entity The updated OpenRegister object.
	 *
	 * @return array{handler: string, uuid: string, schema: string, type: string}|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	private function deferralEntry(object $entity): array|null {
		$schemaId = (string)$entity->getSchema();
		$data = $entity->getObject();
		$type = $this->resolveSlaType(
			entityType: (string)$this->schemaMapService->resolveEntityType($schemaId),
			data: $data
		);
		if ($type === null || $this->lacksPolicy(slaStatus: ($data['slaStatus'] ?? null)) === true) {
			return null;
		}

		return $this->queueEntry(uuid: (string)$entity->getUuid(), schemaId: $schemaId, type: (string)$type);
	}//end deferralEntry()

	/**
	 * Whether an slaStatus value carries no policy to evaluate.
	 *
	 * @param mixed $slaStatus The stored slaStatus value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	private function lacksPolicy($slaStatus): bool {
		return is_array($slaStatus) === false || ($slaStatus['policyId'] ?? '') === '';
	}//end lacksPolicy()

	/**
	 * The entry to queue for an object, or null when it has no identity or its deferred work is running.
	 *
	 * @param string $uuid The object UUID.
	 * @param string $schemaId The object's schema id.
	 * @param string $type The resolved SLA type.
	 *
	 * @return array{handler: string, uuid: string, schema: string, type: string}|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DeferredWorkGuard is a process-scoped
	 *  re-entrancy guard: its `$inFlight` map MUST be shared across every listener
	 *  instance in the request, which is exactly what an injected per-instance
	 *  service cannot give. Static is the mechanism, not an accident.
	 */
	private function queueEntry(string $uuid, string $schemaId, string $type): array|null {
		if ($uuid === '' || $schemaId === '') {
			return null;
		}

		// See the class docblock — without this the deferred write re-enters
		// here and enqueues a job that re-enters again, for ever.
		if (DeferredWorkGuard::isRunning(key: DeferredWorkGuard::key(handler: self::HANDLER_KEY, uuid: $uuid)) === true) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid' => $uuid,
			'schema' => $schemaId,
			'type' => $type,
		];
	}//end queueEntry()

	/**
	 * Re-evaluate the SLA envelope against the object's current state.
	 *
	 * @param array<string, mixed> $entry The entry captured at dispatch time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function runDeferredWork(array $entry): void {
		$uuid = (string)($entry['uuid'] ?? '');
		$schemaId = (string)($entry['schema'] ?? '');
		$type = (string)($entry['type'] ?? '');
		if ($uuid === '' || $schemaId === '' || $type === '') {
			return;
		}

		$data = $this->fetch(uuid: $uuid, schemaId: $schemaId);
		if ($data === null) {
			// Object gone since the update. Stale entry (ADR-078 Rule 7).
			return;
		}

		$this->reevaluate(data: $data, uuid: $uuid, schemaId: $schemaId, type: $type);
	}//end runDeferredWork()

	/**
	 * Re-evaluate and persist the SLA envelope of a fetched object that has a known policy.
	 *
	 * @param array<string, mixed> $data The object's current data.
	 * @param string $uuid The object UUID.
	 * @param string $schemaId The object's schema id.
	 * @param string $type The resolved SLA type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	private function reevaluate(array $data, string $uuid, string $schemaId, string $type): void {
		$slaStatus = ($data['slaStatus'] ?? null);
		if ($this->lacksPolicy(slaStatus: $slaStatus) === true) {
			return;
		}

		$policy = $this->policyOf(slaStatus: $slaStatus);
		if ($policy === null) {
			return;
		}

		$data['slaStatus'] = $this->evaluatedStatus(data: $data, policy: $policy, type: $type, uuid: $uuid);
		$this->persist(uuid: $uuid, schemaId: $schemaId, data: $data);
	}//end reevaluate()

	/**
	 * The active policy an slaStatus names, logging when it is not found.
	 *
	 * @param array<string, mixed> $slaStatus The slaStatus with a policyId.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	private function policyOf(array $slaStatus): array|null {
		$policy = $this->loadPolicy(policyId: (string)$slaStatus['policyId']);
		if ($policy === null) {
			$this->logger->debug(
				'SlaObjectUpdatedListener: policy not found',
				['policyId' => $slaStatus['policyId']]
			);
		}

		return $policy;
	}//end policyOf()

	/**
	 * Apply pause/resume, resolution, target evaluation and escalations to an object's slaStatus.
	 *
	 * @param array<string, mixed> $data The object's current data, with its slaStatus.
	 * @param array<string, mixed> $policy The policy.
	 * @param string $type The resolved SLA type.
	 * @param string $uuid The object UUID.
	 *
	 * @return array<string, mixed> The updated slaStatus.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	private function evaluatedStatus(array $data, array $policy, string $type, string $uuid): array {
		$slaStatus = $data['slaStatus'];
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$status = (string)($data['status'] ?? '');

		$slaStatus = $this->applyPauseResume(slaStatus: $slaStatus, policy: $policy, status: $status, now: $now);
		$slaStatus = $this->applyResolution(slaStatus: $slaStatus, status: $status, now: $now);
		$slaStatus = $this->applyFirstResponse(slaStatus: $slaStatus, answer: ['policy' => $policy, 'at' => ($data['firstResponseAt'] ?? null)]);

		// Re-evaluate target statuses and fire escalations.
		$slaStatus['targets'] = $this->engine()->evaluateTargets(($slaStatus['targets'] ?? []), $policy, $now);

		$slaStatus = $this->applyEscalations(slaStatus: $slaStatus, type: $type, uuid: $uuid, policy: $policy);

		$slaStatus['lastEvaluatedAt'] = $now->format(DateTimeInterface::ATOM);
		return $slaStatus;
	}//end evaluatedStatus()

	/**
	 * Fire due escalations for an unpaused timer and merge breach-event IDs.
	 *
	 * No-op when the timer is currently paused.
	 *
	 * @param array<string, mixed> $slaStatus Current slaStatus.
	 * @param string $type Resolved entity type.
	 * @param string $uuid UUID of the tracked object.
	 * @param array<string, mixed> $policy Policy.
	 *
	 * @return array<string, mixed> Updated slaStatus.
	 */
	private function applyEscalations(array $slaStatus, string $type, string $uuid, array $policy): array {
		if (($slaStatus['pausedAt'] ?? null) !== null) {
			return $slaStatus;
		}

		$alreadyFired = (int)($slaStatus['currentEscalationLevel'] ?? 0);
		$targets = $slaStatus['targets'];
		$result = $this->engine()->executeEscalations($policy, $type, $uuid, $targets, $targets, $alreadyFired);
		if ($result['eventIds'] !== []) {
			$slaStatus['targets'] = $this->withBreachEvents(targets: $slaStatus['targets'], eventIds: $result['eventIds']);
		}

		$slaStatus['currentEscalationLevel'] = $result['level'];

		return $slaStatus;
	}//end applyEscalations()

	/**
	 * Apply pause / resume according to the policy's pause-conditions.
	 *
	 * @param array<string, mixed> $slaStatus Current slaStatus.
	 * @param array<string, mixed> $policy Policy.
	 * @param string $status New object status.
	 * @param DateTimeInterface $now Now.
	 *
	 * @return array<string, mixed> Updated slaStatus.
	 */
	private function applyPauseResume(
		array $slaStatus,
		array $policy,
		string $status,
		DateTimeInterface $now,
	): array {
		$pauseConditions = (array)($policy['pauseConditions'] ?? []);
		$isPauseStatus = in_array($status, $pauseConditions, true);
		$currentlyPaused = (($slaStatus['pausedAt'] ?? null) !== null);

		if ($isPauseStatus === true && $currentlyPaused === false) {
			return $this->engine()->pauseTimer($slaStatus, $now);
		}

		if ($isPauseStatus === false && $currentlyPaused === true) {
			return $this->engine()->resumeTimer($slaStatus, $policy, $now);
		}

		return $slaStatus;
	}//end applyPauseResume()

	/**
	 * Detect resolution status and mark the relevant target(s) as met.
	 *
	 * @param array<string, mixed> $slaStatus Current slaStatus.
	 * @param string $status Object status.
	 * @param DateTimeInterface $now Now.
	 *
	 * @return array<string, mixed> Updated slaStatus.
	 */
	private function applyResolution(
		array $slaStatus,
		string $status,
		DateTimeInterface $now,
	): array {
		if ($status === '') {
			return $slaStatus;
		}

		$resolvedRaw = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'sla_resolved_statuses',
			implode(',', self::DEFAULT_RESOLVED_STATUSES),
		);

		$resolved = array_filter(array_map('trim', explode(',', $resolvedRaw)));
		if (in_array($status, $resolved, true) === false) {
			return $slaStatus;
		}

		// Mark resolution target met; acknowledgement/firstResponse are
		// updated by application-level transitions (out of engine scope).
		return $this->engine()->markTargetMet($slaStatus, 'resolution', $now);
	}//end applyResolution()

	/**
	 * Mark the `firstResponse` target met at the moment the organisation first
	 * answered (`firstResponseAt`, TicketFirstResponseListener), unless the
	 * target was already breached at that moment. The target is judged at the
	 * answer's own moment, so a late answer stays breached and an answer in time
	 * counts as met even when this evaluation runs later. The moment never
	 * moves, so marking it again on a later update changes nothing.
	 *
	 * @param array<string, mixed>                     $slaStatus Current slaStatus.
	 * @param array{policy: array<string, mixed>, at: mixed} $answer    The policy (for the calendar) and the ticket's `firstResponseAt`.
	 *
	 * @return array<string, mixed> Updated slaStatus.
	 *
	 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
	 */
	private function applyFirstResponse(array $slaStatus, array $answer): array {
		$when = self::answerMoment(value: $answer['at']);
		if ($when === null || $this->breachedAt(slaStatus: $slaStatus, answer: ['policy' => $answer['policy'], 'at' => $when]) === true) {
			return $slaStatus;
		}

		return $this->engine()->markTargetMet($slaStatus, 'firstResponse', $when);
	}//end applyFirstResponse()

	/**
	 * The moment of a first answer, or null when there is none or it does not read.
	 *
	 * @param mixed $value The ticket's `firstResponseAt`.
	 *
	 * @return DateTimeImmutable|null The moment.
	 */
	private static function answerMoment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable(trim($value));
		} catch (Throwable) {
			return null;
		}
	}//end answerMoment()

	/**
	 * Whether the first-response target was already breached at the answer's moment.
	 *
	 * @param array<string, mixed>                                   $slaStatus Current slaStatus.
	 * @param array{policy: array<string, mixed>, at: DateTimeImmutable} $answer    The policy and the answer's moment.
	 *
	 * @return bool
	 */
	private function breachedAt(array $slaStatus, array $answer): bool {
		$atAnswer = $this->engine()->evaluateTargets(($slaStatus['targets'] ?? []), $answer['policy'], $answer['at']);
		foreach ($atAnswer as $target) {
			if (($target['kind'] ?? '') === 'firstResponse' && ($target['status'] ?? '') === 'breached') {
				return true;
			}
		}

		return false;
	}//end breachedAt()

	/**
	 * Load the resolved policy by identity (UUID or slug fall-back).
	 *
	 * @param string $policyId Policy identity.
	 *
	 * @return ?array<string, mixed> Policy data, or null.
	 */
	private function loadPolicy(string $policyId): ?array {
		$policies = $this->engine()->loadActivePolicies();
		foreach ($policies as $policy) {
			if ($this->engine()->policyIdentity($policy) === $policyId) {
				return $policy;
			}
		}

		return null;
	}//end loadPolicy()
}//end class
