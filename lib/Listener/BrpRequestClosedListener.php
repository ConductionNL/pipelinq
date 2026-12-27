<?php

/**
 * Pipelinq BrpRequestClosedListener.
 *
 * Starts the retention period of the BRP persons fetched for a request when
 * that request reaches a closed status.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Service\BrpRequestClosureRetention;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A ticket entering a closed status starts the retention of its BRP persons.
 *
 * The listener only queues the work; the deferred job follows the ticket's
 * lookups to their persons (ADR-078).
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */
class BrpRequestClosedListener implements IEventListener, DeferredObjectWork {

	/**
	 * Key of this handler in the deferred-work registry.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'brp-request-closed';

	/**
	 * App-config key for the days a BRP person is kept after its request closes.
	 *
	 * The admin page already saves it (BrpAdminController, `retentionDays`), as a string.
	 *
	 * @var string
	 */
	public const DAYS_KEY = 'brp.retention_days';

	/**
	 * Statuses that close a ticket, as the SLA engine counts them.
	 *
	 * @var list<string>
	 */
	private const CLOSED_STATUSES = ['resolved', 'completed', 'closed', 'handled'];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapServiceInterface $schemaMapService Schema to entity-type map.
	 * @param ObjectServiceInterface    $objectService    OpenRegister's ObjectService.
	 * @param IAppConfig                $appConfig        App configuration.
	 * @param ListenerDeferralService   $deferral         Queues the deferred work.
	 * @param LoggerInterface           $logger           PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapServiceInterface $schemaMapService,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ListenerDeferralService $deferral,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the retention work when a ticket has just closed.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false
			&& ($event instanceof ObjectUpdatedEvent) === false
		) {
			return;
		}

		try {
			$entry = $this->closingEntry(event: $event);
			if ($entry !== null) {
				$this->deferral->defer(
					jobClass: DeferredObjectListenerJob::class,
					entry: $entry,
					dedupeKey: self::HANDLER_KEY . '|' . $entry['uuid']
				);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'BrpRequestClosedListener: the BRP retention could not be queued; the ticket is unaffected',
				context: ['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Set the retention date of the closed ticket's BRP persons.
	 *
	 * @param array<string, mixed> $entry The queued entry: uuid and closedAt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$retention = new BrpRequestClosureRetention(
			objects: $this->objectService,
			days: (int)$this->appConfig->getValueString(AppIdentity::APP_ID, self::DAYS_KEY, (string)BrpRequestClosureRetention::DEFAULT_DAYS),
			logger: $this->logger
		);
		$retention->apply(
			requestUuid: (string)($entry['uuid'] ?? ''),
			closedAt: (string)($entry['closedAt'] ?? '')
		);
	}//end runDeferredWork()

	/**
	 * The entry to queue when the event closes a ticket, else null.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The object event.
	 *
	 * @return array{handler: string, uuid: string, closedAt: string}|null
	 */
	private function closingEntry(ObjectCreatedEvent|ObjectUpdatedEvent $event): ?array {
		$entity         = $event->getObject();
		$previousStatus = '';
		if ($event instanceof ObjectUpdatedEvent) {
			$entity   = $event->getNewObject();
			$previous = $event->getOldObject();
			if ($previous !== null) {
				$previousStatus = trim((string)($previous->getObject()['status'] ?? ''));
			}
		}

		if ($this->schemaMapService->resolveEntityType(schemaId: (string)$entity->getSchema()) !== 'ticket') {
			return null;
		}

		$data   = $entity->getObject();
		$status = trim((string)($data['status'] ?? ''));
		$uuid   = (string)$entity->getUuid();
		if ($uuid === '' || in_array($status, self::CLOSED_STATUSES, true) === false || in_array($previousStatus, self::CLOSED_STATUSES, true) === true) {
			return null;
		}

		$closedAt = trim((string)($data['resolvedAt'] ?? ''));
		if ($closedAt === '') {
			$closedAt = gmdate(format: DATE_ATOM);
		}

		return ['handler' => self::HANDLER_KEY, 'uuid' => $uuid, 'closedAt' => $closedAt];
	}//end closingEntry()
}//end class
