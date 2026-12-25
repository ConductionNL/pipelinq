// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// V2 component registry for pipelinq.
//
// Every entry here corresponds to a manifest `type: "custom"` page, a
// dashboard widget rendered via a `slots` mapping, or a
// `headerComponent` / `actionsComponent` override on a typed page.
//
// Recognised kinds: page, modal, widget, form-field, cell-renderer
//
// Resolution order (v2 renderer):
//   1. Built-in page types   (CnIndexPage, CnDetailPage, CnDashboardPage, …)
//   2. Built-in widget types (version-info, register-mapping, …)
//   3. registry (this file)  ← consumer-injected components
//   4. customComponents      ← v1 fallback, kept during transition
//
// See:
//   - openspec/changes/pipelinq-manifest-v1/design.md
//   - hydra/openspec/architecture/adr-036-manifest-v2.md

// --- Shillinq time-intake billing handoff (time-billing-handoff-emit): the
//     real emit side of the delegated time-approval-workflow. Self-fetches
//     its availability endpoint and falls back to the existing Shillinq
//     deep-link — same self-fetching-by-props pattern as the sections above. ---
import * as NextcloudVue from '@conduction/nextcloud-vue'
import { lazyComponent } from '@conduction/nextcloud-vue'
// BookingDetail is now a declarative type:"detail" page (pipelinq-pos-mdm-detail-
// declarative); its array-on-object tables + computed timeline + notes editor
// stay in the page body via this kind:'section', and its TIME-WINDOW-gated admin
// actions are the page's actionsComponent.
// --- Client / Contact 360 detail sub-features (pipelinq-client-contact-detail-
//     declarative). The ClientDetail / ContactDetail monolithic page-host views
//     are gone — the pages are declarative type:"detail" manifest entries whose
//     identity/account fields auto-render in the body, KPI chips come from
//     `summaryAggregates`, related lists from `relatedCollections`, the parent-
//     org link from `relationLinks`, and these rich sub-features stay in the
//     page body via `bodyWidgets` (kind:'section'). Each reads the live object
//     via props (token-resolved `@objectId`) — no page host needed. ---
// --- Billing categories (billable-categories-and-tags): list view with a
//     bespoke color-swatch + DBA / active badge column layout the
//     declarative type:"index" page cannot express. Donut widget for the
//     dashboard (hours per billing category) registered as a slot. ---
// --- Mailing-list memberships (marketing-lists-and-double-opt-in). One
//     kind:'section' bound either to a list (the mailing list detail page) or
//     to a contact (the contact detail page): the row is the same row read
//     from two directions, and a state that means "not reachable" must not
//     look reachable in one of them. Not a declarative object-list widget,
//     because a membership is read through its STATE and needs the chip
//     vocabulary, and because the list view leads with per-state counts that
//     summaryAggregates cannot express. ---
// --- Cash-shift detail — declarative type:"detail": the closing count is its
//     actionsComponent; the drops (with Add drop) and the latest/pending
//     cashDiff variance are grid widgets. ---
// --- POS refund detail — declarative type:"detail" (pipelinq-pos-mdm-detail-
//     declarative): refund fields auto-render; the manager-gated confirm/reject
//     actions are its actionsComponent, and the cross-schema "Returned items"
//     join and the totals are grid widgets. ---
// --- POS transactions. The detail page is a declarative type:"detail" page
//     (pipelinq-pos-mdm-detail-declarative). The status-gated actions are its
//     actionsComponent (bespoke /api/pos-transactions endpoints); the totals
//     and the tender / provider payment panel are grid widgets beside the
//     schema-driven data, related and line-item widgets. The form is a bespoke
//     cart editor. ---
// --- POS end-of-day Z-report. The per-report page is now a declarative
//     type:"detail" page (pipelinq-detail-pages-declarative-r3): the Z-report's
//     flat fields auto-render via CnObjectDataWidget; the BTW + payment-method
//     breakdown tables (array fields on the object) and the shillinq
//     bookkeeping-status projection + manager-gated re-raise live in one
//     grid widget in the Overview tab (ZReportBookkeepingWidget). The GL journal
//     itself is owned by shillinq (pipelinq-bookkeeping-to-shillinq). ---
// --- Reporting dashboards (lib gap: no chart-widget page type). ---
// --- Lead-management analytics dashboard (lead-management REQ-LM-006..008).
//     Declarative type:"dashboard" (pipelinq-dashboards-declarative): the four
//     bespoke chart/table widgets are hosted in one kind:'section' bodyWidget
//     (LeadAnalyticsSection) that self-fetches /api/rapportage/pipeline-stats
//     once and keeps the in-widget filtering (pipeline selector + win/loss
//     date-range re-fetch) the legacy view had. ---
// What the resident reads of a request ticket (portal-resident-view-preview). ---
// Customer satisfaction, closed loop (customer-satisfaction-closed-loop): the
//     client page's satisfaction panel and the Operational dashboard's
//     response-rate widget. ---
// --- Ticket page, simple structure (simple-ticket-page): the conversation to
//     read, and the Answer dialog that wraps CustomerReplySection. ---
// --- AVG (GDPR data-subject request) workflow removed by consume-or-dsar
//     (ADR-047 Phase 3): the data-subject request workflow is owned by
//     OpenRegister's case engine; pipelinq deep-links handlers into OR's AVG
//     surface (/apps/openregister/avg) instead of embedding its own
//     dashboard/detail/intake pages. No local AVG view components remain. ---
// --- Master Data Management (MDM) steward surfaces are no longer hosted in
//     pipelinq (ADR-045 #D). OpenRegister now owns the survivorship / dedup /
//     merge / data-quality surface, driven by the x-openregister-survivorship
//     and x-openregister-merge annotations on the masterEntity schema. The
//     app-local MDM views/sections/modals were removed and a single "Data
//     quality" nav entry deep-links to OR's Data-Quality surface instead
//     (see src/manifest.d/90-master-data-management.json). ---
// --- Contact-aware create overrides (kind:"create-override"). The
//     client/contact schemas mark `contactsUid` REQUIRED, so a plain
//     objectStore.saveObject() 400s. These handlers post the create-form to
//     POST /api/contacts-sync/create (provisions the NC addressbook contact +
//     fills the FK) and return the created object — the same path the bespoke
//     ClientCreateDialog uses. CnPageRenderer resolves a manifest
//     `config.createOverride` string to one of these and forwards it to
//     CnIndexPage's createOverride prop, so the GENERIC Add button on the
//     declarative Clients/Contacts index pages is contact-aware too. ---
// --- Form-dialog slot replacements (page.slots): the new-blast wizard,
//     and segment / template create and edit
//     (marketing-segments-ui-repair) on their index pages. ---
// Make a letter from a filinq template (work-letter-from-filinq-template): the
//     header action on ClientDetail and TicketDetail opens this dialog. ---
// Paste or scan (clients-contact-capture): the header action on the Clients and
//     Contacts index pages opens ContactCaptureModal. ---
// --- Marketing segmentation + blast (marketing-segmentation-and-blast 07):
//     the list, the new-blast wizard (BlastWizardDialog, which embeds the
//     missing-consent modal) and the live monitor, which polls /api/blasts/:id
//     every 2s and stops on terminal status.
//     The segment form is manifest config (segment-form-dialog-as-manifest-config):
//     nc-vue's conditionGroup field with the handlers below and SegmentEstimate
//     as its hint widget. ---
// --- Appointment booking — admin surface (appointment-booking 11 of 12).
//     Service / Resource / Booking list + detail views; resolved by the v2
//     renderer from the manifest.d fragment at render time. ---
// --- Dashboard (manifest-driven type:"dashboard") — header actions and
//     per-widget slot components. The page itself is rendered by
//     CnDashboardPage from `config.widgets[]` + `config.layout[]`. ---
// --- Navi AI conversational analytics (openspec/changes/dashboard). ---
// --- xWiki integration (xwiki-integration): dashboard widget wrapper +
//     reusable widget / sidebar / viewer / list components. ---
// --- BI export + data-warehouse sink (lib gap: declarative index/detail pages
//     cannot express the bespoke test-connection / test-run / enable / retry
//     actions on the export controllers, nor the run-detail manifest +
//     schema-snapshot drill-down). Object CRUD still flows through the shared
//     object store; these views add the action surface. ---
// --- Features & roadmap page. Was type:"roadmap", dispatched straight to
//     the library's CnFeaturesAndRoadmapPage, which renders two tabs and
//     declares no slots. FeaturesRoadmapView renders that page unchanged and
//     adds one link to the help desk comparison on pipelinq.conduction.nl. ---
// --- Flows (ADR-110 Decision 4). The list and the canvas are the shared
//     `flows` / `flow-detail` manifest page types; only the SIDEBAR is an
//     app component, because CnFlowSidebar has to mount in the NC app
//     sidebar for the canvas to keep full width. ---
// --- Forecast roll-up (lib gap: no forecast/quota/override page type). ---
// --- Leads list (lead-management spec REQ-LM-002 / REQ-LM-004 / REQ-LM-005).
//     Wraps CnIndexPage to add the stale filter, overdue row highlighting
//     and CSV import/export via the platform mass dialogs. ---
// --- Search intelligence (marketing-search-intelligence, phase 5): the
//     four derivations over those same rows, the competitor watches, and
//     the follow audit. Each is a computed read, not a row list. ---
// --- Search Console top queries (marketing-campaign-attribution): an
//     aggregation over searchQueryDaily rows, not a row list. ---
// --- Outbound WhatsApp/SMS conversation section (outbound-messaging-
//     provider-wiring): self-fetches conversation/message rows by contactId
//     + the composer preflight facts, and hosts the SendMessageModal
//     composer. Same self-fetching-by-props pattern as the sections above. ---
// Bespoke kanban board with in-memory search (REQ-PIPE-022).
// See openspec/changes/2026-03-20-pipeline/design.md.
// --- Cash register audit log (pos-kassakoppeling-audit): append-only HMAC-SHA256
//     signed register actions chained per register, with an admin-only tax
//     authority export. The list keeps its date range and export dialog; the
//     entry is a declarative detail page over the endpoint. ---
// --- POS cash drawer. The detail page is now a declarative type:"detail" page
//     (pipelinq-pos-mdm-detail-declarative): the shift's float fields auto-render,
//     the drops are a relatedCollections table, and the variance/diff projection
//     + drop/count/reconcile actions (bespoke /api/pos-shifts endpoints) are a
//     kind:'section' bodyWidget. ---
// --- ADR-051 semantic-object-handoff emit side (semantic-handoff-emit):
//     "Convert to case" (request → ns#Case) and "Send to invoicing"
//     (contract → ns#Invoice) in-body actions. Both self-fetch their
//     availability endpoint and hide when no installed app implements the
//     kind — same self-fetching-by-props pattern as the sections above. ---
// --- Store — REMOTE objects, which the object-backed index renderer
//     cannot address (ADR-080). ---
import {
	ProductSupplyCard,
	ProductTariffsCard,
} from './components/products/productCards.js'
import ContactAwareObjectListWidget from './components/widgets/ContactAwareObjectListWidget.js'
import { sectionWidget } from './components/widgets/sectionWidget.js'
// --- KCC Werkplek (pipelinq-werkplek-declarative): unified KCC agent workspace
//     rendered as a declarative type:"dashboard" page. Requests, Tasks, the
//     active-interaction form, the summary-driven knowledge base and the client
//     overview are all widgets on the standard dashboard grid (header + actions
//     + single scroll region). One small host widget remains: the header
//     agent-availability toggle. ---
import { createWithContact } from './services/contactSyncApi.js'
import {
	segmentConditionFields,
	segmentConditionOperators,
} from './services/segmentForm.js'
import { moveTicketStatus, ticketStatusTargets } from './utils/ticketBoardMoves.js'
import { ticketPhoneSearch } from './utils/ticketPhoneSearch.js'

