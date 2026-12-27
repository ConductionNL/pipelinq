<?php

/**
 * Pipelinq TicketClientReplyListener.
 *
 * Hands a ticket that waits on the client back to its handler when the client
 * replies to it in the portal, so the portal stops showing it as waiting.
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
 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Listener\Support\DefersObjectWork;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * On the creation of an inbound portal interaction (`ticketType` interaction,
 * `channel` portal, `direction` inbound) that answers a ticket (`parentTicket`),
 * queues that ticket; the deferred work moves it from `awaiting_customer` to
 * `in_progress` (the lifecycle's `resume`), but only when the reply and the
 * ticket belong to the same client. Any other status is left alone.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
 */
class TicketClientReplyListener implements IEventListener, DeferredObjectWork {
	use DefersObjectWork;

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'ticket-client-reply';

	/**
	 * The status of a ticket that waits on the client.
	 *
	 * @var string
	 */
	public const WAITING = 'awaiting_customer';

	/**
	 * The status a client's reply hands the ticket back in.
	 *
	 * @var string
	 */
	public const RESUMED = 'in_progress';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface           $objectService    Reads and saves the answered ticket.
	 * @param IAppConfig                       $appConfig        The app configuration (ticket schema).
	 * @param ListenerDeferralService          $deferral         Runs the write after the reply's save.
	 * @param LoggerInterface                  $logger           Logs a reply that could not be queued.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ListenerDeferralService $deferral,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Queue the answered ticket of a client's portal reply.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$this->deferSafely(
			reader: fn (): ?array => $this->entryFor(entity: $event->getObject()),
			failure: 'TicketClientReplyListener: the answered ticket could not be queued; the reply is unaffected'
		);
	}//end handle()

	/**
	 * Resume the queued ticket when it still waits on the reply's client. A
	 * failure is logged by the deferral job; the reply itself is already saved.
	 *
	 * @param array<string, mixed> $entry The queued entry (uuid, schema, client).
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
	 *
	 * @return void
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$register = $this->registerResolver->resolve();
		$target   = ['uuid' => (string)($entry['uuid'] ?? ''), 'schema' => (string)($entry['schema'] ?? ''), 'register' => $register];
		if (in_array('', $target, true) === true) {
			return;
		}

		$this->resume(target: $target, client: (string)($entry['client'] ?? ''));
	}//end runDeferredWork()

	/**
	 * Save the ticket as resumed when it waits on this client.
	 *
	 * @param array<string, string> $target The ticket's uuid, schema and register.
	 * @param string                $client The client the reply was filed for.
	 *
	 * @return void
	 */
	private function resume(array $target, string $client): void {
		$ticket = $this->objectService->find(id: $target['uuid'], options: new ObjectFindOptions(register: $target['register'], schema: $target['schema']));
		$data   = (array)($ticket?->getObject() ?? []);
		if (($data['status'] ?? null) !== self::WAITING || $client === '' || ($data['client'] ?? null) !== $client) {
			return;
		}

		$data['status'] = self::RESUMED;
		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']), uuid: $target['uuid'])
		);
	}//end resume()

	/**
	 * The deferral entry for a client's portal reply, or null for anything else.
	 *
	 * @param mixed $entity The created object.
	 *
	 * @return array<string, string>|null
	 */
	private function entryFor(mixed $entity): ?array {
		$schema = $this->ticketSchemaOf(entity: $entity);
		$reply  = (array)$entity->getObject();
		$parent = trim((string)($reply['parentTicket'] ?? ''));
		if ($schema === null || $parent === '' || self::isClientReply(reply: $reply) === false) {
			return null;
		}

		return ['handler' => self::HANDLER_KEY, 'uuid' => $parent, 'schema' => $schema, 'client' => (string)($reply['client'] ?? '')];
	}//end entryFor()

	/**
	 * The configured ticket schema when the object is a ticket, else null.
	 *
	 * @param mixed $entity The created object.
	 *
	 * @return string|null
	 */
	private function ticketSchemaOf(mixed $entity): ?string {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		return $schema;
	}//end ticketSchemaOf()

	/**
	 * Whether the object is the client's own message in the portal conversation.
	 *
	 * @param array<string, mixed> $reply The created object's data.
	 *
	 * @return bool
	 */
	private static function isClientReply(array $reply): bool {
		return ($reply['ticketType'] ?? null) === 'interaction'
			&& ($reply['channel'] ?? null) === 'portal'
			&& ($reply['direction'] ?? null) === 'inbound';
	}//end isClientReply()
}//end class
