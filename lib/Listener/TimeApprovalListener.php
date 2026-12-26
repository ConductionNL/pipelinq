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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqWipServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WipSyncNotifierInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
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
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private ShillinqWipServiceInterface $wipService,
		private WipSyncNotifierInterface $notifier,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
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
	public function handle(Event $event): void {
		if (($event instanceof TimeEntryApprovedEvent) === false) {
			return;
		}

		if ($this->wipService->shouldDispatch() === false) {
			// REQ-WIP-001 missing-webhook-URL scenario: no dispatch, no notification.
			return;
		}

		$uuid = $event->getTimeEntryUuid();
		$data = $event->getTimeEntry();

		// Idempotency: never re-dispatch an already-synced entry (REQ-WIP-001 idempotent scenario).
		if (($data['wipSyncStatus'] ?? null) === 'synced') {
			return;
		}

		// Mark pending and persist before the dispatch begins (REQ-WIP-002).
		$data['wipSyncStatus'] = 'pending';
		$this->persist(uuid: $uuid, data: $data);

		$success = $this->wipService->dispatchWipEvent(
			timeEntry: $data,
			approvedBy: $event->getApprovedBy(),
			approvedAt: $event->getApprovedAt()
		);

		if ($success === true) {
			$data['wipSyncStatus'] = 'synced';
			$data['wipSyncedAt'] = $this->wipService->now();
			$this->persist(uuid: $uuid, data: $data);
			return;
		}

		// Dispatch failed after retries (REQ-WIP-003): mark failed and notify admins.
		$data['wipSyncStatus'] = 'failed';
		$this->persist(uuid: $uuid, data: $data);
		$this->notifier->notifyFailure(
			title: (string)($data['title'] ?? ''),
			uuid: $uuid
		);
	}//end handle()
}//end class