// Every component here loads with the page, widget or dialog that uses it, not
// with the app: the entry bundle holds the registry, not the components (as dossiq).
const ClientBillingHandoffSection = lazyComponent(
	() => import('./components/billing/ClientBillingHandoffSection.vue'),
	'ClientBillingHandoffSection',
)
const BookingAssignments = lazyComponent(
	() => import('./components/bookings/BookingAssignments.vue'),
	'BookingAssignments',
)
const BookingDetailSection = lazyComponent(
	() => import('./components/bookings/BookingDetailSection.vue'),
	'BookingDetailSection',
)
const BookingHeaderActions = lazyComponent(
	() => import('./components/bookings/BookingHeaderActions.vue'),
	'BookingHeaderActions',
)
const BookingsCard = lazyComponent(
	() => import('./components/bookings/BookingsCard.vue'),
	'BookingsCard',
)
const BrpContactPanel = lazyComponent(
	() => import('./components/BrpContactPanel.vue'),
	'BrpContactPanel',
)
const ClientOtherDetails = lazyComponent(
	() => import('./components/ClientOtherDetails.vue'),
	'ClientOtherDetails',
)
const ClientHistorySummarySection = lazyComponent(
	() => import('./components/clients/ClientHistorySummarySection.vue'),
	'ClientHistorySummarySection',
)
const ClientIdentifiersSection = lazyComponent(
	() => import('./components/clients/ClientIdentifiersSection.vue'),
	'ClientIdentifiersSection',
)
const ClientRiskSection = lazyComponent(
	() => import('./components/clients/ClientRiskSection.vue'),
	'ClientRiskSection',
)
const CommunicationHistory = lazyComponent(
	() => import('./components/CommunicationHistory.vue'),
	'CommunicationHistory',
)
const ContactChannelsSection = lazyComponent(
	() => import('./components/ContactChannelsSection.vue'),
	'ContactChannelsSection',
)
const ContactLinks = lazyComponent(
	() => import('./components/ContactLinks.vue'),
	'ContactLinks',
)
const ContactmomentQuickLog = lazyComponent(
	() => import('./components/ContactmomentQuickLog.vue'),
	'ContactmomentQuickLog',
)
const ContactRelationships = lazyComponent(
	() => import('./components/ContactRelationships.vue'),
	'ContactRelationships',
)
const ContactsSyncSection = lazyComponent(
	() => import('./components/ContactsSyncSection.vue'),
	'ContactsSyncSection',
)
const CustomerReplySection = lazyComponent(
	() => import('./components/CustomerReplySection.vue'),
	'CustomerReplySection',
)
const BillingCategoryWidget = lazyComponent(
	() => import('./components/dashboard/BillingCategoryWidget.vue'),
	'BillingCategoryWidget',
)
const DossierSnapshotSection = lazyComponent(
	() => import('./components/DossierSnapshotSection.vue'),
	'DossierSnapshotSection',
)
const LeadContactRoles = lazyComponent(
	() => import('./components/LeadContactRoles.vue'),
	'LeadContactRoles',
)
const LeadExchangeRate = lazyComponent(
	() => import('./components/leads/LeadExchangeRate.vue'),
	'LeadExchangeRate',
)
const LogVisitAction = lazyComponent(
	() => import('./components/LogVisitAction.vue'),
	'LogVisitAction',
)
const CampaignLandingPageSection = lazyComponent(
	() => import('./components/marketing/CampaignLandingPageSection.vue'),
	'CampaignLandingPageSection',
)
const JourneyRunsSection = lazyComponent(
	() => import('./components/marketing/JourneyRunsSection.vue'),
	'JourneyRunsSection',
)
const ListSignupFormSection = lazyComponent(
	() => import('./components/marketing/ListSignupFormSection.vue'),
	'ListSignupFormSection',
)
const ListSubscriberViewSection = lazyComponent(
	() => import('./components/marketing/ListSubscriberViewSection.vue'),
	'ListSubscriberViewSection',
)
const ListPublicPagesSection = lazyComponent(
	() => import('./components/marketing/ListPublicPagesSection.vue'),
	'ListPublicPagesSection',
)
const EventParticipantViewSection = lazyComponent(
	() => import('./components/marketing/EventParticipantViewSection.vue'),
	'EventParticipantViewSection',
)
const SocialPostHeaderActions = lazyComponent(
	() => import('./components/marketing/SocialPostHeaderActions.vue'),
	'SocialPostHeaderActions',
)
const SocialPostVariantsSection = lazyComponent(
	() => import('./components/marketing/SocialPostVariantsSection.vue'),
	'SocialPostVariantsSection',
)
const SocialPublicationsSection = lazyComponent(
	() => import('./components/marketing/SocialPublicationsSection.vue'),
	'SocialPublicationsSection',
)
const SubscriptionsSection = lazyComponent(
	() => import('./components/marketing/SubscriptionsSection.vue'),
	'SubscriptionsSection',
)
const RecordMergesSection = lazyComponent(
	() => import('./components/merge/RecordMergesSection.vue'),
	'RecordMergesSection',
)
const PartyContactStrip = lazyComponent(
	() => import('./components/PartyContactStrip.vue'),
	'PartyContactStrip',
)
const PartyIndicatorPanel = lazyComponent(
	() => import('./components/PartyIndicatorPanel.vue'),
	'PartyIndicatorPanel',
)
const CashShiftDropsWidget = lazyComponent(
	() => import('./components/pos/CashShiftDropsWidget.vue'),
	'CashShiftDropsWidget',
)
const PosRefundItemsWidget = lazyComponent(
	() => import('./components/pos/PosRefundItemsWidget.vue'),
	'PosRefundItemsWidget',
)
const PosTransactionPaymentWidget = lazyComponent(
	() => import('./components/pos/PosTransactionPaymentWidget.vue'),
	'PosTransactionPaymentWidget',
)
const PosTransactionTotalsWidget = lazyComponent(
	() => import('./components/pos/PosTransactionTotalsWidget.vue'),
	'PosTransactionTotalsWidget',
)
const ZReportBookkeepingWidget = lazyComponent(
	() => import('./components/pos/ZReportBookkeepingWidget.vue'),
	'ZReportBookkeepingWidget',
)
const AgentPerformanceSection = lazyComponent(
	() => import('./components/rapportage/AgentPerformanceSection.vue'),
	'AgentPerformanceSection',
)
const ChannelComparisonSection = lazyComponent(
	() => import('./components/rapportage/ChannelComparisonSection.vue'),
	'ChannelComparisonSection',
)
const ChannelTrendSection = lazyComponent(
	() => import('./components/rapportage/ChannelTrendSection.vue'),
	'ChannelTrendSection',
)
const ChannelDistributionSection = lazyComponent(
	() => import('./components/rapportage/ChannelDistributionSection.vue'),
	'ChannelDistributionSection',
)
const LeadAnalyticsSection = lazyComponent(
	() => import('./components/rapportage/LeadAnalyticsSection.vue'),
	'LeadAnalyticsSection',
)
const ResidentViewSection = lazyComponent(
	() => import('./components/ResidentViewSection.vue'),
	'ResidentViewSection',
)
const RoutingSuggestionSection = lazyComponent(
	() => import('./components/RoutingSuggestionSection.vue'),
	'RoutingSuggestionSection',
)
const LeadSignalsSection = lazyComponent(
	() => import('./components/LeadSignalsSection.vue'),
	'LeadSignalsSection',
)
const ClientSatisfactionSection = lazyComponent(
	() => import('./components/satisfaction/ClientSatisfactionSection.vue'),
	'ClientSatisfactionSection',
)
const SurveyResponseRateWidget = lazyComponent(
	() => import('./components/satisfaction/SurveyResponseRateWidget.vue'),
	'SurveyResponseRateWidget',
)
const SegmentEstimate = lazyComponent(
	() => import('./components/SegmentEstimate.vue'),
	'SegmentEstimate',
)
const SlaAttainmentBreakdownSection = lazyComponent(
	() => import('./components/sla/SlaAttainmentBreakdownSection.vue'),
	'SlaAttainmentBreakdownSection',
)
const TicketConversationSection = lazyComponent(
	() => import('./components/TicketConversationSection.vue'),
	'TicketConversationSection',
)
const TicketDecisionRoutes = lazyComponent(
	() => import('./components/tickets/TicketDecisionRoutes.vue'),
	'TicketDecisionRoutes',
)
const QuestionConversionSection = lazyComponent(
	() => import('./components/QuestionConversionSection.vue'),
	'QuestionConversionSection',
)
const XWikiArticleViewer = lazyComponent(
	() => import('./components/xwiki/XWikiArticleViewer.vue'),
	'XWikiArticleViewer',
)
const XWikiSidebarTabComponent = lazyComponent(
	() => import('./components/xwiki/XWikiSidebarTab.vue'),
	'XWikiSidebarTabComponent',
)
const XWikiWidgetComponent = lazyComponent(
	() => import('./components/xwiki/XWikiWidget.vue'),
	'XWikiWidgetComponent',
)
const BlastWizardDialog = lazyComponent(
	() => import('./dialogs/BlastWizardDialog.vue'),
	'BlastWizardDialog',
)
const BrpClientCheckDialog = lazyComponent(
	() => import('./dialogs/BrpClientCheckDialog.vue'),
	'BrpClientCheckDialog',
)
const CampaignFormDialog = lazyComponent(
	() => import('./dialogs/CampaignFormDialog.vue'),
	'CampaignFormDialog',
)
const ClientCreateDialog = lazyComponent(
	() => import('./dialogs/ClientCreateDialog.vue'),
	'ClientCreateDialog',
)
const ContactCreateDialog = lazyComponent(
	() => import('./dialogs/ContactCreateDialog.vue'),
	'ContactCreateDialog',
)
const ContactImportDialog = lazyComponent(
	() => import('./dialogs/ContactImportDialog.vue'),
	'ContactImportDialog',
)
const ContactLogDialog = lazyComponent(
	() => import('./dialogs/ContactLogDialog.vue'),
	'ContactLogDialog',
)
const JourneyFormDialog = lazyComponent(
	() => import('./dialogs/JourneyFormDialog.vue'),
	'JourneyFormDialog',
)
const LeadCreateDialog = lazyComponent(
	() => import('./dialogs/LeadCreateDialog.vue'),
	'LeadCreateDialog',
)
const LeadEditDialog = lazyComponent(
	() => import('./dialogs/LeadEditDialog.vue'),
	'LeadEditDialog',
)
const OrganisationEnrichDialog = lazyComponent(
	() => import('./dialogs/OrganisationEnrichDialog.vue'),
	'OrganisationEnrichDialog',
)
const PortalAccountDialog = lazyComponent(
	() => import('./dialogs/PortalAccountDialog.vue'),
	'PortalAccountDialog',
)
const DeleteClientDialog = lazyComponent(
	() => import('./dialogs/DeleteClientDialog.vue'),
	'DeleteClientDialog',
)
const RequestCreateDialog = lazyComponent(
	() => import('./dialogs/RequestCreateDialog.vue'),
	'RequestCreateDialog',
)
const TaxAuthorityExportDialog = lazyComponent(
	() => import('./dialogs/TaxAuthorityExportDialog.vue'),
	'TaxAuthorityExportDialog',
)
const TemplateFormDialog = lazyComponent(
	() => import('./dialogs/TemplateFormDialog.vue'),
	'TemplateFormDialog',
)
const TicketAnswerDialog = lazyComponent(
	() => import('./dialogs/TicketAnswerDialog.vue'),
	'TicketAnswerDialog',
)
const TicketCategoryField = lazyComponent(
	() => import('./components/fields/TicketCategoryField.vue'),
	'TicketCategoryField',
)
const SkillField = lazyComponent(
	() => import('./components/fields/SkillField.vue'),
	'SkillField',
)
const PipelineStageField = lazyComponent(
	() => import('./components/fields/PipelineStageField.vue'),
	'PipelineStageField',
)
const BulkChangeFieldModal = lazyComponent(
	() => import('./modals/BulkChangeFieldModal.vue'),
	'BulkChangeFieldModal',
)
const BulkFillFromKvkModal = lazyComponent(
	() => import('./modals/BulkFillFromKvkModal.vue'),
	'BulkFillFromKvkModal',
)
const ContactCaptureModal = lazyComponent(
	() => import('./modals/ContactCaptureModal.vue'),
	'ContactCaptureModal',
)
const EmailReceiptModal = lazyComponent(
	() => import('./modals/EmailReceiptModal.vue'),
	'EmailReceiptModal',
)
const LetterFromTemplateModal = lazyComponent(
	() => import('./modals/LetterFromTemplateModal.vue'),
	'LetterFromTemplateModal',
)
const LinkSubmissionToClientModal = lazyComponent(
	() => import('./modals/LinkSubmissionToClientModal.vue'),
	'LinkSubmissionToClientModal',
)
const PrintReceiptModal = lazyComponent(
	() => import('./modals/PrintReceiptModal.vue'),
	'PrintReceiptModal',
)
const SendQuoteModal = lazyComponent(
	() => import('./modals/SendQuoteModal.vue'),
	'SendQuoteModal',
)
const RecordAcceptanceModal = lazyComponent(
	() => import('./modals/RecordAcceptanceModal.vue'),
	'RecordAcceptanceModal',
)
const LogVisitModal = lazyComponent(
	() => import('./modals/LogVisitModal.vue'),
	'LogVisitModal',
)
const SendQuoteReminderModal = lazyComponent(
	() => import('./modals/SendQuoteReminderModal.vue'),
	'SendQuoteReminderModal',
)
const SendQuoteForSigningModal = lazyComponent(
	() => import('./modals/SendQuoteForSigningModal.vue'),
	'SendQuoteForSigningModal',
)
const WebFormBindingModal = lazyComponent(
	() => import('./modals/WebFormBindingModal.vue'),
	'WebFormBindingModal',
)
const WebFormLinkFormsModal = lazyComponent(
	() => import('./modals/WebFormLinkFormsModal.vue'),
	'WebFormLinkFormsModal',
)
const WebFormPublishModal = lazyComponent(
	() => import('./modals/WebFormPublishModal.vue'),
	'WebFormPublishModal',
)
const PosCustomerSettingsView = lazyComponent(
	() => import('./views/admin/PosCustomerSettings.vue'),
	'PosCustomerSettingsView',
)
const BlastMonitorView = lazyComponent(
	() => import('./views/blasts/BlastMonitor.vue'),
	'BlastMonitorView',
)
const BlastPerformanceDashboardView = lazyComponent(
	() => import('./views/blasts/PerformanceDashboard.vue'),
	'BlastPerformanceDashboardView',
)
const MyBookingLinkView = lazyComponent(
	() => import('./views/bookings/MyBookingLink.vue'),
	'MyBookingLinkView',
)
const ResourceDetailView = lazyComponent(
	() => import('./views/bookings/ResourceDetail.vue'),
	'ResourceDetailView',
)
const ServiceDetailView = lazyComponent(
	() => import('./views/bookings/ServiceDetail.vue'),
	'ServiceDetailView',
)
const BulkChangesView = lazyComponent(
	() => import('./views/bulk/BulkChanges.vue'),
	'BulkChangesView',
)
const KccAgentPanelView = lazyComponent(
	() => import('./views/kcc/KccAgentPanel.vue'),
	'KccAgentPanelView',
)
const ContractInvoicingSection = lazyComponent(
	() => import('./views/contracts/ContractInvoicingSection.vue'),
	'ContractInvoicingSection',
)
const MyWorkWidget = lazyComponent(
	() => import('./views/dashboard/widgets/MyWorkWidget.vue'),
	'MyWorkWidget',
)
const NaviAnalyticsWidget = lazyComponent(
	() => import('./views/dashboard/widgets/NaviAnalyticsWidget.vue'),
	'NaviAnalyticsWidget',
)
const ReportExportPanel = lazyComponent(
	() => import('./views/dashboard/widgets/ReportExportPanel.vue'),
	'ReportExportPanel',
)
const XWikiDashboardWidget = lazyComponent(
	() => import('./views/dashboard/widgets/XWikiDashboardWidget.vue'),
	'XWikiDashboardWidget',
)
const ExportDestinationFormView = lazyComponent(
	() => import('./views/export/ExportDestinationForm.vue'),
	'ExportDestinationFormView',
)
const ExportDestinationsView = lazyComponent(
	() => import('./views/export/ExportDestinations.vue'),
	'ExportDestinationsView',
)
const ExportJobFormView = lazyComponent(
	() => import('./views/export/ExportJobForm.vue'),
	'ExportJobFormView',
)
const ExportJobsView = lazyComponent(
	() => import('./views/export/ExportJobs.vue'),
	'ExportJobsView',
)
const ExportRunDetailView = lazyComponent(
	() => import('./views/export/ExportRunDetail.vue'),
	'ExportRunDetailView',
)
const ExportRunsView = lazyComponent(
	() => import('./views/export/ExportRuns.vue'),
	'ExportRunsView',
)
const FeaturesRoadmapView = lazyComponent(
	() => import('./views/FeaturesRoadmapView.vue'),
	'FeaturesRoadmapView',
)
const FlowDetailSidebar = lazyComponent(
	() => import('./views/flows/FlowDetailSidebar.vue'),
	'FlowDetailSidebar',
)
const ForecastDashboardView = lazyComponent(
	() => import('./views/forecast/ForecastDashboard.vue'),
	'ForecastDashboardView',
)
const ForecastTrendView = lazyComponent(
	() => import('./views/forecast/ForecastTrend.vue'),
	'ForecastTrendView',
)
const LeadForecastTab = lazyComponent(
	() => import('./views/leads/LeadForecastTab.vue'),
	'LeadForecastTab',
)
const LeadListView = lazyComponent(
	() => import('./views/leads/LeadList.vue'),
	'LeadListView',
)
const LoyaltyAccountCreationView = lazyComponent(
	() => import('./views/loyalty/LoyaltyAccountCreation.vue'),
	'LoyaltyAccountCreationView',
)
const CampaignReportView = lazyComponent(
	() => import('./views/marketing/CampaignReport.vue'),
	'CampaignReportView',
)
const CompetitorWatchesView = lazyComponent(
	() => import('./views/marketing/CompetitorWatches.vue'),
	'CompetitorWatchesView',
)
const KeywordIntelligenceView = lazyComponent(
	() => import('./views/marketing/KeywordIntelligence.vue'),
	'KeywordIntelligenceView',
)
const SearchQueriesView = lazyComponent(
	() => import('./views/marketing/SearchQueries.vue'),
	'SearchQueriesView',
)
const WeeklyReviewView = lazyComponent(
	() => import('./views/marketing/WeeklyReview.vue'),
	'WeeklyReviewView',
)
const MessagingConversationSection = lazyComponent(
	() => import('./views/messaging/MessagingConversationSection.vue'),
	'MessagingConversationSection',
)
const PipelineBoardView = lazyComponent(
	() => import('./views/pipeline/PipelineBoard.vue'),
	'PipelineBoardView',
)
const PosRefundFormView = lazyComponent(
	() => import('./views/pos/PosRefundForm.vue'),
	'PosRefundFormView',
)
const PosTransactionFormView = lazyComponent(
	() => import('./views/pos/PosTransactionForm.vue'),
	'PosTransactionFormView',
)
const ProspectsView = lazyComponent(
	() => import('./views/prospects/ProspectsView.vue'),
	'ProspectsView',
)
const LeadAgingWidget = lazyComponent(
	() => import('./views/rapportage/LeadAgingWidget.vue'),
	'LeadAgingWidget',
)
const PipelineFunnelWidget = lazyComponent(
	() => import('./views/rapportage/PipelineFunnelWidget.vue'),
	'PipelineFunnelWidget',
)
const SourcePerformanceWidget = lazyComponent(
	() => import('./views/rapportage/SourcePerformanceWidget.vue'),
	'SourcePerformanceWidget',
)
const WinLossWidget = lazyComponent(
	() => import('./views/rapportage/WinLossWidget.vue'),
	'WinLossWidget',
)
const RequestConversionSection = lazyComponent(
	() => import('./views/requests/RequestConversionSection.vue'),
	'RequestConversionSection',
)
const RetentionReviewView = lazyComponent(
	() => import('./views/settings/RetentionReview.vue'),
	'RetentionReviewView',
)
const SocialAccountsView = lazyComponent(
	() => import('./views/social/SocialAccountsView.vue'),
	'SocialAccountsView',
)
const SocialPerformanceView = lazyComponent(
	() => import('./views/social/SocialPerformanceView.vue'),
	'SocialPerformanceView',
)
const SocialPostFormView = lazyComponent(
	() => import('./views/social/SocialPostFormView.vue'),
	'SocialPostFormView',
)
const MobileTimerView = lazyComponent(
	() => import('./views/timer/MobileTimer.vue'),
	'MobileTimerView',
)
const WerkplekClientSelect = lazyComponent(
	() => import('./views/werkplek/widgets/WerkplekClientSelect.vue'),
	'WerkplekClientSelect',
)
const WerkplekHeaderActions = lazyComponent(
	() => import('./views/werkplek/widgets/WerkplekHeaderActions.vue'),
	'WerkplekHeaderActions',
)

