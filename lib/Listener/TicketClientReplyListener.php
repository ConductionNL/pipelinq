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
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Listener\Support\DefersObjectWork;
use OCA\Pipelinq\Service\Support\TicketClientReplyWork;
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
	use TicketClientReplyWork;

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
	 * @param ListenerDeferralService          $deferral         Runs the write after the reply's save.
	 * @param LoggerInterface                  $logger           Logs a reply that could not be queued.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param IAppConfig                       $appConfig        The app configuration (ticket schema).
	 * @param ObjectServiceInterface           $objectService    Reads and saves the answered ticket.
	 */
	public function __construct(
		private readonly ListenerDeferralService $deferral,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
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
		$created = null;
		if ($event instanceof ObjectCreatedEvent) {
			$created = $event->getObject();
		}

		if ($created !== null) {
			$this->deferSafely(
				reader: fn (): ?array => $this->entryFor(entity: $created),
				failure: 'TicketClientReplyListener: the answered ticket could not be queued; the reply is unaffected'
			);
		}
	}//end handle()
}//end class
