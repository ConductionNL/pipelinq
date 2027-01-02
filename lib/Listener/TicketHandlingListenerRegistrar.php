<?php

/**
 * Pipelinq TicketHandlingListenerRegistrar
 *
 * @category  Listener
 * @package   OCA\Pipelinq\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for resolution, take-on, handler names, first response, satisfaction and agreement summaries.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class TicketHandlingListenerRegistrar {
	/**
	 * Register the listeners, in the order their handlers run.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		// A ticket records when it was resolved, for the client's agreed resolution times (board conduction/PtTickets).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketResolvedAtListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketResolvedAtListener::class);
		// Taking a ticket on unassigned puts the person who takes it on it, before its handler name is read (mail-to-ticket-links).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketTakeOnListener::class);
		// A ticket keeps its handler's first name, never the uid, for the client portal (client-request-handler).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketHandlerNameListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketHandlerNameListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TicketFirstResponseListener::class);
		// A client's portal reply hands a ticket that waits on them back to the handler (portal-reply-resumes-ticket).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TicketClientReplyListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TicketSatisfactionListener::class);
		// A ticket keeps a client-safe summary of its agreed term, for the client portal (client-request-agreement).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketAgreementListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketAgreementListener::class);
	}//end register()
}//end class