/*
 * Grid metadata required for every kind:"widget" entry by the ADR-036
 * registry validator in CnAppRoot. pipelinq's dashboard positions widgets
 * via the manifest `config.layout` (GridStack), so these sizes are not
 * consumed at runtime — they exist to satisfy the validator. Sizes mirror
 * the manifest layout for coherence. `allowedSlots` uses the v2 slot
 * literals (body, sidebar, header-actions, footer, modal).
 */
const PANEL_WIDGET_META = {
	defaultSize: { w: 6, h: 4 },
	minSize: { w: 3, h: 2 },
	maxSize: { w: 12, h: 6 },
	allowedSlots: ['body'],
	propsSchema: null,
}
const HEADER_ACTIONS_META = {
	defaultSize: { w: 12, h: 1 },
	minSize: { w: 1, h: 1 },
	maxSize: { w: 12, h: 1 },
	allowedSlots: ['header-actions'],
	propsSchema: null,
}
const SIDEBAR_TAB_META = {
	defaultSize: { w: 1, h: 2 },
	minSize: { w: 1, h: 1 },
	maxSize: { w: 1, h: 6 },
	allowedSlots: ['sidebar'],
	propsSchema: null,
}

/**
 * V2 component registry.
 *
 * Keys must match the `component` strings used in the manifest.
 * All full-page custom routes are kind: "page" — the v2 renderer resolves
 * any `component` key from this registry at render time.
 *
 * @type {Record<string, { kind: string, component: object, _note?: string }>}
 */
