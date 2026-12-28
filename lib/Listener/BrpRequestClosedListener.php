<?php

/**
 * Pipelinq BrpRequestClosedListener.
 *
 * Starts the retention period of the BRP persons fetched for a request when
 * that request reaches a closed status, and stops it when the request reopens.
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
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Service\BrpRequestClosureRetention;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A ticket entering a closed status starts the retention of its BRP persons; leaving one stops it.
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
	 * Key of this handler's reopen entries, kept apart so a quick close and reopen both run.
	 *
	 * @var string
	 */
	private const REOPEN_KEY = 'brp-request-reopened';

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
	 * @param ObjectServiceInterface    $objectService    OpenRegister's ObjectService.
	 * @param IAppConfig                $appConfig        App configuration.
	 * @param ListenerDeferralService   $deferral         Queues the deferred work.
	 * @param LoggerInterface           $logger           PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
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
		if (($event instanceof ObjectCreatedEvent) === true || ($event instanceof ObjectUpdatedEvent) === true) {
			$this->queue(event: $event);
		}
	}//end handle()

	/**
	 * Queue the ticket of the event when the event closed it.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The object event.
	 *
	 * @return void
	 */
	private function queue(ObjectCreatedEvent|ObjectUpdatedEvent $event): void {
		try {
			$entry = $this->closingEntry(event: $event);
			if ($entry !== null) {
				$this->deferral->defer(jobClass: DeferredObjectListenerJob::class, entry: $entry, dedupeKey: $this->dedupeKey(entry: $entry));
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'BrpRequestClosedListener: the BRP retention could not be queued; the ticket is unaffected',
				context: ['exception' => $e->getMessage()]
			);
		}
	}//end queue()

	/**
	 * The dedupe key of a queued entry; a reopen has its own, so a quick close and reopen both run.
	 *
	 * @param array<string, mixed> $entry The queued entry.
	 *
	 * @return string
	 */
	private function dedupeKey(array $entry): string {
		$handler = self::HANDLER_KEY;
		if (($entry['reopened'] ?? false) === true) {
			$handler = self::REOPEN_KEY;
		}

		return $handler . '|' . $entry['uuid'];
	}//end dedupeKey()

	/**
	 * Set the retention date of the closed ticket's BRP persons, or clear it for a reopened one.
	 *
	 * @param array<string, mixed> $entry The queued entry: uuid and closedAt, or uuid and reopened.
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
		if (($entry['reopened'] ?? false) === true) {
			$retention->clear(requestUuid: (string)($entry['uuid'] ?? ''));
			return;
		}

		$retention->apply(
			requestUuid: (string)($entry['uuid'] ?? ''),
			closedAt: (string)($entry['closedAt'] ?? '')
		);
	}//end runDeferredWork()

	/**
	 * The entry to queue when the event closes or reopens a ticket, else null.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The object event.
	 *
	 * @return array{handler: string, uuid: string, closedAt?: string, reopened?: bool}|null
	 */
	private function closingEntry(ObjectCreatedEvent|ObjectUpdatedEvent $event): ?array {
		[$entity, $before] = $this->savedState(event: $event);

		if ($this->reopens(entity: $entity, before: $before) === true) {
			return ['handler' => self::HANDLER_KEY, 'uuid' => (string)$entity->getUuid(), 'reopened' => true];
		}

		if ($this->closes(entity: $entity, before: $before) === false) {
			return null;
		}

		return ['handler' => self::HANDLER_KEY, 'uuid' => (string)$entity->getUuid(), 'closedAt' => $this->closedAt(data: $entity->getObject())];
	}//end closingEntry()

	/**
	 * Whether the saved object is a ticket that this save closed.
	 *
	 * @param object               $entity The saved object.
	 * @param array<string, mixed> $before The object before the save, empty when it was created.
	 *
	 * @return bool
	 */
	private function closes(object $entity, array $before): bool {
		return (string)$entity->getUuid() !== ''
			&& $this->isTicket(schemaId: (string)$entity->getSchema()) === true
			&& $this->justClosed(data: $entity->getObject(), before: $before) === true;
	}//end closes()

	/**
	 * The saved object and its data before the save, empty when it was created.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The object event.
	 *
	 * @return array{0: object, 1: array<string, mixed>}
	 */
	private function savedState(ObjectCreatedEvent|ObjectUpdatedEvent $event): array {
		if ($event instanceof ObjectUpdatedEvent) {
			return [$event->getNewObject(), ($event->getOldObject()?->getObject() ?? [])];
		}

		return [$event->getObject(), []];
	}//end savedState()

	/**
	 * Whether the saved object is a ticket that this save moved out of a closed status.
	 *
	 * @param object               $entity The saved object.
	 * @param array<string, mixed> $before The object before the save, empty when it was created.
	 *
	 * @return bool
	 */
	private function reopens(object $entity, array $before): bool {
		return $before !== []
			&& (string)$entity->getUuid() !== ''
			&& $this->isTicket(schemaId: (string)$entity->getSchema()) === true
			&& $this->isClosedStatus(data: $before) === true
			&& $this->isClosedStatus(data: $entity->getObject()) === false;
	}//end reopens()

	/**
	 * Whether the ticket data holds a closed status.
	 *
	 * @param array<string, mixed> $data The ticket.
	 *
	 * @return bool
	 */
	private function isClosedStatus(array $data): bool {
		return in_array(trim((string)($data['status'] ?? '')), self::CLOSED_STATUSES, true);
	}//end isClosedStatus()

	/**
	 * When the ticket closed: its resolvedAt, else now.
	 *
	 * @param array<string, mixed> $data The ticket.
	 *
	 * @return string An ATOM date.
	 */
	private function closedAt(array $data): string {
		$closedAt = trim((string)($data['resolvedAt'] ?? ''));
		if ($closedAt === '') {
			$closedAt = gmdate(format: DATE_ATOM);
		}

		return $closedAt;
	}//end closedAt()

	/**
	 * Whether the schema is the configured ticket schema.
	 *
	 * @param string $schemaId The object's schema id.
	 *
	 * @return bool
	 */
	private function isTicket(string $schemaId): bool {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');

		return $ticketSchema !== '' && $schemaId === $ticketSchema;
	}//end isTicket()

	/**
	 * Whether the ticket is closed now and was not before.
	 *
	 * @param array<string, mixed> $data   The ticket now.
	 * @param array<string, mixed> $before The ticket before the save, empty when it was created.
	 *
	 * @return bool
	 */
	private function justClosed(array $data, array $before): bool {
		return $this->isClosedStatus(data: $data) === true && $this->isClosedStatus(data: $before) === false;
	}//end justClosed()
}//end class
