<?php

/**
 * Pipelinq DealCreatedListener.
 *
 * Defaults the forecast_category of a newly created deal (lead) to "pipeline".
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-001-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LeadRotationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite;
use OCA\Pipelinq\Listener\Support\DefersObjectWork;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Listener that assigns the default forecast category to new deals.
 *
 * Filtered to the lead schema. Idempotent: a deal that already carries a
 * forecast_category is left untouched.
 *
 * NOTE (pipelinq-lifecycle-batch-b / ADR-031): the create-default is now declared
 * on the lead schema as `forecast_category.default = "pipeline"` with
 * `defaultBehavior: "falsy"`, which OpenRegister applies DURING the create save
 * (for a missing / null / empty-string value) — so by the time this listener runs
 * the category is already defaulted and {@see ForecastDealService::applyDefaultCategory()}
 * returns null (no re-save). The listener is retained as a backstop: it costs one
 * idempotent check and guarantees the default even on any code path that bypasses
 * the schema-default application. ForecastDealService reads the default value from
 * the schema annotation, so the source of truth is the schema, not this listener.
 *
 * ADR-078: `ObjectCreatedEvent` is a POST event. The deal is already written and
 * nothing this listener does can change that, so the backstop re-save no longer
 * runs inside the create request — it is deferred to
 * {@see DeferredObjectListenerJob} under the acting user. The deferred pass
 * re-reads the deal, so a category applied by any other path in the meantime is
 * simply left alone.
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
class DealCreatedListener implements IEventListener, DeferredObjectWork {
	use ConfiguredSchemaObjectRead;
	use ConfiguredSchemaObjectWrite;
	use DefersObjectWork;

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'deal-created';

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
	private const FETCH_FAILURE_MESSAGE = 'Pipelinq: failed to re-read deal for deferred forecast_category default';

	/**
	 * Log line when saving the object fails.
	 *
	 * @var string
	 */
	private const PERSIST_FAILURE_MESSAGE = 'Pipelinq: failed to default forecast_category on new deal';

	/**
	 * The readOnly lead fields rotation is the only author of. A client may not
	 * write them; the rotation's own save stamps them (OpenRegister ReadOnlyStamp).
	 */
	private const ROTATION_STAMPED_FIELDS = ['assignmentReason'];

	/**
	 * Constructor.
	 *
	 * The forecast deal service and lead rotation are resolved from the
	 * container in the deferred run only: this listener runs on every object
	 * create of every app, and building them for the rest is work nobody
	 * asked for.
	 *
	 * @param SchemaMapServiceInterface $schemaMapService The schema map service.
	 * @param ContainerInterface $container The DI container (OpenRegister ObjectService, deal service and rotation lookup).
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
	 * Handle an object-created event.
	 *
	 * Does no work: filters to the lead schema and queues the backstop.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-001-01
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DeferredWorkGuard is a process-scoped
	 *  re-entrancy guard: its `$inFlight` map MUST be shared across every listener
	 *  instance in the request, which is exactly what an injected per-instance
	 *  service cannot give. Static is the mechanism, not an accident.
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$entity = $event->getObject();
		if ($this->isLead(entity: $entity) === false) {
			return;
		}

		$uuid = (string)$entity->getUuid();
		if ($uuid === '') {
			return;
		}

		// Our own deferred re-save re-enters this listener. Deferring again
		// would enqueue another job whose write re-enters again — a cron loop.
		if (DeferredWorkGuard::isRunning(key: DeferredWorkGuard::key(handler: self::HANDLER_KEY, uuid: $uuid)) === true) {
			return;
		}

		$this->deferObjectWork(uuid: $uuid);
	}//end handle()

	/**
	 * Apply the forecast-category backstop against the deal's CURRENT state.
	 *
	 * Re-reads the deal rather than trusting the dispatch-time payload:
	 * delivery is at-least-once and the deal may have been edited or removed
	 * since (ADR-078 Rule 7).
	 *
	 * @param array<string, mixed> $entry The entry captured at dispatch time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-001-01
	 */
	public function runDeferredWork(array $entry): void {
		$uuid = (string)($entry['uuid'] ?? '');
		$data = $this->fetch(uuid: $uuid);
		if ($data === null) {
			return;
		}

		$mutated = $this->container->get(ForecastDealServiceInterface::class)->applyDefaultCategory($data);
		$rotated = $this->rotate(data: ($mutated ?? $data));
		if ($rotated !== null) {
			$mutated = $rotated;
		}

		if ($mutated === null) {
			return;
		}

		if ($rotated !== null) {
			$this->persistRotated(uuid: $uuid, data: $mutated);
			return;
		}

		$this->persist(uuid: $uuid, data: $mutated);
	}//end runDeferredWork()

	/**
	 * Save a rotated lead, stamping its readOnly assignment reason.
	 *
	 * `assignmentReason` is readOnly so nobody can write it by hand, and the
	 * deferred save runs as the acting user, so OpenRegister refused the whole
	 * save ("Cannot modify readOnly property: assignmentReason") and neither the
	 * owner nor the forecast default landed. ReadOnlyStamp lets exactly this
	 * field of exactly this lead through; RBAC and every other rule still hold.
	 *
	 * @param string               $uuid The lead.
	 * @param array<string, mixed> $data The rotated lead.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyStamp::run() is OpenRegister's scope frame; there is no instance to inject.
	 *
	 * @spec openspec/specs/lead-rotation/spec.md#requirement-new-unassigned-leads-are-assigned-in-turn-req-lrt-001
	 */
	private function persistRotated(string $uuid, array $data): void {
		if (class_exists(ReadOnlyStamp::class) === false) {
			$this->persist(uuid: $uuid, data: $data);
			return;
		}

		ReadOnlyStamp::run(
			uuid: $uuid,
			properties: self::ROTATION_STAMPED_FIELDS,
			operation: fn () => $this->persist(uuid: $uuid, data: $data)
		);
	}//end persistRotated()

	/**
	 * Assign a new lead without an assignee in turn, when an administrator
	 * switched automatic lead assignment on.
	 *
	 * @param array<string, mixed> $data The deal's current data.
	 *
	 * @return array<string, mixed>|null The assigned deal, or null when nothing changes.
	 *
	 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md#requirement-new-unassigned-leads-are-assigned-in-turn-req-lrt-001
	 */
	private function rotate(array $data): ?array {
		$rotation = $this->rotation();
		if ($rotation === null || $rotation->isEnabled() === false) {
			return null;
		}

		return $rotation->assign(lead: $data);
	}//end rotate()

	/**
	 * The lead rotation, or null when it cannot be built (it is optional).
	 *
	 * @return LeadRotationServiceInterface|null
	 */
	private function rotation(): ?LeadRotationServiceInterface {
		try {
			return $this->container->get(LeadRotationServiceInterface::class);
		} catch (\Throwable) {
			return null;
		}
	}//end rotation()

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
