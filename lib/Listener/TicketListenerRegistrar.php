<?php

/**
 * Pipelinq TicketListenerRegistrar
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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for ticket numbers, terms, handler names, status changes, first response and satisfaction.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class TicketListenerRegistrar {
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
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketReferenceCreatingListener::class);
		// A new complaint is held to its answer term (the legal six weeks by default).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: ComplaintAnswerTermCreatingListener::class);
		// A ticket carries the number it is about in E.164, whoever wrote it
		// (contact-moments-phone-lookup D2).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketPhoneE164Listener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketPhoneE164Listener::class);
		// A ticket records each status it takes, with the moment, for the client's timeline (organisation-ticket-timeline).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketStatusChangesListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketStatusChangesListener::class);
		// ... and each handler it is given, by display name, for the same timeline.
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketAssignmentsListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketAssignmentsListener::class);
		(new TicketHandlingListenerRegistrar())->register(context: $context);
	}//end register()
}//end class
