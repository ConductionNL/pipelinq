<?php

/**
 * Pipelinq TicketFirstResponseListener.
 *
 * Records on a ticket the moment the organisation first answered it in the
 * portal conversation, so the client portal can show how fast it was answered.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * On the creation of an outbound portal interaction (`ticketType` interaction,
 * `channel` portal, `direction` not inbound) that answers a ticket
 * (`parentTicket`), queues that ticket; the deferred work writes the reply's
 * moment to the ticket's `firstResponseAt` when the ticket holds none yet.
 * No actor and no message text are copied.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
 */
class TicketFirstResponseListener implements IEventListener, DeferredObjectWork {

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'ticket-first-response';

	/**
	 * The ticket property that holds the first answer's moment.
	 *
	 * @var string
	 */
	public const FIELD = 'firstResponseAt';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads and saves the answered ticket.
	 * @param IAppConfig              $appConfig     The app configuration (register, ticket schema).
	 * @param ListenerDeferralService $deferral      Runs the write after the reply's save.
	 * @param ITimeFactory            $time          The clock that dates the reply.
	 * @param LoggerInterface         $logger        Logs a ticket that could not be stamped.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ListenerDeferralService $deferral,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the answered ticket when an outbound portal reply is created.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		try {
			$entry = $this->entryFor(entity: $event->getObject());
			if ($entry === null) {
				return;
			}

			$this->deferral->defer(
				jobClass: DeferredObjectListenerJob::class,
				entry: $entry,
				dedupeKey: self::HANDLER_KEY . '|' . $entry['uuid']
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketFirstResponseListener: the first answer could not be queued; the reply is unaffected',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Write `firstResponseAt` on the answered ticket when it has none.
	 *
	 * At-least-once safe: a ticket that already holds a moment is left alone,
	 * so a repeated or later entry never moves it.
	 *
	 * @param array<string, mixed> $entry The deferred entry (uuid, schema, at).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$uuid     = (string)($entry['uuid'] ?? '');
		$schema   = (string)($entry['schema'] ?? '');
		$at       = (string)($entry['at'] ?? '');
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($uuid === '' || $schema === '' || $at === '' || $register === '') {
			return;
		}

		try {
			$ticket = $this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema));
			if ($ticket === null) {
				return;
			}

			$data = (array)$ticket->getObject();
			if (is_string($data[self::FIELD] ?? null) === true && trim($data[self::FIELD]) !== '') {
				return;
			}

			$data[self::FIELD] = $at;
			$this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketFirstResponseListener: the first answer could not be written on the ticket',
				['uuid' => $uuid, 'exception' => $e->getMessage()]
			);
		}//end try
	}//end runDeferredWork()

	/**
	 * The deferral entry for a created object that answers a ticket, or null.
	 *
	 * @param mixed $entity The created object entity.
	 *
	 * @return array<string, string>|null The entry (handler, uuid, schema, at).
	 */
	private function entryFor(mixed $entity): ?array {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return null;
		}

		$reply  = (array)$entity->getObject();
		$parent = $reply['parentTicket'] ?? null;
		if (is_string($parent) === false || trim($parent) === '') {
			return null;
		}

		if (($reply['ticketType'] ?? null) !== 'interaction'
			|| ($reply['channel'] ?? null) !== 'portal'
			|| ($reply['direction'] ?? null) === 'inbound'
		) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid'    => trim($parent),
			'schema'  => $ticketSchema,
			'at'      => $this->momentOf(),
		];
	}//end entryFor()

	/**
	 * The reply's moment: now, since ObjectCreatedEvent fires right after the
	 * reply's save (the deferred write runs later, so the moment is taken here).
	 *
	 * @return string The moment, ISO 8601.
	 */
	private function momentOf(): string {
		return $this->time->getDateTime()->format(DateTimeInterface::ATOM);
	}//end momentOf()
}//end class
