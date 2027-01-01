<?php

/**
 * Pipelinq TimeApprovalListener.
 *
 * Dispatches an approved time entry to the Shillinq Work-In-Progress (WIP)
 * ledger and records the outcome on the entry's wipSyncStatus /
 * wipSyncedAt fields.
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
 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Event\TimeEntryApprovedEvent;
use OCA\Pipelinq\Kernel\Contracts\ShillinqWipServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WipSyncNotifierInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Listener that dispatches an approved time entry to the Shillinq WIP ledger.
 *
 * Idempotent: a time entry already marked wipSyncStatus = synced is skipped
 * so a re-fired approval event cannot create a duplicate WIP entry.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-001
 */
class TimeApprovalListener implements IEventListener {
	use ResolvesRegister;
	use ConfiguredSchemaObjectWrite;

	/**
	 * App-config key of the schema the handled objects live in.
	 *
	 * @var string
	 */
	private const OBJECT_SCHEMA_KEY = 'timeEntry_schema';

	/**
	 * Log line when saving the object fails.
	 *
	 * @var string
	 */
	private const PERSIST_FAILURE_MESSAGE = 'Pipelinq: failed to persist time entry WIP sync status';

	/**
	 * Constructor.
	 *
	 * @param ShillinqWipServiceInterface $wipService The Shillinq WIP dispatch service.
	 * @param WipSyncNotifierInterface $notifier The admin failure notifier.
	 * @param ContainerInterface $container The DI container (OpenRegister ObjectService lookup).
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ShillinqWipServiceInterface $wipService,
		private WipSyncNotifierInterface $notifier,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a TimeEntryApprovedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-001
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof TimeEntryApprovedEvent) === false) {
			return;
		}

		if ($this->wipService->shouldDispatch() === false) {
			// REQ-WIP-001 missing-webhook-URL scenario: no dispatch, no notification.
			return;
		}

		$this->syncEntry(event: $event);
	}//end handle()

	/**
	 * Dispatch the approved entry as a WIP event, recording pending, synced or failed on the entry.
	 *
	 * @param TimeEntryApprovedEvent $event The approval.
	 *
	 * @return void
	 */
	private function syncEntry(TimeEntryApprovedEvent $event): void {
		$data = $event->getTimeEntry();

		// Idempotency: never re-dispatch an already-synced entry (REQ-WIP-001 idempotent scenario).
		if (($data['wipSyncStatus'] ?? null) === 'synced') {
			return;
		}

		// Mark pending and persist before the dispatch begins (REQ-WIP-002).
		$uuid = $event->getTimeEntryUuid();
		$data['wipSyncStatus'] = 'pending';
		$this->persist(uuid: $uuid, data: $data);

		if ($this->dispatched(event: $event, data: $data) === true) {
			$this->markSynced(uuid: $uuid, data: $data);
			return;
		}

		$this->markFailed(uuid: $uuid, data: $data);
	}//end syncEntry()

	/**
	 * Send the WIP event for the entry, with who approved it and when.
	 *
	 * @param TimeEntryApprovedEvent $event The approval.
	 * @param array<string, mixed>   $data  The entry, marked pending.
	 *
	 * @return bool Whether the dispatch succeeded.
	 */
	private function dispatched(TimeEntryApprovedEvent $event, array $data): bool {
		return $this->wipService->dispatchWipEvent(
			timeEntry: $data,
			approvedBy: $event->getApprovedBy(),
			approvedAt: $event->getApprovedAt()
		);
	}//end dispatched()

	/**
	 * Record a successful dispatch on the entry, with its moment.
	 *
	 * @param string               $uuid The entry uuid.
	 * @param array<string, mixed> $data The entry.
	 *
	 * @return void
	 */
	private function markSynced(string $uuid, array $data): void {
		$data['wipSyncStatus'] = 'synced';
		$data['wipSyncedAt'] = $this->wipService->now();
		$this->persist(uuid: $uuid, data: $data);
	}//end markSynced()

	/**
	 * Record a dispatch that failed after its retries, and tell the admins (REQ-WIP-003).
	 *
	 * @param string               $uuid The entry uuid.
	 * @param array<string, mixed> $data The entry.
	 *
	 * @return void
	 */
	private function markFailed(string $uuid, array $data): void {
		$data['wipSyncStatus'] = 'failed';
		$this->persist(uuid: $uuid, data: $data);
		$this->notifier->notifyFailure(title: (string)($data['title'] ?? ''), uuid: $uuid);
	}//end markFailed()
}//end class
