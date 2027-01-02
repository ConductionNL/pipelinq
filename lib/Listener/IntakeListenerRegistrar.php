<?php

/**
 * Pipelinq IntakeListenerRegistrar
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
 * Registers the listeners for what comes in: form-created leads, website form bindings, stage limits and task claims.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class IntakeListenerRegistrar {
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
		// A lead a form created gets its contact and client before it is stored
		// and its submit touchpoint once it is (decision 179: the submit creates
		// the lead itself, so nothing relays it afterwards).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: SubmittedLeadListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: SubmittedLeadListener::class);
		// A ticket a web form created names the contact and client its reporter
		// already is, so the client's portal shows it (ticket-links-known-sender).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: SubmittedTicketListener::class);
		// A published website form is checked against its destination on every
		// save, and refused on any finding (website-forms-submit-into-tickets,
		// decisions 179 and 181 Q9).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: WebFormBindingListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: WebFormBindingListener::class);
		// A pipeline stage with a limit refuses one item more, from any screen
		// (pipeline-stage-limit).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: StageLimitGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: StageLimitGuard::class);
		// A lead moved to a stage with a probability takes it (pipeline 43-45).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: LeadStageProbabilityListener::class);
		// A lead moved to another stage takes the status that stage stands for (lead-management 33-36).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: LeadStageStatusListener::class);
		// A task that is claimed becomes the claimer's and leaves the team inbox (callback-management, Claim group task).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TaskClaimAssigneeListener::class);
		// A task planned for a colleague tells them, with deadline and client (callback-management, Notification on task assignment).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TaskAssignedListener::class);
		// A reopened task gets a new deadline and a 'heropend' attempt (callback-management, Reopen a completed task).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TaskReopenListener::class);
	}//end register()
}//end class
