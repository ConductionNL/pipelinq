<?php

/**
 * Pipelinq DealUpdatedListener.
 *
 * Enforces forecast-category transition rules on deal updates.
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-002, REQ-FRC-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Listener that enforces forecast-category transition rules on deal updates.
 *
 * OpenRegister dispatches object events after the write, so a rejected
 * transition (changing a closed deal, or an unjustified large commit) is
 * corrected by re-saving the prior forecast_category. A reopen resets the
 * category to pipeline. Filtered to the lead schema.
 *
 * ADR-078: `ObjectUpdatedEvent` is a POST event — the offending value is
 * already stored and the listener could never have vetoed it, so the correction
 * is a compensating write, not a validation. It runs in
 * {@see DeferredObjectListenerJob} under the acting user instead of inside the
 * update request.
 *
 * BECAUSE THE CORRECTION IS NOW LATE, IT IS RE-DECIDED, NOT REPLAYED. The
 * deferred pass re-reads the deal and re-runs `validateTransition()` against the
 * CURRENT value: if someone has already put a valid category back, nothing
 * happens. Blindly replaying the captured revert would overwrite that fix with
 * a stale value — the failure mode ADR-078 Rule 7 exists to prevent.
 *
 * The old category is still carried in the entry, because it is the only thing
 * a later read cannot recover.
 *
 * @implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Measured 13, threshold 13.
 *  An ADR-078 deferred listener necessarily names both halves of the contract —
 *  the event and entity types it reacts to, and the deferral/job types it hands
 *  work to. The count is the contract's width, not an accumulation of
 *  responsibilities.
 *
 * @spec openspec/specs/event-listener-work-placement/spec.md#requirement-deferred-post-event-work-runs-in-one-actor-forwarded-job
 */
class DealUpdatedListener implements IEventListener, DeferredObjectWork {
	use ConfiguredSchemaObjectRead;
	use ConfiguredSchemaObjectWrite;

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'deal-updated';

	/**
	 * App-config key of the schema the handled objects live in.
	 *
	 * @var string
	 */
	private const OBJECT_SCHEMA_KEY = 'lead_schema';

	/**
	 * Log line when the deferred re-read fails.
	 *
	 * @var string
	 */
	private const FETCH_FAILURE_MESSAGE = 'Pipelinq: failed to re-read deal for deferred forecast_category correction';

	/**
	 * Log line when saving the object fails.
	 *
	 * @var string
	 */
	private const PERSIST_FAILURE_MESSAGE = 'Pipelinq: failed to persist forecast_category correction on deal update';

	/**
	 * The forecast deal service, once resolved.
	 *
	 * @var ForecastDealServiceInterface|null
	 */
	private ?ForecastDealServiceInterface $dealService = null;

	/**
	 * Constructor.
	 *
	 * The forecast deal service is resolved from the container only for an
	 * updated lead: this listener runs on every object update of every app,
	 * and building the service (and its lifecycle graph) for the rest is
	 * work nobody asked for.
	 *
	 * @param SchemaMapServiceInterface $schemaMapService The schema map service.
	 * @param ContainerInterface $container The DI container (OpenRegister ObjectService, forecast deal service).
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ListenerDeferralService $deferral The actor-forwarding deferral service.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private SchemaMapServiceInterface $schemaMapService,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ListenerDeferralService $deferral,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Handle an object-updated event.
	 *
	 * Does no work: filters to the lead schema, captures the previous state
	 * the correction needs, and queues it.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-002-01, REQ-FRC-003-01
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$lead = $this->correctableLead(event: $event);
		if ($lead === null) {
			return;
		}

		[$uuid, $oldEntity, $newEntity] = $lead;
		$oldData = $oldEntity->getObject();
		$newData = $newEntity->getObject();

		if ($this->needsCorrection(oldData: $oldData, newData: $newData) === true) {
			$this->deferCorrection(uuid: $uuid, oldData: $oldData);
		}
	}//end handle()

	/**
	 * The uuid and old and new entities of an updated lead not already being corrected, else null.
	 *
	 * @param ObjectUpdatedEvent $event The update event.
	 *
	 * @return array{0: string, 1: mixed, 2: mixed}|null The uuid, old entity and new entity.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DeferredWorkGuard is a process-scoped
	 *  re-entrancy guard: its `$inFlight` map MUST be shared across every listener
	 *  instance in the request, which is exactly what an injected per-instance
	 *  service cannot give. Static is the mechanism, not an accident.
	 */
	private function correctableLead(ObjectUpdatedEvent $event): array|null {
		$newEntity = $event->getNewObject();
		$oldEntity = $event->getOldObject();
		if ($this->isLead(entity: $newEntity) === false || $oldEntity === null) {
			return null;
		}

		$uuid = (string)$newEntity->getUuid();
		if ($uuid === '') {
			return null;
		}

		// Our own deferred correction re-enters this listener. Deferring again
		// would enqueue another job whose write re-enters again — a cron loop.
		if (DeferredWorkGuard::isRunning(key: DeferredWorkGuard::key(handler: self::HANDLER_KEY, uuid: $uuid)) === true) {
			return null;
		}

		return [$uuid, $oldEntity, $newEntity];
	}//end correctableLead()

