<?php

/**
 * Pipelinq IntegrationListenerRegistrar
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
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Event\TimeEntryApprovedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;

/**
 * Registers the listeners for the time, POS, expense, SLA, customer contact and Mail integrations.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class IntegrationListenerRegistrar {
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
		// Shillinq WIP integration: time-entry approval dispatches a CloudEvent
		// to Shillinq (pipelinq-time-to-shillinq-wip / REQ-WIP-001). The listener
		// is idempotent and a no-op when the Shillinq app is not installed.
		$context->registerEventListener(event: TimeEntryApprovedEvent::class, listener: TimeApprovalListener::class);

		// Loyalty program: POS transaction completion fires the loyalty engine
		// (loyalty-program / REQ-LOY-002). The listener filters to posTransaction
		// entities + completed/settled/paid statuses, catches all errors, and never
		// throws so the POS flow is unaffected (REQ-LOY-002-05).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: PosTransactionCompletedListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: PosTransactionCompletedListener::class);

		// Expense → Shillinq AP voucher dispatch on status=approved transitions
		// (pipelinq-expense-to-shillinq-ap / REQ-AP-002). Listener is filtered
		// to the expense schema and idempotent on apSyncStatus=synced so a
		// re-fired update event cannot create a duplicate AP voucher.
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: ExpenseApprovalListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ExpenseApprovalListener::class);

		// SLA engine (sla-engine-and-escalation / REQ-001, REQ-003, REQ-007):
		// initialise slaStatus on tracked-object create, re-evaluate /
		// pause / resume / escalate on update. Listener exceptions are
		// swallowed (REQ-007 fail-safe).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: SlaObjectCreatedListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: SlaObjectUpdatedListener::class);

		// Integriq serves the VNG klantcontacten read and asks pipelinq for its
		// contact moments (specify-capability-rows 15.1); by name, so pipelinq boots without integriq.
		$context->registerEventListener(event: CustomerContactsQueryListener::EVENT, listener: CustomerContactsQueryListener::class);

		// On Mail's page: offer pipelinq's New ticket / New lead dialogs to OpenRegister's Mail panel (mail-new-ticket-or-lead).
		$context->registerEventListener(event: BeforeTemplateRenderedEvent::class, listener: MailCreateDialogListener::class);
		// A mail connected to a ticket or lead from that panel is filed on it, the .eml and its attachments.
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: MailConnectedListener::class);
	}//end register()
}//end class