const registry = {
	ProspectsView: {
		kind: 'page',
		component: ProspectsView,
		_note: 'Full-page expansion of ProspectWidget (refactor-pipelinq-ia-alignment): scored-prospect list with sortable columns + convert-to-lead action over the prospect Pinia store; lib has no declarative type for scored external-source enrichment.',
	},
	FeaturesRoadmapView: {
		kind: 'page',
		component: FeaturesRoadmapView,
		_note: 'Wraps the library\'s CnFeaturesAndRoadmapPage and adds one link to the help desk capability comparison on pipelinq.conduction.nl/compare. The library component declares no slots, so the link cannot be added from the manifest; the page moves back to type:"roadmap" the day the library can carry it.',
	},

	// --- Dashboard widgets (rendered as #widget-{id} slots inside
	//     CnDashboardPage via the manifest Dashboard page's `slots` map). ---
	MyWorkWidget: {
		kind: 'widget',
		component: MyWorkWidget,
		...PANEL_WIDGET_META,
		_note: 'KEPT CUSTOM (ADR-049 Phase-4). Thin wrapper over the canonical GET /apps/pipelinq/api/worklist/mine union endpoint (leads + tickets, server-sorted overdue → priority → due date). NOT dissolved into the built-in object-table widget because each row navigates to a DIFFERENT route (LeadDetail vs TicketDetail via the row\'s routeName field) and object-table\'s rowRoute is a single static route name — nextcloud-vue#91 Wave 2 has no per-row-route field. Dissolvable once the object-table widget gains a per-row route resolver. NOTE: WorklistService still emits the pre-migration routeName "RequestDetail"; the widget maps legacy detail-route names onto TicketDetail (unify-ticket-supertype).',
	},
	NaviAnalyticsWidget: {
		kind: 'widget',
		component: NaviAnalyticsWidget,
		...PANEL_WIDGET_META,
		_note: 'Conversational analytics chat panel powered by NaviService — natural-language queries return CnChartWidget / CnDataTable / plain text inline, with up to 3 suggested follow-up chips. openspec/changes/dashboard REQ-DASH-001 / REQ-DASH-003.',
	},
	ReportExportPanel: {
		kind: 'widget',
		component: ReportExportPanel,
		...PANEL_WIDGET_META,
		_note: 'KEPT CUSTOM (ADR-049 Phase-4 — dashboard export-action gap). Collapsible funder-reporting export panel; delegates format picker + download to CnMassExportDialog / ExportService. NOT dissolvable to the Wave-1 type:"export" action: that action is dispatched via cnDispatchAction from an index/toolbar surface, but CnDashboardPage renders no dispatchable page-level actions (it exposes only Refresh/Docs/Request-feature + the header-actions slot), so an in-body dashboard export panel has no declarative equivalent. openspec/changes/dashboard REQ-DASH-020 / REQ-DASH-021.',
	},

	// --- Surveys + Forms migrated to the OpenRegister forms leaf (NC Forms). ---
	// See openspec/changes/migrate-forms-to-forms-leaf.

	// --- Reporting dashboards (declarative type:"dashboard", pipelinq-dashboards-declarative).
	//     The headline KPIs are endpoint-bound stat widgets; each bespoke chart/table is
	//     hosted in-body as a kind:'section' bodyWidget reading the page period via
	//     @workspace.period. The ReportingController resolves the relative period
	//     (today/week/month) to a from/to window server-side, so no client-side date math. ---
	ChannelDistributionSection: {
		kind: 'section',
		component: ChannelDistributionSection,
		_note: 'In-body channel bar chart + CSV export for the declarative RapportageContactmomenten dashboard; the 4 KPIs (total/FCR/avg-handling-time/SLA) are endpoint stat widgets reading /api/rapportage/kpis. Reads @workspace.period and self-fetches /api/rapportage/channels.',
	},
	ChannelComparisonSection: {
		kind: 'section',
		component: ChannelComparisonSection,
		_note: 'In-body per-channel comparison table for the declarative ChannelAnalyticsView dashboard (no headline KPIs): contacts, handling time, resolved first time, SLA met and share, each against the period before. Reads @workspace.period and self-fetches the perChannel of /api/rapportage/channels.',
	},
	ChannelTrendSection: {
		kind: 'section',
		component: ChannelTrendSection,
		_note: "In-body line chart of contacts per channel over time for the same dashboard (board PqChannelAnalysis 'Contacten per kanaal'). Reads @workspace.period + @workspace.granularity and self-fetches the trend of /api/rapportage/channels.",
	},
	AgentPerformanceSection: {
		kind: 'section',
		component: AgentPerformanceSection,
		_note: 'In-body sortable per-agent leaderboard + team-summary footer for the declarative AgentPerformanceView dashboard (no headline KPIs — the summary is derived from the same agents map). Reads @workspace.period and self-fetches /api/rapportage/agents.',
	},

	// --- Pipeline board (kanban + list with in-memory search). ---
	PipelineBoardView: {
		kind: 'page',
		component: PipelineBoardView,
		_note: 'Pipeline kanban/list board with in-memory title search (REQ-PIPE-022). Restored after migrate-pipeline-to-deck-leaf; coexists with Deck integration.',
	},

	// --- Forecast roll-up dashboards. ---
	ForecastDashboardView: {
		kind: 'page',
		component: ForecastDashboardView,
		_note: 'Manager forecast view: hierarchy/level selector, quota progress bar, at-risk banner, per-owner table with manager-override badges; lib gap: no forecast/quota page type. All amounts are server-computed.',
	},
	ForecastTrendView: {
		kind: 'page',
		component: ForecastTrendView,
		_note: 'Forecast trend (inline SVG sparkline of commit/best-case/pipeline), week-over-week delta panel and accuracy table with colour bands; lib gap: no chart-widget page type.',
	},
	LeadForecastTab: {
		kind: 'widget',
		component: sectionWidget(
			'LeadForecastTab',
			LeadForecastTab,
			({ objectId, objectData }) => ({ leadId: String(objectId), objectData }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'The forecast category card in the lead page side column (REQ-FRC-001-02..04): selector with closed-deal lock, large-commit justification modal, and the category history read from the lead audit trail. It saves the change itself; DealUpdatedListener re-decides it after the write.',
	},

	// --- Leads list with lead-management enhancements. ---
	LeadListView: {
		kind: 'page',
		component: LeadListView,
		_note: 'Wraps CnIndexPage with the lead-management stale filter, overdue row highlighting and platform mass import/export dialogs (REQ-LM-002/004/005).',
	},

	// --- Lead-management analytics. ---
	LeadAnalyticsSection: {
		kind: 'section',
		component: LeadAnalyticsSection,
		_note: "In-body lead-analytics surface (pipeline funnel + source table + aging donut + win/loss) for the declarative LeadAnalytics dashboard. Self-fetches /api/rapportage/pipeline-stats ONCE and distributes the four slices to the presentational child widgets, preserving the legacy view's in-widget filtering (funnel pipeline selector, win/loss date-range re-fetch). KEPT-IN-SECTION because the filters live INSIDE the widgets and the win/loss date-range derives dateFrom/dateTo no page-level period pageFilter can emit.",
	},
	PipelineFunnelWidget: {
		kind: 'widget',
		component: PipelineFunnelWidget,
		...PANEL_WIDGET_META,
		_note: 'Pipeline value per stage (count, total, weighted) — bar chart with pipeline filter (REQ-LM-006).',
	},
	SourcePerformanceWidget: {
		kind: 'widget',
		component: SourcePerformanceWidget,
		...PANEL_WIDGET_META,
		_note: 'Source conversion table (total, won, rate, avg) sortable per column (REQ-LM-007).',
	},
	LeadAgingWidget: {
		kind: 'widget',
		component: LeadAgingWidget,
		...PANEL_WIDGET_META,
		_note: 'Aging-bucket donut chart (≤7d / 8-14d / 15-30d / >30d) (REQ-LM-006).',
	},
	WinLossWidget: {
		kind: 'widget',
		component: WinLossWidget,
		...PANEL_WIDGET_META,
		_note: 'Win/loss pie chart + KPI stats block with a date-range selector (REQ-LM-008).',
	},
	// --- Loyalty program (loyalty-program). ---
	LoyaltyAccountCreationView: {
		kind: 'page',
		component: LoyaltyAccountCreationView,
		_note: 'GDPR-compliant loyalty account enrollment form: mandatory opt-in checkbox, terms version capture, customerId+programmeId input (REQ-LOY-010-01).',
	},

	// --- POS transactions. The PosTransactions list + detail are now declarative
	//     pages (pipelinq-declarative-pages-round1 / pipelinq-pos-mdm-detail-
	//     declarative); only the bespoke cart-editor form view, the detail's
	//     header actions and its two grid widgets stay registered. ---
	PosTransactionTotalsWidget: {
		kind: 'widget',
		component: PosTransactionTotalsWidget,
		...PANEL_WIDGET_META,
		_note: 'PosTransactionDetail grid widget: VAT per rate, subtotal/discount/VAT/total and the invoice split, read from the totals the server stored on the transaction (REQ-BTW-005).',
	},
	PosTransactionPaymentWidget: {
		kind: 'widget',
		component: PosTransactionPaymentWidget,
		...PANEL_WIDGET_META,
		_note: 'PosTransactionDetail grid widget: the split tenders with their balance (TenderEntryPanel). Reloads its tenders on cn:page:refresh.',
	},
	PosTransactionFormView: {
		kind: 'page',
		component: PosTransactionFormView,
		_note: 'Bespoke cart editor: inline line-item rows with product picker + real-time totals; lib has no cart/line-editor page type.',
	},

	// --- POS refunds / returns. The PosRefunds list + detail are now declarative
	//     pages (pipelinq-declarative-pages-round1 / pipelinq-pos-mdm-detail-
	//     declarative). ---
	PosRefundItemsWidget: {
		kind: 'widget',
		component: PosRefundItemsWidget,
		...PANEL_WIDGET_META,
		_note: 'PosRefundDetail grid widget: the cross-schema "Returned items" JOIN (each posRefundLine enriched with its original posTransactionLine; an object-list renders ONE schema and cannot join). Re-reads on cn:page:refresh.',
	},
	PosRefundFormView: {
		kind: 'page',
		component: PosRefundFormView,
		_note: 'Bespoke return editor: select original lines with partial quantities, per-line reason + restock toggle and real-time refund totals; lib has no line-selection/refund page type.',
	},

	// --- POS cash drawer. ---
	CashShiftDropsWidget: {
		kind: 'widget',
		component: CashShiftDropsWidget,
		...PANEL_WIDGET_META,
		_note: "CashShiftDetail grid widget: the cashDrop object-list plus Add drop, which POSTs to /api/pos-shifts/{id}/drop (POS-operator, open-shift and positive-amount checks, server-set droppedBy/droppedAt) instead of the object-list's generic create.",
	},

	// POS staff, POS roles and POS tender types are administrator configuration,
	// not operator surfaces, so they are no longer manifest pages: they render as
	// sections on the Nextcloud admin page (/settings/admin/pipelinq) instead —
	// see PosStaffManager / PosRoleManager / PosTenderTypeManager. The views are
	// imported directly by those managers, so they need no registry entry here.
	// (nav-ia-cleanup)

	// --- POS end-of-day bookkeeping. The Z-report list is a declarative
	//     type:"index" page and the per-report page is now a declarative
	//     type:"detail" page (pipelinq-detail-pages-declarative-r3); only this
	//     grid widget (breakdown tables + bookkeeping projection + re-raise)
	//     stays as host-app code. ---
	// @custom-widget-ratchet exclude replaces the ZReportBookkeepingSection body section (same host code, now a card in the Overview tab); no built-in widget draws an array field as a table
	ZReportBookkeepingWidget: {
		kind: 'widget',
		component: ZReportBookkeepingWidget,
		...PANEL_WIDGET_META,
		_note: "ZReportDetail grid widget, board PqZReport's Boekhouding card: the shillinq bookkeeping status and journal entry id, the manager-gated, idempotent pass-on-again action (POST /api/pos-bookkeeping/post) and the VAT and payment-method breakdowns (arrays on the Z-report, not child records). The GL journal itself is owned by shillinq (pipelinq-bookkeeping-to-shillinq).",
	},
	PosCustomerSettingsView: {
		kind: 'page',
		component: PosCustomerSettingsView,
		_note: 'Admin settings panel for the POS customer-link lookup: search fields, purchase-history depth, marketing-consent sync toggle and the on-account-requires-customer invariant (pos-customer-link, REQ-PCL-006).',
	},

	// --- Cash register audit log (pos-kassakoppeling-audit). The list is a
	//     declared index (KassakoppelingAuditList); its export header action
	//     opens this dialog. ---
	TaxAuthorityExportModal: {
		kind: 'modal',
		component: TaxAuthorityExportDialog,
		propsSchema: null,
		_note: 'Admin-only tax authority export: date range and format, then downloads the signed export package (pos-kassakoppeling-audit REQ-AUDIT-005).',
	},

	// --- Billing categories (billable-categories-and-tags). The Billing categories
	//     PAGES are gone (nav-ia-cleanup) but the schema and its objects stay:
	//     ShillinqWipService reads them, and this widget still charts hours by
	//     category on the Operational dashboard. ---
	BillingCategoryWidget: {
		kind: 'widget',
		component: BillingCategoryWidget,
		...PANEL_WIDGET_META,
		_note: 'Donut chart of hours per billing category for the Dashboard (REQ-BCT-004). Clicking a segment navigates to the time entry list filtered by that category.',
	},

	// --- SLA engine — attainment dashboard (sla-engine-and-escalation Feature 12). ---
	SlaAttainmentBreakdownSection: {
		kind: 'section',
		component: SlaAttainmentBreakdownSection,
		_note: 'In-body section for the declarative type:"dashboard" SlaAttainment page (pipelinq-dashboards-declarative). The four headline KPIs (overall attainment % + total/met/breached) are endpoint-bound stat widgets reading GET /api/sla/attainment, driven by the page bucket + groupBy pageFilters. This section renders the per-group breakdown table (by policy/tier/team/target/customer) the stat grid cannot express; it reads bucket + groupBy props (from @workspace.*) and self-fetches the same endpoint, re-querying on change. The SlaAttainmentService now defaults the period to the current bucket window when no explicit date param is sent, so the dashboard needs no client-side date math.',
	},

	// --- Client / Contact 360 detail in-body sections (kind:'section').
	//     Registered for the declarative type:"detail" ClientDetail /
	//     ContactDetail pages' `config.bodyWidgets`. Each is a self-fetching
	//     sub-feature that reads the live object via props (token-resolved
	//     `@objectId`). CnBodySections renders them as titled body sections
	//     (NOT sidebar tabs) and also `provide`s `cnSectionContext`. ---
	ContactRelationships: {
		kind: 'section',
		component: ContactRelationships,
		_note: 'Outbound/inbound relationship graph for a client or contact; self-fetches by entityId/entityType.',
	},
	ContactChannelsSection: {
		kind: 'section',
		component: ContactChannelsSection,
		_note: 'Typed emails/phones/social profiles for a client or contact (contact-channel-details); self-fetches by entityId/entityType.',
	},
	SubscriptionsSection: {
		kind: 'section',
		component: SubscriptionsSection,
		_note: 'Mailing-list memberships, bound either to a list (listId) or to a contact (contactId); self-fetches the matching endpoint. Kept custom because a membership row renders a STATE chip the declarative object-list widget cannot express, and because the list view leads with per-state counts that summaryAggregates (equality-only, one schema) cannot break out of one field.',
	},
	ListSignupFormWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ListSignupFormWidget',
			ListSignupFormSection,
			({ objectId }) => ({ listId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'The embed code of a mailing list sign-up form, posting to the public subscribe endpoint, with a copy button. Side card on MailingListDetail (PqMailingList).',
	},
	ListSubscriberViewWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ListSubscriberViewWidget',
			ListSubscriberViewSection,
			({ objectId }) => ({ listId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'A still preview of the preference centre a subscriber reaches from every message, with the published lists. Side card on MailingListDetail (PqMailingList).',
	},
	EventParticipantViewWidget: {
		kind: 'widget',
		component: sectionWidget(
			'EventParticipantViewWidget',
			EventParticipantViewSection,
			({ objectData }) => ({ event: objectData }),
			{ card: false },
		),
		...PANEL_WIDGET_META,
		_note: 'What an attendee of a campaign event gets: the confirmation mail, when the reminder follows and the page the cancel link opens. Full-width note above the figures on CampaignEventDetail (PqEvent).',
	},
	ListPublicPagesWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ListPublicPagesWidget',
			ListPublicPagesSection,
			({ objectData }) => ({ listName: String(objectData?.name ?? '') }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'Still previews of the four public pages of a mailing list (check your mail, confirmed, unsubscribe, link expired), reached without signing in through the links in the mails. Side card on MailingListDetail (PqMailingList).',
	},
	JourneyRunsSection: {
		kind: 'section',
		component: JourneyRunsSection,
		_note: 'In-body section for the declarative type:"detail" JourneyDetail page (marketing-integrated-campaigns, placement end). Lists every contact a journey reached and every contact it REFUSED, with the reason in words. Not a declarative object-list widget: that widget renders the stored enum value, and "suppressed_dunning" tells a marketer nothing. The refusal is the whole point of the section, because a journey that reached nobody looks exactly like a journey with a small audience. Self-fetches by journeyId (@objectId).',
	},
	CampaignLandingPageSection: {
		kind: 'section',
		component: CampaignLandingPageSection,
		_note: 'In-body section for the declarative type:"detail" CampaignDetail page (marketing-campaigns, placement end). Hosts the Create landing page action, which dispatches portaliq\'s LandingPageRequestedEvent through POST /api/campaigns/{id}/landing-page and shows portaliq\'s own typed error code verbatim. Not a declarative action: the grammar has no cross-app command, and a generic write dialog would collapse five distinct failure codes into one save error. Self-fetches by campaignId (@objectId).',
	},
	SocialPostVariantsSection: {
		kind: 'section',
		component: SocialPostVariantsSection,
		_note: 'In-body section for the declarative type:"detail" SocialPostDetail page (social-publishing, placement before-body). Shows the RESOLVED text per network (the post body with that network\'s variant merged onto it, the same rule SocialPostService::resolveVariant() applies on the way out), and the approvals taken. NOT a declarative text widget: that widget renders a literal manifest string, not a per-network merge. Re-reads on cn:page:refresh, which SocialPostHeaderActions bumps after a move.',
	},
	SocialPostHeaderActions: {
		kind: 'widget',
		component: SocialPostHeaderActions,
		...HEADER_ACTIONS_META,
		_note: 'SocialPostDetail actionsComponent: the approval step beside Edit, Submit for approval on a draft and Approve / Reject while it waits. POSTs to /api/social-posts/{id}/{submit|approve|reject}, not lifecycleActions (ADR-062 rule 10): an approval has to record WHO decided and when, stamped from the session, which the transition grammar has no field for.',
	},
	SocialPostVariantsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'SocialPostVariantsWidget',
			SocialPostVariantsSection,
			({ objectId }) => ({
				postId: String(objectId || ''),
				hideApprovals: true,
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'SocialPostVariantsSection as a tab widget (board PqSocialPost: "Wat dit per netwerk zegt" in the Overview tab). The approvals stand in the side column\'s Approvals card there, so the section leaves them out.',
	},
	SocialPublicationsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'SocialPublicationsWidget',
			SocialPublicationsSection,
			({ objectId }) => ({ postId: String(objectId || '') }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'SocialPublicationsSection as a tab widget (board PqSocialPost: "Waar het heen ging" in the Overview tab).',
	},
	SocialPublicationsSection: {
		kind: 'section',
		component: SocialPublicationsSection,
		_note: 'In-body section for the declarative type:"detail" SocialPostDetail page (social-publishing, placement end). One row per account the post named, with the failure reason where it did not go out. The Retry button appears only on the two of six failure codes a retry can fix, because a Retry on a dead grant or an unfiled developer application is a button that cannot work. Also hosts the share path for accounts no application may post to: the prepared text, a copy action, a link into the network\'s own composer and the confirmation.',
	},
	CommunicationHistory: {
		kind: 'section',
		component: CommunicationHistory,
		_note: 'Paginated contactmoment feed for an entity; self-fetches by entityType/entityId.',
	},
	ProductSupplyWidget: {
		kind: 'widget',
		component: ProductSupplyCard,
		...PANEL_WIDGET_META,
		_note: 'Supply card on ProductDetail (board PqProduct): manufacturer, unit, weight, dimensions and the Stock tracked line read live from shillinq via GET /api/products/{id}/stock (products-stock-on-hand).',
	},
	ProductTariffsWidget: {
		kind: 'widget',
		component: ProductTariffsCard,
		...PANEL_WIDGET_META,
		_note: 'Fee table on ProductDetail (board PqProduct): the tariffs in force today from product.tariffs, the tariff source, and the day the next tariffs go live.',
	},
	BookingsCard: {
		kind: 'section',
		component: BookingsCard,
		_note: 'Appointment-booking timeline for a customer (client); self-fetches by customerId (REQ-APT-014).',
	},
	ContactmomentQuickLog: {
		kind: 'section',
		component: ContactmomentQuickLog,
		_note: 'Inline contactmoment quick-log form pre-bound to the client (clientId, inline mode). On save it emits @saved; in declarative mode the page is refreshed via the CnDetailPage Refresh action rather than an imperative re-fetch.',
	},
	// @custom-widget-ratchet exclude replaces the ContactmomentQuickLog body section (same host code, now a card in the Contact moments tab); no built-in widget autosaves a server draft of a form
	ContactmomentQuickLogWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ContactmomentQuickLogWidget',
			ContactmomentQuickLog,
			({ objectId }) => ({ clientId: objectId, inline: true }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'The quick log with its server draft as a grid widget, so ClientDetail mounts it on top of the Contact moments tab (contact-moments-keep-draft): the relation-board layout does not reach a body section below the tab strip.',
	},
	ContactLinks: {
		kind: 'section',
		component: ContactLinks,
		_note: 'Call, mail and directions links for a client or contact (platform-phone-on-the-road, REQ-MOB-001): tel:, mailto: and geo: links that keep the value as typed. Placed before the body so they are one tap away on a phone.',
	},
	LogVisitAction: {
		kind: 'section',
		component: LogVisitAction,
		_note: 'Log a visit on a client or lead (REQ-MOB-003): one note and an optional follow-up day; writes an outbound visit contact moment (ticket) and a follow-up crmTask through the object store. Also the LeadDetail actionsComponent, where it binds to the lead and its client from the slot.',
	},
	PartyContactStrip: {
		kind: 'section',
		component: PartyContactStrip,
		_note: 'The client page contact strip (PqCustomer, PqOrganisation): the warnings line and the call, mail, directions and log-a-visit buttons in one card, before the body.',
	},
	PartyContactStripWidget: {
		kind: 'widget',
		component: sectionWidget(
			'PartyContactStripWidget',
			PartyContactStrip,
			({ objectId, objectData }) => ({
				partyId: objectId,
				partyKind: objectData.type || '',
				phone: objectData.phone || '',
				email: objectData.email || '',
				address: objectData.address || '',
			}),
		),
		...PANEL_WIDGET_META,
		_note: 'The contact strip as a widget, so ClientDetail places it in the band across the page, above the tabs and the side column (PqCustomer, PqOrganisation). It draws its own card.',
	},
	// @custom-widget-ratchet exclude no built-in widget can stay hidden until a property unknown at build time holds a value: the data widget draws its empty state on every client and needs its field list in the manifest, while the added fields exist only in the runtime schema
	ClientOtherDetailsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ClientOtherDetailsWidget',
			ClientOtherDetails,
			({ objectData }) => ({ client: objectData }),
		),
		...PANEL_WIDGET_META,
		_note: 'The fields an administrator added to the client schema in OpenRegister (specify-capability-rows 37.1): every property the runtime schema carries that pipelinq does not ship, with its value, in a card of its own on the Overview tab; nothing while none holds a value.',
	},
	PartyIndicatorPanel: {
		kind: 'section',
		component: PartyIndicatorPanel,
		_note: 'The warnings on a client or contact (pipelinq#2036): every party indicator in force, loudest first, with acknowledgement and an add-warning form. Self-fetches GET /api/leaves/party/{partyId}; rendered before the body on ClientDetail and ContactDetail so it is read before contact is made.',
	},
	// --- Contact page sections as grid widgets (detail-pages-read-at-a-glance).
	//     The same components as the section entries above, wrapped so they
	//     sit in the grid and in tab strips instead of a tail below the grid. ---
	ContactAwareObjectList: {
		kind: 'widget',
		component: ContactAwareObjectListWidget,
		...PANEL_WIDGET_META,
		_note: 'CnObjectListWidget whose create goes through POST /api/contacts-sync/create for client and contact, so the required contactsUid is provisioned. The Contacts tab on the client page uses it; a plain object-list POSTs straight to OpenRegister and gets 400 (round5-contact-create-and-task-links).',
	},
	ContactRelationshipsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ContactRelationshipsWidget',
			ContactRelationships,
			({ objectId, objectData, content }) => ({
				entityId: objectId,
				entityType: content.entityType || 'contact',
				entityName: objectData.name || '',
				compact: content.compact === true,
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'ContactRelationships as a grid widget: entityId from the page object, entityType from content (default contact).',
	},
	LeadContactRolesWidget: {
		kind: 'widget',
		component: sectionWidget(
			'LeadContactRolesWidget',
			LeadContactRoles,
			({ objectId }) => ({ leadId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'The contacts on a lead with the role each plays in the deal (PqLead): role relationships, category CRM Rol, from the lead to the contact.',
	},
	LeadExchangeRateWidget: {
		kind: 'widget',
		component: sectionWidget(
			'LeadExchangeRateWidget',
			LeadExchangeRate,
			({ objectData }) => ({
				value: objectData.value ?? 0,
				currency: objectData.currency || '',
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: "The deal value in the client's currency, the converted value and the rate with its source and date (PqLead, pipeline-live-exchange-rates). The server resolves the rate: override, shillinq, then the hand-kept table.",
	},
	TicketDecisionRoutesWidget: {
		kind: 'widget',
		component: sectionWidget(
			'TicketDecisionRoutesWidget',
			TicketDecisionRoutes,
			({ objectId, content }) => ({
				ticketId: objectId,
				hideConvert: content.convert === false,
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: "Head of the ticket page's Decisions tab (ticket-decisions-tab): what the tab holds, the two routes to a decision, and Convert to case. The decision lists are decidiq's leaf, mounted by the manifest.",
	},
	// --- The ticket page's Overview sections as tab widgets (board PqTicket):
	//     the conversation, the dossier asked about, the Woo request and the case
	//     sit inside the Overview tab rather than in a tail below the tab strip. ---
	TicketConversationWidget: {
		kind: 'widget',
		component: sectionWidget(
			'TicketConversationWidget',
			TicketConversationSection,
			() => ({}),
			{ card: true, context: true },
		),
		...PANEL_WIDGET_META,
		_note: 'TicketConversationSection as a tab widget; it reads the ticket from cnSectionContext, which the wrapper provides.',
	},
	DossierSnapshotWidget: {
		kind: 'widget',
		component: sectionWidget(
			'DossierSnapshotWidget',
			DossierSnapshotSection,
			({ objectId }) => ({ objectId }),
		),
		...PANEL_WIDGET_META,
		_note: 'DossierSnapshotSection as a tab widget.',
	},
	WooConversionWidget: {
		kind: 'widget',
		component: sectionWidget(
			'WooConversionWidget',
			QuestionConversionSection,
			({ objectId }) => ({ objectId }),
		),
		...PANEL_WIDGET_META,
		_note: 'QuestionConversionSection as a tab widget.',
	},
	RequestConversionWidget: {
		kind: 'widget',
		component: sectionWidget(
			'RequestConversionWidget',
			RequestConversionSection,
			({ objectId }) => ({ requestId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'RequestConversionSection (Convert to case) as a tab widget.',
	},
	ResidentViewWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ResidentViewWidget',
			ResidentViewSection,
			({ objectId, objectData }) => ({
				ticketId: objectId,
				ticketType: objectData.ticketType || '',
				customerMessage: objectData.customerMessage || '',
				status: objectData.status || '',
			}),
		),
		...PANEL_WIDGET_META,
		_note: 'ResidentViewSection as a tab widget.',
	},
	ContactsSyncWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ContactsSyncWidget',
			ContactsSyncSection,
			({ objectId, objectData, content }) => ({
				entityId: objectId,
				entityType: content.entityType || 'contact',
				contactsUid: objectData.contactsUid || '',
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: "The record's card in Nextcloud Contacts: synced or not, its address book, its last change, and Update in Contacts (write-back). Side card on ContactDetail (PqContactPerson).",
	},
	ContactChannelsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'ContactChannelsWidget',
			ContactChannelsSection,
			({ objectId, content }) => ({
				entityId: objectId,
				entityType: content.entityType || 'contact',
				compact: content.compact === true,
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'ContactChannelsSection as a grid widget.',
	},
	MessagingConversationWidget: {
		kind: 'widget',
		component: sectionWidget(
			'MessagingConversationWidget',
			MessagingConversationSection,
			({ objectId, content }) => ({
				entityId: objectId,
				entityType: content.entityType || 'contact',
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'MessagingConversationSection as a grid widget.',
	},
	SubscriptionsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'SubscriptionsWidget',
			SubscriptionsSection,
			({ objectId }) => ({
				contactId: objectId,
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'SubscriptionsSection bound to the page contact, as a grid widget.',
	},
	BrpContactWidget: {
		kind: 'widget',
		component: sectionWidget(
			'BrpContactWidget',
			BrpContactPanel,
			({ objectId }) => ({
				contactId: objectId,
			}),
		),
		...PANEL_WIDGET_META,
		_note: 'BrpContactPanel as a grid widget, for the Profile tab of ContactDetail.',
	},
	BrpContactPanel: {
		kind: 'section',
		component: BrpContactPanel,
		_note: 'BSN / BRP lookup + reveal panel for a contact; self-fetches by contactId, emits @contact-updated (bsn-validatie-en-brp-lookup).',
	},
	RecordMergesSection: {
		kind: 'section',
		component: RecordMergesSection,
		_note: 'Merges section on a client or contact (clients-reversible-merge REQ-CRM-002/003): the OpenRegister mergeOperation rows this record survived, with Undo through merge#reverse while the reversal window is open and the date the merge became final after it. Kept custom because no declarative widget offers a per-row action that posts to an endpoint and the open/final state is computed from mergedAt plus the window. Self-fetches by recordId (@objectId).',
	},
	ClientSatisfactionSection: {
		kind: 'section',
		component: ClientSatisfactionSection,
		_note: 'Per-client satisfaction panel (customer-satisfaction-closed-loop): NPS, average rating, response count, 90-day trend and the three latest comments from GET /api/satisfaction/client/{clientId}, with an empty state for a client nobody has surveyed.',
	},
	SurveyResponseRateWidget: {
		kind: 'widget',
		component: SurveyResponseRateWidget,
		...PANEL_WIDGET_META,
		_note: 'Satisfaction survey response rate for the Operational dashboard (customer-satisfaction-closed-loop): answered out of delivered, suppressed and failed counted beside the rate, one line per channel, from GET /api/satisfaction/response-rate.',
	},
	ClientIdentifiersSection: {
		kind: 'section',
		component: ClientIdentifiersSection,
		_note: "The organisation's official numbers (clients-registry-numbers-and-enrichment, D5): KvK, RSIN, VAT, DUNS and OIN with the status, date and source of the last register check, an Add form and Check on a KvK or VAT number (POST /api/clients/{id}/identifiers/check). Reads `identifiers` off the client (`@object.identifiers`) and saves the list through OpenRegister, which refuses a malformed number (ClientIdentifierFormatGuard).",
	},
	ClientRiskSection: {
		kind: 'section',
		component: ClientRiskSection,
		_note: "The client's churn risk (clients-history-summary-and-risk, D4): the level as a badge with every reason behind it, its points and links to the records it names. Reads `churnRisk` off the client (`@object.churnRisk`); ClientRiskService writes it.",
	},
	ClientHistorySummarySection: {
		kind: 'section',
		component: ClientHistorySummarySection,
		_note: 'History summary card (clients-history-summary-and-risk, REQ-CIN-002): Summarise asks GET /api/clients/{id}/history-summary for a few generated sentences about the last 90 days the viewer may read, with the records read and the time. Without hermiq the card says summarising is not available and has no button. Nothing is stored.',
	},
	ClientBillingHandoffSection: {
		kind: 'section',
		component: ClientBillingHandoffSection,
		_note: 'Manager-gated "Send to billing" action for a client (time-billing-handoff-emit): self-fetches GET /api/billing/handoff/{clientId}/availability and posts the chosen period\'s approved, un-billed time entries to shillinq\'s time-intake as one idempotent batch. Falls back to the existing Shillinq deep-link when the real emit is disabled/unavailable or the user is not a billing-handoff manager.',
	},
	MessagingConversationSection: {
		kind: 'section',
		component: MessagingConversationSection,
		_note: "Outbound WhatsApp/SMS conversation feed for a client or contact (outbound-messaging-provider-wiring). Self-fetches message/conversation rows by contactId + the composer preflight facts; on ClientDetail (no client-level FK on message/conversation) it resolves the client's linked contacts client-side and lets the agent pick which contact to converse with. Hosts the SendMessageModal composer.",
	},

	// --- ADR-051 semantic-object-handoff emit side (semantic-handoff-emit).
	//     Registered for TicketDetail / ContractDetail's declarative
	//     `config.bodyWidgets`. Each self-fetches its GET .../availability
	//     endpoint by @objectId and hides entirely (not disabled) when no
	//     installed app implements the target kind. ---
	RequestConversionSection: {
		kind: 'section',
		component: RequestConversionSection,
		_note: '"Convert to case" action for the TicketDetail page (semantic-handoff-emit; formerly RequestDetail, retired by unify-ticket-supertype). Self-fetches GET /api/handoff/request/{id}/availability by @objectId; renders the button only when canConvert (an ns#Case implementer is installed AND status is in_progress). On success shows the converted notice + a copyable caseReference — the target app is kind-addressed and unknown to the frontend, so no precise cross-app route can be built.',
	},
	DossierSnapshotSection: {
		kind: 'section',
		component: DossierSnapshotSection,
		_note: "The dossier a resident asked about, on TicketDetail (questions-about-a-citizen-dossier REQ-QCD-006): reads the ticket's subjectReference snapshot and lists the documents as links to the public publications. Never reads the dossier itself; renders nothing for a ticket without a snapshot.",
	},
	TicketConversationSection: {
		kind: 'section',
		component: TicketConversationSection,
		_note: "simple-ticket-page. The customer's portal replies and the employee's answers as one thread (library CnConversationThread), read only. It reads the ticket from cnSectionContext. Answers are written in TicketAnswerDialog, so one component saves them.",
	},
	CustomerReplySection: {
		kind: 'section',
		component: CustomerReplySection,
		_note: "Answer the customer on a request or complaint (questions-about-a-citizen-dossier REQ-QCD-007, messaging-saved-replies-and-resend D5): portal replies oldest first, a text area bound to customerMessage, a saved reply picker (messaging-saved-replies-and-resend) and Send answer with a waiting-for-the-customer checkbox (status awaiting_customer, PqTicketReply board). Writes through the object store, so portaliq's change rule pipelinq.question.answered hears the change.",
	},
	QuestionConversionSection: {
		kind: 'section',
		component: QuestionConversionSection,
		_note: '"Convert to Woo request" on TicketDetail (questions-about-a-citizen-dossier REQ-QCD-008, hydra woo-citizen-journey C5): self-fetches GET /api/tickets/{id}/woo-request/availability and renders only when dossiq\'s WooRequestIntake answers and the ticket is an unconverted question about a dossier.',
	},
	ResidentViewSection: {
		kind: 'section',
		component: ResidentViewSection,
		_note: 'What the resident sees on a request ticket (portal-resident-view-preview): the resident portal panel and, with portaliq and a client, the organisation portal panel, both from GET /api/tickets/{id}/resident-view, plus the line that everything else stays internal. Renders nothing on complaint and interaction tickets, so it carries its own heading instead of a section title.',
	},
	LeadSignalsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'LeadSignalsWidget',
			LeadSignalsSection,
			({ objectId, objectData, content }) => ({
				leadId: String(objectId),
				signals: Array.isArray(objectData.signals) ? objectData.signals : [],
				portalName: content.portalName || '',
			}),
		),
		...PANEL_WIDGET_META,
		_note: "The Signalen card of board PqLead as a side-column card: an opened, not accepted quote and an open portal question derived, then the lead's own signals. Draws its own card and nothing when there is no line; content.portalName names the portal in the quote line.",
	},
	RoutingSuggestionWidget: {
		kind: 'widget',
		component: sectionWidget(
			'RoutingSuggestionWidget',
			RoutingSuggestionSection,
			({ objectId, objectData, content }) => ({
				objectId,
				category: objectData.category || '',
				entityType: content.entityType || 'request',
				objectType: content.objectType || 'ticket',
				assignee: objectData.assignee || '',
			}),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'RoutingSuggestionSection as a side-column card (PqLead "Voorgestelde medewerkers"): the record category and assignee come from the page object.',
	},
	RoutingSuggestionSection: {
		kind: 'section',
		component: RoutingSuggestionSection,
		_note: 'Suggested colleagues for the TicketDetail and LeadDetail pages (pipelinq#2039, pipelinq#2049): mounts RoutingSuggestionPanel for @objectId (ranked by skill match on the record category, availability and workload, capped per agent by maxConcurrent) and writes the chosen colleague into the record assignee through the object store.',
	},
	ContractInvoicingSection: {
		kind: 'section',
		component: ContractInvoicingSection,
		_note: '"Send to invoicing" action for the ContractDetail page (semantic-handoff-emit). Self-fetches GET /api/handoff/contract/{id}/availability by @objectId; renders the button only when canSend (an ns#Invoice implementer is installed AND status is active). Sending does not change the contract\'s own status (a recurring contract stays active for the next interval), so the button remains available after a send; shows a success notice + copyable invoiceReference for the most recent send.',
	},

	// --- BI export + data-warehouse sink. ---
	ExportJobsView: {
		kind: 'page',
		component: ExportJobsView,
		_note: 'Export-job list with per-row Test-run + Enable/Disable actions calling the export controller; declarative index cannot trigger the test/enable endpoints.',
	},
	// --- Client retention review (platform-client-retention). ---
	RetentionReviewView: {
		kind: 'page',
		component: RetentionReviewView,
		_note: "Destruction lists holding clients or contact persons, read from OpenRegister's archival API, with Approve and Reject on each list; the lists live in OpenRegister, not in a pipelinq schema, so no index page can render them.",
	},
	ExportJobFormView: {
		kind: 'page',
		component: ExportJobFormView,
		_note: 'Export-job create/edit form (schemas multi-select, destination, format/mode, watermark, cron, row filter, PII column allowlist) with an inline Test-run action.',
	},
	ExportDestinationsView: {
		kind: 'page',
		component: ExportDestinationsView,
		_note: 'Export-destination list with a per-row Test-connection action calling the export controller.',
	},
	ExportDestinationFormView: {
		kind: 'page',
		component: ExportDestinationFormView,
		_note: 'Export-destination create/edit form (type, OpenConnector source, path template, compression, encryption) with an inline Test-connection action.',
	},
	KccAgentPanelView: {
		kind: 'page',
		component: KccAgentPanelView,
		_note: "The contact-centre agent panel during a call: who is on the line and their open items in pipelinq and other apps, from the agent's own mirrored call (kcc-agent-panel task 2).",
	},
	BulkChangesView: {
		kind: 'page',
		component: BulkChangesView,
		_note: 'The bulk changes this person made to clients and contacts, with Undo through the OpenRegister reversal while its window is open (clients-bulk-edit-and-undo D4).',
	},
	ExportRunsView: {
		kind: 'page',
		component: ExportRunsView,
		_note: 'Export-run history list with a per-row Retry action for failed/partial runs.',
	},
	ExportRunDetailView: {
		kind: 'page',
		component: ExportRunDetailView,
		_note: 'Export-run detail: file manifest, schema snapshots with detected drift, error log and a Retry action; fetched via the export run-detail endpoint.',
	},

	// CTI telephony, outbound WhatsApp/SMS messaging and the POS payment providers
	// are administrator configuration, so they are no longer manifest pages: they
	// render as sections on the Nextcloud admin page (/settings/admin/pipelinq),
	// which is where an admin already goes to configure an app and where NC's own
	// admin delegation applies. Settings.vue imports the views directly, so they
	// need no registry entry here. (nav-ia-cleanup)

	// --- Marketing blasts (marketing-segmentation-and-blast slice 07). The
	//     Blasts list is now a declarative type:"index" page
	//     (pipelinq-declarative-pages-round1). ---
	BlastMonitorView: {
		kind: 'page',
		component: BlastMonitorView,
		_note: 'Live blast monitor (marketing-segmentation-and-blast 07): progress bar + ETA, totals grid (queued/sent/delivered/bounced/opened/clicked/unsubscribed/complained), reverse-chronological event timeline (last 50), cancel action while sending; polls /api/blasts/:id every 2 seconds and stops on sent/failed/cancelled.',
	},
	BlastPerformanceDashboardView: {
		kind: 'page',
		component: BlastPerformanceDashboardView,
		_note: 'Post-send performance dashboard (marketing-segmentation-and-blast 08): three tabs — Overview (sortable blast table with sent/delivered/open-rate/click-rate/unsubscribed), A/B Testing (side-by-side variant comparison + chi-square p-value once each arm has >=500 delivered and 24h elapsed since send), Attribution (per-blast attributed deal count + summed EUR value from GET /api/blasts/:id/attribution).',
	},
	SocialAccountsView: {
		kind: 'page',
		component: SocialAccountsView,
		_note: "Connected social accounts, and the only place a connection is started, restarted or ended (social-publishing). Custom rather than type:index because Connect is a three-step conversation the grammar has no verb for: Pipelinq answers WHAT to connect, the BROWSER posts that to OpenRegister's own connect endpoint with the user's session, and the consent screen returns to this page's own path. The authorization code and the token never pass through Pipelinq (rule 2 of the marketing architecture, ADR-064). One component serves both SocialAccounts and SocialAccountDetail: the account has to be in the PATH because OpenRegister's safeReturnUrl() drops a query string.",
	},
	SocialPostFormView: {
		kind: 'page',
		component: SocialPostFormView,
		_note: 'New-post route wrapper (social-publishing). Mounts SocialPostComposeModal in create mode. The per-network variants, the live character count against each network\'s own limit and the submit-for-approval step have no declarative equivalent, so there is no generic type:"form" page here. On save, navigates to the new post\'s SocialPostDetail.',
	},
	SocialPerformanceView: {
		kind: 'page',
		component: SocialPerformanceView,
		_note: 'Engagement ranking per network (social-publishing). Custom because the ranking divides engagement by the follower count the daily pull recorded onto the account, which no single-schema declarative view expresses. Renders its table shell BEFORE the one request that fills it, which is the pipelinq#1781 rule: never await a per-object fan-out before painting.',
	},
	WeeklyReviewView: {
		kind: 'page',
		component: WeeklyReviewView,
		_note: 'The weekly marketing review (marketing-integrated-campaigns, ADR-112): what moved, what to try and three topic ideas, from ONE GET /api/weekly-review. Reached as a card on the Reports page and never as a menu entry of its own. Custom because the response aggregates four collections into one narrative record and names the sources it could not read, which no declarative index or dashboard primitive expresses. It also renders the ADR-088 mark when an agent wrote the summary.',
	},
	CampaignLandingPageWidget: {
		kind: 'widget',
		component: sectionWidget(
			'CampaignLandingPageWidget',
			CampaignLandingPageSection,
			({ objectId }) => ({ campaignId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: "CampaignLandingPageSection as a card of the campaign page's Overview tab (PqCampaign).",
	},
	CampaignReportWidget: {
		kind: 'widget',
		component: sectionWidget(
			'CampaignReportWidget',
			CampaignReportView,
			({ objectId }) => ({ campaignId: objectId }),
		),
		...PANEL_WIDGET_META,
		_note: "The campaign report as a card of the campaign page's Overview tab (PqCampaign): one GET /api/campaigns/{id}/report.",
	},
	JourneyRunsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'JourneyRunsWidget',
			JourneyRunsSection,
			({ objectId }) => ({ journeyId: objectId, showSubtitle: false }),
		),
		...PANEL_WIDGET_META,
		chrome: 'card',
		_note: "JourneyRunsSection as a card of the journey page's Overview tab (PqJourney). `chrome: card` makes the library draw the titled card with the manifest subtitle, so the section leaves its own line out.",
	},
	CampaignReportSection: {
		kind: 'section',
		component: CampaignReportView,
		_note: 'The campaign report as a section of the declarative CampaignDetail page (PqCampaign): the same component with a campaignId (@objectId), which drops the campaign picker and draws the tiles and the per-channel table under the attribution model picker. One GET /api/campaigns/{id}/report, as on the report page.',
	},
	CampaignReportView: {
		kind: 'page',
		component: CampaignReportView,
		_note: 'The campaign report (marketing-campaigns, ADR-112): reach and clicks per channel, submissions, leads with the basis each one closed on, attributed value under first touch, last touch and linear, and the recorded cost, all from ONE GET /api/campaigns/{id}/report. Custom because the response joins four schemas plus shillinq AR invoices and carries three precomputed models, which no declarative index or dashboard primitive expresses; switching the model re-reads nothing.',
	},
	KeywordIntelligenceView: {
		kind: 'page',
		component: KeywordIntelligenceView,
		_note: 'Keyword proposals (marketing-search-intelligence): position buckets, striking-distance queries, cannibalisation findings and content gaps, all derived at read time from the searchQueryDaily rows and served by ONE GET /api/marketing/keyword-proposals. Custom because none of the four is a collection: they are computations over rows, and the keywordTarget objects the page can create are the output rather than the input. Confirming a proposal opens KeywordTargetConfirmModal, which is the only path in the product that writes a keywordTarget.',
	},
	CompetitorWatchesView: {
		kind: 'page',
		component: CompetitorWatchesView,
		_note: 'Competitor watches and their events (marketing-search-intelligence). Custom rather than a declarative index over watchEvent because the page joins three schemas in one read and shows each watch\'s LAST OUTCOME next to it, which is what tells "they published nothing" apart from "we could not read it"; a plain event list renders both as an empty table. It also carries a per-watch run action, and renders an unscored event as "not scored" rather than as a zero.',
	},
	SearchQueriesView: {
		kind: 'page',
		component: SearchQueriesView,
		_note: 'Search Console top queries (marketing-campaign-attribution): one row per query with clicks and impressions summed and an impression-weighted position over a selectable window, from GET /api/marketing/search-queries; empty state points at the Marketing traffic settings. Custom because the page is an aggregation, which no declarative index primitive expresses.',
	},

	// --- Mobile timer (time-entry-mobile-offline 2.1, board PqMobile). ---
	MobileTimerView: {
		kind: 'page',
		component: MobileTimerView,
		_note: 'Start, Pause and Stop on a client or a lead, also offline: nextcloud-vue CnTimeCapture books a TimeManager time entry through OpenRegister and keeps it in the offline queue pipelinq-time until there is a connection.',
	},

	// --- Personal booking link (specify-capability-rows 34.1, board PqBookingLink). ---
	MyBookingLinkView: {
		kind: 'page',
		component: MyBookingLinkView,
		_note: "The signed-in user's booking link with copy, send by email and switch off; the recipient opens the public /book/{token} page.",
	},

	// --- Appointment booking — admin views (appointment-booking 11 of 12). ---
	ServiceDetailView: {
		kind: 'page',
		component: ServiceDetailView,
		_note: 'Service detail + edit page with the multiStep sub-table editor and deposit / cancellation policy cards; the server expires the cached availability on save (REQ-APT-015).',
	},
	ResourceDetailView: {
		kind: 'page',
		component: ResourceDetailView,
		_note: 'Resource detail + edit page with the 7-weekday workingHours grid, vacation list, validation (open<close, startDate<=endDate) and per-resource cache invalidation on save (REQ-APT-002).',
	},
	// --- Booking detail is now a declarative type:"detail" page
	//     (pipelinq-pos-mdm-detail-declarative); the booking's flat fields
	//     auto-render and this in-body section carries what no primitive
	//     expresses: the inline notes editor, the resourceAssignments +
	//     statusHistory array-on-object tables, and the computed timeline. The
	//     six TIME-WINDOW-gated admin actions are the page's actionsComponent. ---
	BookingDetailSection: {
		kind: 'section',
		component: BookingDetailSection,
		_note: 'Booking in-body section for the declarative type:"detail" BookingDetail page. Self-fetches by @objectId and re-reads on cn:page:refresh.',
	},
	// --- Booking page parts as grid widgets (booking-and-service-pages). Each
	//     renders one part of BookingDetailSection, so the page can put them in
	//     its grid and its tab strip. The timeline is the library's `timeline`
	//     widget type (review-part-two). ---
	BookingContextWidget: {
		kind: 'widget',
		component: sectionWidget(
			'BookingContextWidget',
			BookingDetailSection,
			({ objectId }) => ({ bookingId: objectId, part: 'context' }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'BookingDetail: the service and customer names and the deposit state, resolved across schemas.',
	},
	BookingCustomerWidget: {
		kind: 'widget',
		component: sectionWidget(
			'BookingCustomerWidget',
			BookingDetailSection,
			({ objectId }) => ({ bookingId: objectId, part: 'customer' }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'BookingDetail side card (PqAppointment Inwoner): the customer with phone, e-mail and a link to their page.',
	},
	BookingWhenWidget: {
		kind: 'widget',
		component: sectionWidget(
			'BookingWhenWidget',
			BookingDetailSection,
			({ objectId }) => ({ bookingId: objectId, part: 'when' }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'BookingDetail side card (PqAppointment Wanneer en waar): the day and time, the location, the handler, the reminder and Send reminder.',
	},
	BookingAssignmentsWidget: {
		kind: 'widget',
		component: sectionWidget(
			'BookingAssignmentsWidget',
			BookingAssignments,
			({ objectId }) => ({ bookingId: objectId }),
			{ card: true },
		),
		...PANEL_WIDGET_META,
		_note: 'BookingDetail (PqAppointment Toegewezen resources): the resourceAssignments array-on-object table in a titled card, with resource names, types, times and a status pill.',
	},
	BookingHeaderActions: {
		kind: 'widget',
		component: BookingHeaderActions,
		...HEADER_ACTIONS_META,
		_note: 'BookingDetail actionsComponent: the six admin actions beside Edit. lifecycleActions is intentionally NOT used even though booking has an x-openregister-lifecycle: the real transitions POST to BookingService endpoints with side-effects (confirmation/reminder emails, no-show fees) and time-window gating, and Reschedule creates a new booking UUID — OR /transition would only flip status and bypass those.',
	},

	// --- KCC Werkplek — declarative agent workspace (pipelinq-werkplek-declarative).
	//     The page is a type:"dashboard"; one host widget covers the piece that
	//     isn't pure OpenRegister data: the header agent-availability toggle. ---
	WerkplekHeaderActions: {
		kind: 'widget',
		component: WerkplekHeaderActions,
		...HEADER_ACTIONS_META,
		_note: 'Workspace header actionsComponent: agent availability toggle, hydrated from /api/kcc-werkplek/state.',
	},
	WerkplekClientSelect: {
		kind: 'widget',
		component: WerkplekClientSelect,
		...HEADER_ACTIONS_META,
		_note: 'Workspace title-meta slot: the client in focus, written to @workspace.selectedClient.',
	},

	// --- xWiki integration (xwiki-integration). ---
	XWikiDashboardWidget: {
		kind: 'widget',
		component: XWikiDashboardWidget,
		...PANEL_WIDGET_META,
		_note: 'Dashboard wrapper for the reusable XWikiWidget — pre-binds admin-configured xwiki_default_space + showSearch=true. Rendered as widget-xwiki on the Dashboard page.',
	},
	XWikiWidget: {
		kind: 'widget',
		component: XWikiWidgetComponent,
		...PANEL_WIDGET_META,
		_note: 'Reusable compact xWiki article-list card. Consumed by the dashboard widget wrapper, detail-page widgets, and ad-hoc embeds. Filters by space / tags / query.',
	},
	XWikiSidebarTab: {
		kind: 'widget',
		component: XWikiSidebarTabComponent,
		...SIDEBAR_TAB_META,
		_note: 'xWiki detail-sidebar panel with search / space-browser / article-viewer modes. Mounted on client / lead / request detail pages.',
	},
	XWikiArticleViewer: {
		kind: 'widget',
		component: XWikiArticleViewer,
		...PANEL_WIDGET_META,
		_note: 'Inline xWiki HTML viewer used by the sidebar tab; consumes the xwiki Pinia store directly.',
	},
	// --- AVG (GDPR data-subject request) workflow migrated to OpenRegister
	//     (ADR-047 Phase 3 / consume-or-dsar): the dashboard/detail/intake views
	//     and their bespoke components were removed. OR's case engine owns the
	//     DSAR lifecycle; handlers reach OR's AVG page (/apps/openregister/avg)
	//     from OpenRegister's own menu. Pipelinq contributes evidence via
	//     PipelinqEvidenceSourceProvider. ---
	// --- Master Data Management (MDM) steward surfaces migrated to OpenRegister
	//     (ADR-045 #D): the list/detail, duplicate-candidates, data-quality and
	//     sync-queue views + the golden-record/conflict/merge sections & modals
	//     are removed from pipelinq. OR hosts them, driven by the masterEntity
	//     x-openregister-survivorship / x-openregister-merge annotations; a
	//     single "Data quality" nav entry deep-links to OR's surface. ---

	// --- Flows (ADR-110 Decision 4). ---
	// The shared CnFlowIndexPage / CnFlowDetail surfaces over OpenRegister's
	// native flow store, scoped `app: "pipelinq"` so this app sees only its
	// own. Only the SIDEBAR is an app component; the list and the canvas are
	// the shared `flows` / `flow-detail` manifest page types.
	FlowDetailSidebar: {
		kind: 'page',
		component: FlowDetailSidebar,
		_note: 'CnFlowSidebar in the NC app sidebar; shares useFlowStore with the canvas.',
	},

	// --- Create modals (kind:"modal"), opened by a manifest header action's
	//     type:"open-modal" + target. These keep the BESPOKE create forms —
	//     a client picker that can create a client inline, and a contact
	//     picker scoped to it — which the generic schema-driven open-form
	//     dialog cannot express. Placement stays declarative; only the form
	//     body is app-owned. CnAppRoot mounts these and forwards `close`, so
	//     each dialog routes to its own detail page on success. ---
	// "E-mail koppelen" on the client page's Activity card (PqCustomer,
	// PqOrganisation): the library's Mail picker plus the link to the record.
	// Registered when the library ships it.
	...(NextcloudVue.CnEmailLinkDialog
		? {
				EmailLinkDialog: {
					kind: 'modal',
					component: NextcloudVue.CnEmailLinkDialog,
					propsSchema: null,
				},
			}
		: {}),
	// Link to a client on the ticket page (PqConvertRequest, decision 179).
	LinkSubmissionToClientModal: {
		kind: 'modal',
		component: LinkSubmissionToClientModal,
		propsSchema: null,
	},
	// Link each question of a Nextcloud Forms form to a destination field (board PqIntakeForm, Koppeling).
	WebFormBindingModal: {
		kind: 'modal',
		component: WebFormBindingModal,
		propsSchema: null,
	},
	// Link a form from Nextcloud Forms as a draft website form (board PqIntakeForm).
	WebFormLinkFormsModal: {
		kind: 'modal',
		component: WebFormLinkFormsModal,
		propsSchema: null,
	},
	// Publish a website form after the check (board PqIntakeForm, panel Publiceren).
	WebFormPublishModal: {
		kind: 'modal',
		component: WebFormPublishModal,
		propsSchema: null,
	},
	PrintReceiptModal: {
		kind: 'modal',
		component: PrintReceiptModal,
		propsSchema: null,
		_note: 'Print a receipt. Target of the print-receipt header action on PosTransactionDetail (props: transactionId); reads the active receipt templates itself.',
	},

	EmailReceiptModal: {
		kind: 'modal',
		component: EmailReceiptModal,
		propsSchema: null,
		_note: 'Email a receipt. Target of the email-receipt header action on PosTransactionDetail (props: transactionId); reads the active receipt templates itself.',
	},

	LetterFromTemplateModal: {
		kind: 'modal',
		component: LetterFromTemplateModal,
		propsSchema: null,
		_note: 'Make a letter. Target of the make-letter header action on ClientDetail and TicketDetail; reads the record id from the route.',
	},

	LogVisitModal: {
		kind: 'modal',
		component: LogVisitModal,
		propsSchema: null,
		_note: "Log a visit from the lead page's More menu (board zuidwaard/PqLead keeps three buttons): LogVisitDialog, a visit contact moment on the lead and its client, an optional follow-up task. Target of the log-visit header action on LeadDetail; reads the lead id from the route.",
	},

	RecordAcceptanceModal: {
		kind: 'modal',
		component: RecordAcceptanceModal,
		propsSchema: null,
		_note: "Record that the client accepted the lead's sent quote (board zuidwaard/PqLead, Akkoord vastleggen): the name and moment on the quote, then its accept transition, as the user. Target of the record-acceptance header action on LeadDetail; reads the lead id from the route.",
	},

	SendQuoteReminderModal: {
		kind: 'modal',
		component: SendQuoteReminderModal,
		propsSchema: null,
		_note: "Remind the client of the lead's sent quote that waits for them (board zuidwaard/PqLead, Herinnering sturen): a mail to the lead's recipient and an outbound contact moment, through POST /api/leads/{id}/quotes/reminder. Target of the send-reminder header action on LeadDetail; reads the lead id from the route.",
	},

	SendQuoteForSigningModal: {
		kind: 'modal',
		component: SendQuoteForSigningModal,
		propsSchema: null,
		_note: "Send the lead's sent quote that waits for the client to them to sign (capability row portal-sign): filinq mails the lead's recipient a signing link for the quote's PDF and the client signs in the portal, through POST /api/leads/{id}/quotes/signing. Target of the send-for-signing header action on LeadDetail, shown only while filinq is there; reads the lead id from the route.",
	},

	SendQuoteModal: {
		kind: 'modal',
		component: SendQuoteModal,
		propsSchema: null,
		_note: "Send a quote from the lead's lines (products-quote-from-lead). Target of the send-quote header action on LeadDetail, shown only while filinq is there; reads the lead id from the route.",
	},

	LeadCreateDialog: {
		kind: 'modal',
		component: LeadCreateDialog,
		propsSchema: null,
		_note: "New Lead. Target of the Sales/Operational dashboards' new-lead header action and the Leads index Add button.",
	},

	BrpClientCheckDialog: {
		kind: 'modal',
		component: BrpClientCheckDialog,
		propsSchema: null,
		_note: 'brp-verifies-the-client. Target of "Look up in the BRP" on the werkplek\'s "Who is it" card (board PqWorkspaceCustomer): BSN, what was checked and the purpose binding, POST /api/brp/lookup with verifiedClient so the client records its verified identity.',
	},

	ContactLogDialog: {
		kind: 'modal',
		component: ContactLogDialog,
		propsSchema: null,
		_note: 'contact-log-dialog. Target of the ticket page Log contact action: board PqTicketLogContact (channel, direction, date and time, duration, subject, notes, customer). Saves a ticket of type interaction under the ticket the route names.',
	},

	TicketAnswerDialog: {
		kind: 'modal',
		component: TicketAnswerDialog,
		propsSchema: null,
		_note: 'simple-ticket-page. Target of the ticket page Answer action in the simple structure. Wraps CustomerReplySection unchanged and asks the page to reload on close.',
	},

	// Form fields the edit forms mount by `widget` name (board PqEditTicket:
	// Categorie and Benodigde vaardigheid picked by their words;
	// edit-ticket-selects-in-words).
	TicketCategoryField: {
		kind: 'form-field',
		component: TicketCategoryField,
		appliesTo: ['ticket.category'],
		propsSchema: null,
		_note: 'A ticket category picked from the tenant ticketCategory list by name; stores the key.',
	},

	SkillField: {
		kind: 'form-field',
		component: SkillField,
		appliesTo: ['ticket.agent_skill'],
		propsSchema: null,
		_note: 'The skill a ticket needs, picked from the active skills by title.',
	},

	PipelineStageField: {
		kind: 'form-field',
		component: PipelineStageField,
		appliesTo: ['ticket.stage', 'lead.stage'],
		propsSchema: null,
		_note: "A ticket or lead stage picked by name from the chosen pipeline's stages; writes stageOrder beside it, and a newly chosen pipeline puts the record on its first open stage.",
	},

	PortalAccountDialog: {
		kind: 'modal',
		component: PortalAccountDialog,
		propsSchema: null,
		_note: "client-portal-account: a contact's portal account on the client's portal (create, state, send the invitation again). Opened from the contacts list on the client page; staff never see a password.",
	},

	DeleteClientDialog: {
		kind: 'modal',
		component: DeleteClientDialog,
		propsSchema: null,
		_note: 'Delete a client; names its linked contact persons, open leads and open requests first (client-management: Client Deletion).',
	},

	RequestCreateDialog: {
		kind: 'modal',
		component: RequestCreateDialog,
		propsSchema: null,
		_note: 'New Request (ticketType=request). Target of the Customer Support new-request header action.',
	},

	ClientCreateDialog: {
		kind: 'modal',
		component: ClientCreateDialog,
		propsSchema: null,
		_note: 'New Client, contact-first via POST /api/contacts-sync/create. Also the Clients index Add button (createModal).',
	},

	ContactCreateDialog: {
		kind: 'modal',
		component: ContactCreateDialog,
		propsSchema: null,
		_note: 'New contact, contact-first via POST /api/contacts-sync/create (the same path as the Contacts index createOverride). Registered so Paste or scan can open it prefilled with `values`; then it opens the new contact after Save.',
	},
	ContactCaptureModal: {
		kind: 'modal',
		component: ContactCaptureModal,
		propsSchema: null,
		_note: 'Paste or scan (clients-contact-capture REQ-CCC-001/002). Target of the paste-or-scan header action on the Clients and Contacts index pages: pasted text or a card photo becomes proposed fields via POST /api/contact-capture/parse, and Use these fields opens the `createModal` (ClientCreateDialog or ContactCreateDialog) prefilled. Saves nothing itself.',
	},

	ContactImportDialog: {
		kind: 'modal',
		component: ContactImportDialog,
		propsSchema: null,
		_note: 'Import from Nextcloud Contacts (PqImportContacts). Target of the import header button on the Contacts index; imports the marked addressbook cards as contacts.',
	},
	OrganisationEnrichDialog: {
		kind: 'modal',
		component: OrganisationEnrichDialog,
		propsSchema: null,
		_note: 'Fill in missing details from the KvK (PqEnrichOrganisations). Target of the bulk action on the Clients list; receives the selection as selectedIds.',
	},
	BulkFillFromKvkModal: {
		kind: 'modal',
		component: BulkFillFromKvkModal,
		propsSchema: null,
		_note: 'Fill in from KvK on the selected organisations (clients-registry-numbers-and-enrichment, REQ-CRN-003): a previewed OpenRegister bulk job of pipelinq:fill-from-kvk that fills empty place, legal form and industry only, undoable from Bulk changes. Target of the bulk action on the Clients list; receives the selection as selectedIds and the register and schema slugs as props.',
	},
	BulkChangeFieldModal: {
		kind: 'modal',
		component: BulkChangeFieldModal,
		propsSchema: null,
		_note: 'Change one field on the selected clients or contacts through an OpenRegister bulk job (clients-bulk-edit-and-undo). Target of the Change a field bulk action on the Clients and Contacts lists; receives the selection as selectedIds and the register and schema slugs as props.',
	},

	// Pages' form-dialog slot (page.slots), not header-action modals: the
	// index or detail page mounts them for its Add and Edit.
	BlastWizardDialog: {
		kind: 'modal',
		component: BlastWizardDialog,
		propsSchema: null,
		_note: "New-blast wizard in the Blasts index page's form-dialog slot: basics, audience, content, delivery, A/B test and review, gated on template validation and a consent preflight before POST /api/blasts, then opens the new blast's monitor.",
	},
	TemplateFormDialog: {
		kind: 'modal',
		component: TemplateFormDialog,
		propsSchema: null,
		_note: "CampaignTemplate create/edit, mounted in the Templates index page's form-dialog slot. Custom rather than the built-in form: the fields depend on the channel, saving must go through POST/PATCH /api/templates, which runs the compliance check, and that check's error is placed on the field it is about.",
	},
	CampaignFormDialog: {
		kind: 'modal',
		component: CampaignFormDialog,
		propsSchema: null,
		_note: "Campaign create/edit, mounted in the form-dialog slot of both the Campaigns index page and CampaignDetail. Custom rather than the built-in form: saving must go through POST/PATCH /api/campaigns, because only CampaignService mints the campaign value, freezes it across a rename and refuses a source or medium outside the tenant's vocabulary, and the source and medium pickers read GET /api/campaigns/vocabulary, admin-maintained app config that is not a schema enum.",
	},
	LeadEditDialog: {
		kind: 'modal',
		component: LeadEditDialog,
		propsSchema: null,
		_note: "Lead edit, mounted in LeadDetail's form-dialog slot (forecast-slip-reason). The library's own schema form saved through the page's own confirm, with one step between: a save that moves a commit or best-case close date out of its forecast period first opens SlipReasonModal and goes through only with the reason.",
	},
	JourneyFormDialog: {
		kind: 'modal',
		component: JourneyFormDialog,
		propsSchema: null,
		_note: "Journey create/edit, mounted in the form-dialog slot of both the Journeys index page and JourneyDetail. Custom rather than the built-in form: every write compiles the journey into an OpenRegister flow through POST and PATCH /api/journeys, and a journey saved through the object API would be stored and never compiled, which looks exactly like a journey whose trigger has not fired. It also surfaces the flow engine's own refusal verbatim.",
	},

	// Contact-aware create for the generic Add button on the Clients index page.
	createClientContactAware: {
		kind: 'create-override',
		handler: (formData) => createWithContact('client', formData),
		_note: 'Routes a generic client create through POST /api/contacts-sync/create so the required contactsUid (FK to a NC addressbook contact) is provisioned + filled instead of 400ing on a straight OpenRegister save.',
	},

	// Contact-aware create for the generic Add button on the Contacts index page.
	createContactContactAware: {
		kind: 'create-override',
		handler: (formData) => createWithContact('contact', formData),
		_note: 'Same contact-FIRST path for the contact schema (also marks contactsUid REQUIRED).',
	},

	// The tickets board (ListBoard): a drop follows the ticket lifecycle.
	moveTicketStatus: {
		kind: 'handler',
		handler: moveTicketStatus,
		_note: "The Tickets board view's `board.moveHandler`: checks the move against requestStatus.js and writes the status, or refuses with a sentence.",
	},
	ticketStatusTargets: {
		kind: 'handler',
		handler: ticketStatusTargets,
		_note: "The Tickets board view's `board.moveTargetsHandler`: the statuses the lifecycle allows from the ticket's own.",
	},
	SegmentEstimate: {
		kind: 'section',
		component: SegmentEstimate,
		propsSchema: null,
		_note: "The segment form's estimate, the `hintWidget` under the rules field on the Segments page: a debounced POST /api/segments/preview validates and sizes the unsaved rules for the chosen audience.",
	},
	segmentConditionFields: {
		kind: 'handler',
		handler: segmentConditionFields,
		_note: "The fields a segment condition may name, for the form's audience (`conditionGroup.fields` of the Segments form).",
	},
	segmentConditionOperators: {
		kind: 'handler',
		handler: segmentConditionOperators,
		_note: "The operators a segment condition offers per field, SegmentService's own names (`conditionGroup.operators` of the Segments form).",
	},
	ticketPhoneSearch: {
		kind: 'handler',
		handler: ticketPhoneSearch,
		_note: "The Tickets list's `searchHandler`: a phone number is searched as a phoneE164 filter, normalised by GET /api/tickets/by-phone, with the line Searching by phone number.",
	},
}

export default registry
