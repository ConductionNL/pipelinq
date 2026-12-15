<?php

/**
 * Pipelinq Listener Registrar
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
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\Pipelinq\BulkAction\FillFromKvkRegistrationListener;
use OCA\Pipelinq\Event\TimeEntryApprovedEvent;
use OCA\Pipelinq\Kernel\Contracts\BrpMutationWebhookListenerInterface;
use OCA\Pipelinq\Kernel\Contracts\NrcNotificationListenerInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;

/**
 * The Listener component's own registration: which listener handles which
 * event. Registration order is the order listeners of one event run in.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class ListenerRegistrar {
	/**
	 * Register the event listeners, in the order their handlers run.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(BrpMutationWebhookListenerInterface::class, BrpMutationWebhookListener::class);
		$context->registerServiceAlias(NrcNotificationListenerInterface::class, NrcNotificationListener::class);

		$this->registerRecordListeners(context: $context);
		$this->registerNumberListeners(context: $context);
		$this->registerIntakeListeners(context: $context);
		$this->registerFollowUpListeners(context: $context);
		$this->registerIntegrationListeners(context: $context);
		$this->registerSurveyAndErasureListeners(context: $context);

		// Marketing: portaliq relays a landing-page form submission by
		// dispatching PIPELINQ'S OWN event class, which it resolves by the
		// sourceApp on the form and class_exists()-guards (ADR-041,
		// landing-page-provisioning). The event is ours, so this is an
		// ordinary same-app registration: nothing here needs portaliq to be
		// installed, and with portaliq absent the listener simply never fires.
		$this->registerMergeListeners(context: $context);
		$this->registerArticleUsageListener(context: $context);
		$this->registerQuoteSigningListener(context: $context);
		$context->registerEventListener(event: SchemaUpdatedEvent::class, listener: SchemaChangeListener::class);
	}//end register()

	/**
	 * Register the listeners that react to a saved record: object events, client risk, portal answers, new deals and lead stages.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRecordListeners(IRegistrationContext $context): void {
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: ObjectEventListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ObjectEventListener::class);
		// A contract status change or a detractor answer recomputes the
		// client's risk at once (clients-history-summary-and-risk D2).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: ClientRiskChangeListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ClientRiskChangeListener::class);
		// A saved answer on a resident's portal question tells them, with
		// pipelinq's own message (portal-questions-in-dutch).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuestionAnsweredListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: DealCreatedListener::class);
		// Every new lead sits in a pipeline stage (pipeline-numbers-tell-the-truth).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: LeadStageCreatingListener::class);
	}//end registerRecordListeners()

	/**
	 * Register the listeners on what comes in: form-created leads, website form bindings, stage limits,
	 * Forms answers, task creators, call reviews and deal updates.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerIntakeListeners(IRegistrationContext $context): void {
		// A lead a form created gets its contact and client before it is stored
		// and its submit touchpoint once it is (decision 179: the submit creates
		// the lead itself, so nothing relays it afterwards).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: SubmittedLeadListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: SubmittedLeadListener::class);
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
		// A sent quote taken back to draft loses its sent and expiry dates (product-catalog-quoting, Recall quote for editing).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: QuoteRecallListener::class);
		// A quote the client accepted sets its lead's value to the quote subtotal (product-catalog-quoting, Accept quote updates lead).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuoteAcceptedLeadValueListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuoteNotificationListener::class);
		// A quote sent to the client is dated: sent today, expiring after the admin's quote days (product-catalog-quoting, Send quote to client).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: QuoteSendDatesListener::class);
		// Two variants of one product never share their values or their code,
		// from any screen (specify-capability-rows 29.1).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: ProductVariantGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: ProductVariantGuard::class);
		// A template a scheduled mailing uses cannot be deleted, from any screen
		// (marketing-mail-templates REQ-MMT-001).
		$context->registerEventListener(event: ObjectDeletingEvent::class, listener: TemplateInUseGuard::class);
		// A Nextcloud Forms answer creates the object its binding names (Q6).
		// Forms is optional; a `::class` string does not autoload, and the guard
		// keeps an instance without Forms from registering anything.
		if (class_exists(FormsSubmissionListener::EVENT) === true) {
			$context->registerEventListener(event: FormsSubmissionListener::EVENT, listener: FormsSubmissionListener::class);
		}
		// A call that integriq's telephony adapter reports is mirrored (kcc-agent-panel).
		// Integriq is optional; the guard keeps an instance without it from
		// registering anything.
		if (class_exists(CallEventListener::EVENT) === true) {
			$context->registerEventListener(event: CallEventListener::EVENT, listener: CallEventListener::class);
		}
		// A new task records who created it (round3-review-points).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TaskCreatedByCreatingListener::class);
		// A call review carries its weighted total and, once every coaching
		// point is agreed, the agreed status, whoever saved it
		// (contact-moments-call-review D3).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: CallReviewSaveListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: CallReviewSaveListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: DealUpdatedListener::class);
	}//end registerIntakeListeners()

	/**
	 * Register the listeners that follow up a change: cancelled events, availability cache expiry and the Berichtenbox bridge.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerFollowUpListeners(IRegistrationContext $context): void {
		// A cancelled campaign event tells everyone with a place or on the
		// waiting list, in the deferred job (marketing-events, task 3.1).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: EventCancelledListener::class);
		// A changed resource or service expires the cached availability it
		// made wrong, for every writer (appointment-booking, REQ-APT-015).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		$context->registerEventListener(event: ObjectDeletedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		// Burgerportaal / MijnOverheid Berichtenbox bridge:
		// listen for zaak status transitions and queue an outbound
		// Berichtenbox message via BerichtenboxService
		// (burgerportaal-mijnoverheid-bridge / REQ-OUTBOUND-001).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: BerichtenboxZaakStatusListener::class);
	}//end registerFollowUpListeners()

	/**
	 * Register the listeners that hand work to other engines: Shillinq WIP and AP, loyalty and the SLA engine.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerIntegrationListeners(IRegistrationContext $context): void {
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
	}//end registerIntegrationListeners()

	/**
	 * Register the satisfaction survey and contact erasure listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerSurveyAndErasureListeners(IRegistrationContext $context): void {
		// Satisfaction surveys (customer-satisfaction-closed-loop): a ticket
		// that reaches a status an enabled survey rule names gets its
		// invitations written, in the deferred job (pipelinq#2072). Created as
		// well as updated, because a ticket can be logged already closed.
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: SurveyDispatchListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: SurveyDispatchListener::class);

		// Contact erasure keeps the opt-out in integriq (opt-out-before-send REQ-CII-005).
		// An API delete is a soft delete, which OpenRegister reports as an update
		// (erase-on-soft-delete REQ-CII-008); the purge is the deleted event.
		$context->registerEventListener(event: ObjectDeletedEvent::class, listener: ContactErasedListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ContactErasedListener::class);
	}//end registerSurveyAndErasureListeners()

	/**
	 * Register the listeners that stamp a number on a new record: a request or
	 * complaint gets its reference ("PQ-2026-0402"), a quote its number
	 * ("OFF-2026-0042").
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerNumberListeners(IRegistrationContext $context): void {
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
		// A ticket keeps its handler's first name, never the uid, for the client portal (client-request-handler).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketHandlerNameListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketHandlerNameListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TicketFirstResponseListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: TicketSatisfactionListener::class);
		// A ticket keeps a client-safe summary of its agreed term, for the client portal (client-request-agreement).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketAgreementListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketAgreementListener::class);
		// A ticket keeps the names of its client's contacts who follow it, for the client portal (client-request-followers).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketFollowerNamesListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketFollowerNamesListener::class);
		// A ticket keeps what it belongs to as words, never uuids, for the client portal (client-request-relations).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketRelationsListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketRelationsListener::class);
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: QuoteNumberCreatingListener::class);
		// A quote made on a lead takes the lead's client and contact (product-catalog-quoting, Create a quote from a lead).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: QuoteFromLeadCreatingListener::class);
		// A client's identifiers keep their schemes' formats on every write (clients-registry-numbers-and-enrichment D2).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: ClientIdentifierFormatGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: ClientIdentifierFormatGuard::class);
		// A relationship points at another party, of the kinds its type accepts (relations-that-travel-and-what-they-expose 2.3).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: RelationshipEndsGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: RelationshipEndsGuard::class);
		// The Fill in from KvK bulk action (clients-registry-numbers-and-enrichment D4); by name, so pipelinq boots without OpenRegister.
		$context->registerEventListener(event: 'OCA\\OpenRegister\\Event\\BulkActionRegistrationEvent', listener: FillFromKvkRegistrationListener::class);
		// A quote's totals and a lead's value follow their lines (line-totals-roll-up).
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $lineEvent) {
			$context->registerEventListener(event: $lineEvent, listener: LineTotalsListener::class);
		}

		// A till line gets its VAT and total from the server before it is stored (till-server-priced-lines).
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $lineEvent) {
			$context->registerEventListener(event: $lineEvent, listener: PosLinePricingListener::class);
			// A lead line takes its price from the client's price lists unless it was typed (products-price-lists D3, D4).
			$context->registerEventListener(event: $lineEvent, listener: LeadLinePricingListener::class);
			// A quote line stores its own total, however it was written (product-catalog-quoting, Line item discount calculation).
			$context->registerEventListener(event: $lineEvent, listener: QuoteLineTotalListener::class);
		}
	}//end registerNumberListeners()

	/**
	 * Register the listeners of an OpenRegister merge: the downstream sync after a
	 * merge or reversal (REQ-MDM-004, ADR-041 event-not-RPC propagation), the
	 * stamp that says where a merged-away client or contact went, and the guard
	 * that keeps it read-only.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerMergeListeners(IRegistrationContext $context): void {
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: ObjectsMergedSyncListener::class);
		// Before the stamp listener: a reversal reads the moved rows before the stamp is cleared.
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: ClientMergeReferenceListener::class);
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: MergedAwayRecordListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: MergedAwayRecordGuard::class);
	}//end registerMergeListeners()

	/**
	 * Portaliq asks where a marketing article is used; pipelinq answers for its
	 * templates, blasts and social posts (marketing-articles-move-to-portaliq).
	 * Registered by name: portaliq's autoloader does not exist yet when
	 * pipelinq registers, so the listener checks the class at dispatch.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerArticleUsageListener(IRegistrationContext $context): void {
		$context->registerEventListener(event: ArticleUsageListener::EVENT, listener: ArticleUsageListener::class);
	}//end registerArticleUsageListener()

	/**
	 * Filinq reports how a quote's signing ended; pipelinq writes it on the
	 * quote (capability row portal-sign). Registered by name: without filinq
	 * the event is never dispatched.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	private function registerQuoteSigningListener(IRegistrationContext $context): void {
		$context->registerEventListener(event: QuoteSigningConcludedListener::EVENT, listener: QuoteSigningConcludedListener::class);
	}//end registerQuoteSigningListener()
}//end class