	/**
	 * Whether the transition is invalid, a reopen needs a reset, or a slip needs recording.
	 *
	 * Nothing to correct: skip the job row entirely rather than enqueue a
	 * no-op. Both decisions are re-taken against current state in the job.
	 *
	 * @param array<string, mixed> $oldData The lead before the update.
	 * @param array<string, mixed> $newData The lead after the update.
	 *
	 * @return bool True when a correction job is needed.
	 */
	private function needsCorrection(array $oldData, array $newData): bool {
		return ($this->dealService()->validateTransition(oldData: $oldData, newData: $newData) === null
			&& $this->dealService()->applyReopenReset(oldData: $oldData, newData: $newData) === null
			&& $this->dealService()->applySlip(oldData: $oldData, newData: $newData) === null) === false;
	}//end needsCorrection()

	/**
	 * Defer the lead correction to a background job, deduplicated per lead.
	 *
	 * @param string $uuid The lead uuid.
	 * @param array<string, mixed> $oldData The lead before the update.
	 *
	 * @return void
	 */
	private function deferCorrection(string $uuid, array $oldData): void {
		$this->deferral->defer(
			jobClass: DeferredObjectListenerJob::class,
			entry: [
				'handler' => self::HANDLER_KEY,
				'uuid' => $uuid,
				'oldData' => $oldData,
			],
			dedupeKey: self::HANDLER_KEY . '|' . $uuid
		);
	}//end deferCorrection()

	/**
	 * Re-decide and apply the forecast-category correction.
	 *
	 * @param array<string, mixed> $entry The entry captured at dispatch time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-002-01, REQ-FRC-003-01
	 */
	public function runDeferredWork(array $entry): void {
		$uuid = (string)($entry['uuid'] ?? '');
		$oldData = ($entry['oldData'] ?? []);
		if (is_array($oldData) === false) {
			return;
		}

		$current = $this->fetch(uuid: $uuid);
		if ($current === null) {
			// Deal gone since the update. Stale entry, no-op (ADR-078 Rule 7).
			return;
		}

		// Re-decided against CURRENT data, not replayed from the captured payload.
		$data = $this->correctionFor(uuid: $uuid, change: ['old' => $oldData, 'current' => $current]);
		if ($data !== null) {
			$this->persist(uuid: $uuid, data: $data);
		}
	}//end runDeferredWork()

	/**
	 * The deal as it must be stored after this update, or null when it stands:
	 * a rejected forecast_category transition is reverted (and logged), else a
	 * reopened deal is reset, else a slipped deal is moved on.
	 *
	 * @param string                                                         $uuid   The deal.
	 * @param array{old: array<string, mixed>, current: array<string, mixed>} $change The captured old data and the current data.
	 *
	 * @return array<string, mixed>|null
	 */
	private function correctionFor(string $uuid, array $change): ?array {
		$deals = $this->dealService();
		$error = $deals->validateTransition(oldData: $change['old'], newData: $change['current']);
		if ($error !== null) {
			$this->logger->warning(
				'Pipelinq: rejected forecast_category transition; reverting',
				['uuid' => $uuid, 'reason' => $error]
			);
			return $this->reverted(error: $error, oldData: $change['old'], current: $change['current']);
		}

		['old' => $old, 'current' => $current] = $change;
		return ($deals->applyReopenReset(oldData: $old, newData: $current) ?? $deals->applySlip(oldData: $old, newData: $current));
	}//end correctionFor()

	/**
	 * The forecast deal service, resolved on first use.
	 *
	 * @return ForecastDealServiceInterface
	 */
	private function dealService(): ForecastDealServiceInterface {
		if ($this->dealService === null) {
			$this->dealService = $this->container->get(ForecastDealServiceInterface::class);
		}

		return $this->dealService;
	}//end dealService()

	/**
	 * The deal with the refused part of the update undone.
	 *
	 * A slip without a reason keeps the old close date (REQ-FRC-012); any other
	 * refusal keeps the old forecast category.
	 *
	 * @param string               $error   The refusal.
	 * @param array<string, mixed> $oldData The deal before the update.
	 * @param array<string, mixed> $current The deal as it is now.
	 *
	 * @return array<string, mixed>
	 */
	private function reverted(string $error, array $oldData, array $current): array {
		$reverted = $current;
		if ($error === 'forecast.error.slip_reason_required') {
			$reverted['expectedCloseDate'] = ($oldData['expectedCloseDate'] ?? null);
			return $reverted;
		}

		$reverted['forecast_category'] = ($oldData['forecast_category'] ?? ForecastDealServiceInterface::DEFAULT_CATEGORY);
		return $reverted;
	}//end reverted()

	/**
	 * Whether the entity belongs to the lead (deal) schema.
	 *
	 * @param object $entity The object entity.
	 *
	 * @return bool True when the entity is a lead.
	 */
	private function isLead(object $entity): bool {
		$entityType = $this->schemaMapService->resolveEntityType(schemaId: $entity->getSchema());
		return $entityType === 'lead';
	}//end isLead()
}//end class
