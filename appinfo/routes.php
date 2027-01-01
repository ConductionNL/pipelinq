<?php

declare(strict_types=1);

// Every unversioned API route is also served under /api/v1/; see ApiPathAliases.
return \OCA\Pipelinq\Middleware\Support\ApiPathAliases::withVersionedAliases([
    'routes' => [
        // The OpenAPI document of pipelinq's own API, public, served under /api/v1/ too.
        ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
        ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
        ['name' => 'settings#create', 'url' => '/api/settings', 'verb' => 'POST'],
        // Canonical ADR-066 write verb (OpenRegister AppHost dialect). POST above
        // stays as the legacy alias for the existing frontend callers. Declared
        // here in the settings block, BEFORE the SPA/wildcard catch-alls (ADR-016).
        ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
        ['name' => 'settings#reimport', 'url' => '/api/settings/reimport', 'verb' => 'POST'],
        // First-time setup wizard (ADR-042)
        ['name' => 'setup#status',     'url' => '/api/setup/status',            'verb' => 'GET'],
        ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',            'verb' => 'POST'],
        ['name' => 'setup#runAction',  'url' => '/api/setup/action/{actionId}', 'verb' => 'POST'],

        // User settings
        ['name' => 'settings#getUserSettings', 'url' => '/api/settings/user', 'verb' => 'GET'],
        ['name' => 'settings#updateUserSettings', 'url' => '/api/settings/user', 'verb' => 'PUT'],

        // Admin — Shillinq WIP manual re-dispatch (pipelinq-time-to-shillinq-wip / REQ-WIP-003).
        ['name' => 'timeEntryWip#retry', 'url' => '/api/time-entries/{uuid}/wip-retry', 'verb' => 'POST'],

        // Admin — Shillinq AP voucher manual re-dispatch (pipelinq-expense-to-shillinq-ap / REQ-AP-003 Scenario 11).
        ['name' => 'shillinqAp#retry', 'url' => '/api/expenses/{id}/shillinq-ap/retry', 'verb' => 'POST'],

        // Generic per-user preferences (used by shared nextcloud-vue widgets, e.g. CnSupportDialog)
        ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
        ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],

        // Lead sources (camelCase slug matches LeadSourceController class name)
        // The note templates a notes card offers (note-templates-admin).
        ['name' => 'noteTemplate#index', 'url' => '/api/note-templates', 'verb' => 'GET'],
        // The Feestdagenkalender on the admin page (holiday-calendar-admin).
        ['name' => 'holidayCalendar#index', 'url' => '/api/settings/holidays', 'verb' => 'GET'],
        // The Scorecriteria on the admin page (score-criteria-admin).
        ['name' => 'leadScoreCriteria#index', 'url' => '/api/settings/lead-score', 'verb' => 'GET'],
        ['name' => 'leadScoreCriteria#update', 'url' => '/api/settings/lead-score', 'verb' => 'PUT'],
        // The Eigen klantvelden on the admin page (custom-client-fields-admin).
        ['name' => 'clientCustomField#index', 'url' => '/api/settings/client-fields', 'verb' => 'GET'],
        ['name' => 'clientCustomField#create', 'url' => '/api/settings/client-fields', 'verb' => 'POST'],
        ['name' => 'clientCustomField#usage', 'url' => '/api/settings/client-fields/{key}/usage', 'verb' => 'GET'],
        ['name' => 'clientCustomField#update', 'url' => '/api/settings/client-fields/{key}', 'verb' => 'PUT'],
        ['name' => 'clientCustomField#destroy', 'url' => '/api/settings/client-fields/{key}', 'verb' => 'DELETE'],
        // The Schattingsschalen on the admin page (estimation-scales-admin).
        ['name' => 'estimationScale#index', 'url' => '/api/settings/estimation-scales', 'verb' => 'GET'],
        ['name' => 'estimationScale#create', 'url' => '/api/settings/estimation-scales', 'verb' => 'POST'],
        ['name' => 'estimationScale#setActive', 'url' => '/api/settings/estimation-scales/{id}/active', 'verb' => 'PUT'],
        ['name' => 'leadSource#index', 'url' => '/api/settings/lead-sources', 'verb' => 'GET'],
        ['name' => 'leadSource#create', 'url' => '/api/settings/lead-sources', 'verb' => 'POST'],
        ['name' => 'leadSource#update', 'url' => '/api/settings/lead-sources/{id}', 'verb' => 'PUT'],
        ['name' => 'leadSource#destroy', 'url' => '/api/settings/lead-sources/{id}', 'verb' => 'DELETE'],

        // Contacts sync (camelCase slug matches ContactSyncController class name)
        ['name' => 'contactSync#search', 'url' => '/api/contacts-sync/search', 'verb' => 'GET'],
        ['name' => 'contactSync#status', 'url' => '/api/contacts-sync/status', 'verb' => 'GET'],
        ['name' => 'contactSync#import', 'url' => '/api/contacts-sync/import', 'verb' => 'POST'],
        ['name' => 'contactSync#writeBack', 'url' => '/api/contacts-sync/write-back', 'verb' => 'POST'],
        // The contacts section of the user settings (contacts-sync-settings).
        ['name' => 'contactSyncSettings#show', 'url' => '/api/contacts-sync/settings', 'verb' => 'GET'],
        ['name' => 'contactSyncSettings#update', 'url' => '/api/contacts-sync/settings', 'verb' => 'PUT'],
        ['name' => 'contactSyncSettings#run', 'url' => '/api/contacts-sync/run', 'verb' => 'POST'],
        // Organisation enrichment from the KvK (organisation-enrichment).
        ['name' => 'organisationEnrichment#propose', 'url' => '/api/organisations/enrich/proposals', 'verb' => 'POST'],
        ['name' => 'organisationEnrichment#apply', 'url' => '/api/organisations/enrich/apply', 'verb' => 'POST'],
        // KVK single search for the new request dialog's KVK pill (request-dialog-client-lookups).
        ['name' => 'kvkSearch#search', 'url' => '/api/kvk/search', 'verb' => 'GET'],
        // Contact-FIRST create — provisions the NC contact and saves the object
        // with the required contactsUid (client-contact unification).
        ['name' => 'contactSync#create', 'url' => '/api/contacts-sync/create', 'verb' => 'POST'],
        // Paste a signature or send a card photo, get proposed contact fields; reads and stores nothing
        // (clients-contact-capture REQ-CCC-001, REQ-CCC-002). Status says whether photos can be read here.
        ['name' => 'contactCapture#parse', 'url' => '/api/contact-capture/parse', 'verb' => 'POST'],
        ['name' => 'contactCapture#status', 'url' => '/api/contact-capture/status', 'verb' => 'GET'],
        // A mail client's side pane (contact-moments-mail-add-in): sender lookup,
        // add as contact, log this mail. Called with an app password.
        ['name' => 'mailAddIn#lookup', 'url' => '/api/mail-add-in/lookup', 'verb' => 'POST'],
        ['name' => 'mailAddIn#contact', 'url' => '/api/mail-add-in/contact', 'verb' => 'POST'],
        ['name' => 'mailAddIn#log', 'url' => '/api/mail-add-in/log', 'verb' => 'POST'],
        // The Outlook add-in itself: its manifest and the pane Outlook frames.
        ['name' => 'mailAddInPage#manifest', 'url' => '/mail-add-in/manifest.xml', 'verb' => 'GET'],
        ['name' => 'mailAddInPage#taskpane', 'url' => '/mail-add-in/taskpane', 'verb' => 'GET'],

        // Email matching (leaf-first email-calendar-sync) — per-user settings + trigger + status.
        // The matching job links Nextcloud Mail messages to CRM entities via the OR `email` leaf.
        ['name' => 'emailSync#getSettings', 'url' => '/api/sync/email/settings', 'verb' => 'GET'],
        ['name' => 'emailSync#saveSettings', 'url' => '/api/sync/email/settings', 'verb' => 'POST'],
        ['name' => 'emailSync#trigger', 'url' => '/api/sync/email/trigger', 'verb' => 'POST'],
        ['name' => 'emailSync#getStatus', 'url' => '/api/sync/email/status', 'verb' => 'GET'],
        ['name' => 'emailSync#getAccounts', 'url' => '/api/sync/email/accounts', 'verb' => 'GET'],

        // Entity notes
        // Before notes#deleteAll: /api/notes/{objectType}/{objectId} also matches
        // /api/notes/single/{noteId}, so declared after it this route was never reached.
        ['name' => 'notes#deleteSingle', 'url' => '/api/notes/single/{noteId}', 'verb' => 'DELETE'],
        ['name' => 'notes#list', 'url' => '/api/notes/{objectType}/{objectId}', 'verb' => 'GET'],
        ['name' => 'notes#create', 'url' => '/api/notes/{objectType}/{objectId}', 'verb' => 'POST'],
        ['name' => 'notes#deleteAll', 'url' => '/api/notes/{objectType}/{objectId}', 'verb' => 'DELETE'],

        // Entity activity feed — per-entity contactmoment + note REST aggregation
        // (entity-notes change). camelCase slug matches EntityActivityController
        // class name; placed BEFORE any wildcard {slug} routes (ADR-003-backend).
        ['name' => 'entityActivity#index', 'url' => '/api/activity/{entityType}/{entityId}', 'verb' => 'GET'],

        // Request channels (camelCase slug matches RequestChannelController class name)
        ['name' => 'requestChannel#index', 'url' => '/api/settings/request-channels', 'verb' => 'GET'],
        ['name' => 'requestChannel#create', 'url' => '/api/settings/request-channels', 'verb' => 'POST'],
        ['name' => 'requestChannel#update', 'url' => '/api/settings/request-channels/{id}', 'verb' => 'PUT'],
        ['name' => 'requestChannel#destroy', 'url' => '/api/settings/request-channels/{id}', 'verb' => 'DELETE'],

        // Bulk changes page: the caller's own bulk jobs on clients and contacts
        ['name' => 'bulkChanges#index', 'url' => '/api/bulk-changes', 'verb' => 'GET'],
        ['name' => 'bulkChanges#undoPreview', 'url' => '/api/bulk-changes/{id}/undo-preview', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkChanges#undo', 'url' => '/api/bulk-changes/{id}/undo', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],

        // Retention review page: destruction lists holding clients and contacts
        ['name' => 'retentionReview#index', 'url' => '/api/retention-review', 'verb' => 'GET'],

        // Prospect discovery
        ['name' => 'prospect#index', 'url' => '/api/prospects', 'verb' => 'GET'],
        ['name' => 'prospectClient#create', 'url' => '/api/prospects/{kvk}/client', 'verb' => 'POST'],
        // Look up a company abroad, board PqProspects (specify-capability-rows 7.1).
        ['name' => 'prospectAbroad#search', 'url' => '/api/prospects/abroad', 'verb' => 'GET'],

        // Prospect settings (admin only; camelCase slug matches ProspectSettingsController class name)
        ['name' => 'prospectSettings#index', 'url' => '/api/prospect-settings', 'verb' => 'GET'],
        ['name' => 'prospectSettings#update', 'url' => '/api/prospect-settings', 'verb' => 'PUT'],

        // Intake forms migrated to the OpenRegister forms leaf (NC Forms app).
        // See openspec/changes/migrate-forms-to-forms-leaf — public submission
        // uses the Forms app's own public links; in-app authoring/management
        // routes are retired.
        // Rapportage / reporting — specific routes before wildcard catch-all.
        // Dashboard analytics & Navi (openspec/changes/dashboard).
        ['name' => 'analytics#overview', 'url' => '/api/analytics/overview', 'verb' => 'GET'],
        ['name' => 'analytics#trends',   'url' => '/api/analytics/trends',   'verb' => 'GET'],
        ['name' => 'analytics#funnels',  'url' => '/api/analytics/funnels',  'verb' => 'GET'],
        ['name' => 'analytics#export',   'url' => '/api/analytics/export',   'verb' => 'GET'],
        // Commercial dashboard KPI overview (openspec/changes/commercial-dashboard).
        ['name' => 'analytics#commercial', 'url' => '/api/analytics/commercial', 'verb' => 'GET'],
        // Open deals of one contact or client, for its KPI (detail-pages-read-at-a-glance).
        ['name' => 'openDeals#index', 'url' => '/api/analytics/open-deals', 'verb' => 'GET'],
        // My-work worklist — canonical server-side union of the current user's
        // leads + requests (replaces the MyWorkWidget/MyWork client-side union).
        ['name' => 'worklist#mine', 'url' => '/api/worklist/mine', 'verb' => 'GET'],
        ['name' => 'worklist#items', 'url' => '/api/worklist/items', 'verb' => 'GET'],
        ['name' => 'leadRelatedSummary#show', 'url' => '/api/leads/{id}/related-summary', 'verb' => 'GET'],
        ['name' => 'worklist#summary', 'url' => '/api/worklist/summary', 'verb' => 'GET'],
        ['name' => 'myWork#weekStats', 'url' => '/api/my-work/week-stats', 'verb' => 'GET'],
        ['name' => 'myWorkTeam#show', 'url' => '/api/my-work/team', 'verb' => 'GET'],
        ['name' => 'myWorkMeetings#upcoming', 'url' => '/api/my-work/meetings', 'verb' => 'GET'],
        // Personal booking link (specify-capability-rows task 34.1): the signed-in user's own link, and its public side.
        ['name' => 'bookingLink#show', 'url' => '/api/booking-link', 'verb' => 'GET'],
        ['name' => 'bookingLink#revoke', 'url' => '/api/booking-link', 'verb' => 'DELETE'],
        ['name' => 'bookingLinkBooked#index', 'url' => '/api/booking-link/bookings', 'verb' => 'GET'],
        ['name' => 'bookingLinkChoices#show', 'url' => '/api/booking-link/choices', 'verb' => 'GET'],
        ['name' => 'bookingLinkChoices#update', 'url' => '/api/booking-link/choices', 'verb' => 'PUT'],
        ['name' => 'publicBookingLink#slots', 'url' => '/api/booking-links/{token}/slots', 'verb' => 'GET'],
        ['name' => 'publicBookingLink#book', 'url' => '/api/booking-links/{token}/bookings', 'verb' => 'POST'],
        // The page the recipient of a booking link opens (board PqBookingLink): the week of free slots, the form, the confirmation.
        ['name' => 'bookingLinkPage#show', 'url' => '/book/{token}', 'verb' => 'GET', 'requirements' => ['token' => '[A-Za-z0-9]{1,64}']],
        ['name' => 'bookingLinkPage#book', 'url' => '/book/{token}', 'verb' => 'POST', 'requirements' => ['token' => '[A-Za-z0-9]{1,64}']],
        // The booker's own appointment, from the address in the confirmation: cancel it, or cancel and pick a new moment.
        [
            'name' => 'bookingLinkAppointmentPage#show',
            'url' => '/book/{token}/appointment/{ref}',
            'verb' => 'GET',
            'requirements' => ['token' => '[A-Za-z0-9]{1,64}', 'ref' => '[a-f0-9]{32}'],
        ],
        [
            'name' => 'bookingLinkAppointmentPage#change',
            'url' => '/book/{token}/appointment/{ref}',
            'verb' => 'POST',
            'requirements' => ['token' => '[A-Za-z0-9]{1,64}', 'ref' => '[a-f0-9]{32}'],
        ],
        ['name' => 'myWorkActivity#index', 'url' => '/api/my-work/recent-activity', 'verb' => 'GET'],
        ['name' => 'myWorkOverview#show', 'url' => '/api/my-work/overview', 'verb' => 'GET'],
        ['name' => 'firstTicket#show', 'url' => '/api/worklist/first', 'verb' => 'GET'],
        ['name' => 'navi#query',         'url' => '/api/navi/query',         'verb' => 'POST'],
        // SLA engine — attainment dashboard endpoint (sla-engine-and-escalation / REQ-006).
        ['name' => 'slaAttainment#attainment', 'url' => '/api/sla/attainment', 'verb' => 'GET'],
        // New request names the term a new ticket of a kind gets (request-term-note).
        ['name' => 'slaTerm#term', 'url' => '/api/sla/term', 'verb' => 'GET'],
        // SLA engine — admin-gated policy CRUD with justification enforcement (REQ-009).
        ['name' => 'slaPolicy#create', 'url' => '/api/sla/policies',      'verb' => 'POST'],
        ['name' => 'slaPolicy#update', 'url' => '/api/sla/policies/{id}', 'verb' => 'PUT'],
        ['name' => 'reporting#getKpis',     'url' => '/api/rapportage/kpis',     'verb' => 'GET'],
        ['name' => 'reporting#getChannels', 'url' => '/api/rapportage/channels', 'verb' => 'GET'],
        ['name' => 'reporting#getAgents',   'url' => '/api/rapportage/agents',   'verb' => 'GET'],
        ['name' => 'reporting#getSla',      'url' => '/api/rapportage/sla',      'verb' => 'GET'],
        ['name' => 'reporting#updateSla',   'url' => '/api/rapportage/sla',      'verb' => 'PUT'],
        ['name' => 'reporting#exportCsv',   'url' => '/api/rapportage/export',   'verb' => 'GET'],
        ['name' => 'contactReport#topSubjects', 'url' => '/api/rapportage/top-subjects', 'verb' => 'GET'],
        ['name' => 'contactReport#occupancy',   'url' => '/api/rapportage/occupancy',    'verb' => 'GET'],
        ['name' => 'contactReport#forecast',    'url' => '/api/rapportage/forecast',     'verb' => 'GET'],
        // Lead-management analytics endpoint (REQ-LM-006). Non-admin accessible.
        ['name' => 'rapportage#getPipelineStats', 'url' => '/api/rapportage/pipeline-stats', 'verb' => 'GET'],
        // Customer 360 consolidated summary (klantbeeld-360-activation) — cross-ticketType/status
        // aggregation the declarative layer can't express; per-object read guard on the client in the body.
        ['name' => 'customer360#summary', 'url' => '/api/customer-360/summary', 'verb' => 'GET'],
        // The client's cases from dossiq's case leaf, by the client's master entity
        // (PqCustomer / PqOrganisation Zaken).
        ['name' => 'clientCase#index', 'url' => '/api/clients/{id}/cases', 'verb' => 'GET'],
        ['name' => 'clientBusiness#index', 'url' => '/api/clients/{id}/business', 'verb' => 'GET'],
        // One client as an RFC 6350 vCard download (client-management: Client Export).
        ['name' => 'clientVcard#export', 'url' => '/api/clients/{id}/vcard', 'verb' => 'GET'],
        // Check one of a client's official numbers against its register (clients-registry-numbers-and-enrichment REQ-CRN-002).
        ['name' => 'clientIdentifier#check', 'url' => '/api/clients/{id}/identifiers/check', 'verb' => 'POST'],
        ['name' => 'clientHistorySummary#show', 'url' => '/api/clients/{id}/history-summary', 'verb' => 'GET'],
        // Letters from a filinq template (work-letter-from-filinq-template).
        // An event's reminder to everyone with a confirmed place (event-reminder-and-check-in).
        ['name' => 'eventReminder#send', 'url' => '/api/campaign-events/{id}/reminder', 'verb' => 'POST'],
        // Registrations for a campaign event: add by hand, record who came, and the public cancel page (marketing-events).
        ['name' => 'eventAttendance#add', 'url' => '/api/campaign-events/{id}/registrations', 'verb' => 'POST'],
        ['name' => 'eventAttendance#attendance', 'url' => '/api/event-registrations/{id}/attendance', 'verb' => 'POST'],
        ['name' => 'eventCancel#show', 'url' => '/events/cancel', 'verb' => 'GET'],
        ['name' => 'eventCancel#cancel', 'url' => '/events/cancel', 'verb' => 'POST'],
        ['name' => 'letter#templates', 'url' => '/api/letters/templates', 'verb' => 'GET'],
        ['name' => 'recordDocument#template', 'url' => '/api/records/{schema}/document-template', 'verb' => 'GET'],
        ['name' => 'recordDocument#document', 'url' => '/api/records/{schema}/{id}/document', 'verb' => 'GET'],
        ['name' => 'letter#create', 'url' => '/api/clients/{id}/letters', 'verb' => 'POST'],
        ['name' => 'letter#preview', 'url' => '/api/clients/{id}/letters/preview', 'verb' => 'POST'],
        // Send a quote from a lead's lines (filinq renders, pipelinq mails and logs).
        ['name' => 'quote#send', 'url' => '/api/leads/{id}/quotes', 'verb' => 'POST'],
        ['name' => 'quote#recipient', 'url' => '/api/leads/{id}/quotes/recipient', 'verb' => 'GET'],
        ['name' => 'quote#remind', 'url' => '/api/leads/{id}/quotes/reminder', 'verb' => 'POST'],
        ['name' => 'quote#requestSignature', 'url' => '/api/leads/{id}/quotes/signing', 'verb' => 'POST'],
        // The next version of a sent, accepted, rejected or expired quote (product-catalog-quoting, Duplicate quote as new version).
        ['name' => 'quoteVersion#create', 'url' => '/api/quotes/{id}/versions', 'verb' => 'POST'],
        // An accepted quote becomes a request; a second conversion asks first (product-catalog-quoting, Quote-to-order conversion).
        ['name' => 'quoteRequest#create', 'url' => '/api/quotes/{id}/request', 'verb' => 'POST'],
        // A quote made from a lead offers to take over the lead's product lines (product-catalog-quoting, Quote inherits lead products).
        ['name' => 'quoteLeadLines#offer', 'url' => '/api/quotes/{id}/lead-lines', 'verb' => 'GET'],
        ['name' => 'quoteLeadLines#copy', 'url' => '/api/quotes/{id}/lead-lines', 'verb' => 'POST'],
        // Surveys migrated to the OpenRegister forms leaf (NC Forms app) —
        // see openspec/changes/migrate-forms-to-forms-leaf.

        // Contactmomenten (permission-checked delete)
        ['name' => 'contactmoment#destroy', 'url' => '/api/contactmomenten/{id}', 'verb' => 'DELETE'],

        // The contact moments leaf a host app renders on its own object
        // (contact-moments-on-pipelinq-schema, REQ-CMD-003). `hostId` is the
        // host's uuid and stays opaque to pipelinq.
        // A host app's link to one party's tickets, by master entity (tickets-list-by-party).
        ['name' => 'ticketParty#tickets', 'url' => '/tickets/party/{ref}', 'verb' => 'GET'],
        ['name' => 'staffProfile#show', 'url' => '/api/staff/{userId}/profile', 'verb' => 'GET'],
        ['name' => 'contactMomentLeaf#index',  'url' => '/api/leaves/contact-moments/{hostId}', 'verb' => 'GET'],
        ['name' => 'contactMomentLeaf#create', 'url' => '/api/leaves/contact-moments/{hostId}', 'verb' => 'POST'],
        // Filing an EXISTING contact moment onto a further case, and taking it
        // off one. Both are acts on the contact moment, so they are keyed by
        // its id and not by a host.
        ['name' => 'contactMomentLeaf#fileOnAlsoCase', 'url' => '/api/contact-moments/{momentId}/cases', 'verb' => 'POST'],
        ['name' => 'contactMomentLeaf#unfileFromCase', 'url' => '/api/contact-moments/{momentId}/cases/{caseId}', 'verb' => 'DELETE'],

        // The party panel a host app renders on its own object, the blocking
        // question it asks before it acts, the acknowledgement a handler
        // records, and the guarded organisation tree
        // (typed-fields-and-indicators-on-a-party).
        ['name' => 'partyLeaf#panel',       'url' => '/api/leaves/party/{partyId}',                   'verb' => 'GET'],
        ['name' => 'partyLeaf#blocked',     'url' => '/api/parties/{partyId}/blocked/{act}',          'verb' => 'GET'],
        ['name' => 'partyLeaf#acknowledge', 'url' => '/api/party-indicator-values/{valueId}/acknowledge', 'verb' => 'POST'],
        ['name' => 'partyLeaf#setParent',   'url' => '/api/parties/{partyId}/parent',                 'verb' => 'PUT'],

        // The party kind registry and the one write path for a party link
        // (party-kinds-accepted-per-case-type). `recordType` is an opaque
        // `<app>:<schema>:<type>` literal and is passed as a query or body
        // parameter rather than in the path, because it holds colons.
        ['name' => 'partyKind#index',   'url' => '/api/party-kinds',                  'verb' => 'GET'],
        ['name' => 'partyKind#link',    'url' => '/api/party-links',                  'verb' => 'POST'],
        ['name' => 'partyKind#import',  'url' => '/api/party-links/import',           'verb' => 'POST'],
        ['name' => 'partyKind#endLink', 'url' => '/api/party-links/{linkId}',         'verb' => 'DELETE'],
        ['name' => 'partyRelationship#index', 'url' => '/api/parties/{partyId}/relationships', 'verb' => 'GET'],

        // The language a party asked to be written in, and the published
        // resolver a consuming app calls instead of reading the property
        // (correspondence-language-per-party).
        ['name' => 'correspondenceLanguage#available',     'url' => '/api/correspondence-languages',                  'verb' => 'GET'],
        ['name' => 'correspondenceLanguage#resolve',       'url' => '/api/parties/{partyId}/correspondence-language', 'verb' => 'GET'],
        ['name' => 'correspondenceLanguage#setPreference', 'url' => '/api/parties/{partyId}/correspondence-language', 'verb' => 'PUT'],

        // Customer satisfaction, closed loop (customer-satisfaction-closed-loop).
        // The two public token routes carry no session: the token IS the
        // authorisation, so both are rate limited per anonymous caller.
        ['name' => 'publicSurvey#showInvitation',   'url' => '/survey/i/{token}',            'verb' => 'GET'],
        ['name' => 'publicSurvey#submitInvitation', 'url' => '/survey/i/{token}',            'verb' => 'POST'],
        ['name' => 'satisfaction#clientPanel',      'url' => '/api/satisfaction/client/{clientId}', 'verb' => 'GET'],
        ['name' => 'satisfaction#responseRate',     'url' => '/api/satisfaction/response-rate',     'verb' => 'GET'],

        // The programme above the cases (the-project-above-the-cases). The
        // slug is `programme` rather than `project`, because `project` is
        // planninq's and a schema slug is global per organisation.
        ['name' => 'programme#workItems',  'url' => '/api/programmes/{programmeId}/work-items', 'verb' => 'GET'],
        ['name' => 'programme#linkWork',   'url' => '/api/programmes/{programmeId}/work-items', 'verb' => 'POST'],
        ['name' => 'programme#progress',   'url' => '/api/programmes/{programmeId}/progress',   'verb' => 'GET'],
        ['name' => 'programme#cycleChart', 'url' => '/api/programme-cycles/{cycleId}/chart',    'verb' => 'GET'],

        // CTI screen-pop / click-to-dial adapter endpoints (cti-screenpop-adapter).
        // Routes are listed BEFORE the SPA / wildcard catch-alls (ADR-016).
        ['name' => 'cti#webhook',          'url' => '/api/cti/webhook/{platform}',         'verb' => 'POST'],
        ['name' => 'cti#screenPop',        'url' => '/api/cti/screen-pop',                 'verb' => 'POST'],
        ['name' => 'incomingCall#show',    'url' => '/api/cti/incoming-call',              'verb' => 'GET'],
        // The contact-centre agent panel's data (kcc-agent-panel task 2).
        ['name' => 'kccAgentPanel#show',   'url' => '/api/kcc/agent-panel',                'verb' => 'GET'],
        ['name' => 'cti#clickToDial',      'url' => '/api/cti/click-to-dial',              'verb' => 'POST'],
        ['name' => 'incomingCall#dialLine', 'url' => '/api/cti/dial-line',                  'verb' => 'GET'],
        ['name' => 'ownLineDial#call',      'url' => '/api/cti/dial-line/calls',            'verb' => 'POST'],
        ['name' => 'cti#disposition',      'url' => '/api/cti/contactmoment/{id}/disposition', 'verb' => 'POST'],
        ['name' => 'ctiEscalationQueue#index', 'url' => '/api/cti/escalation-queues',      'verb' => 'GET'],
        ['name' => 'cti#attachRecording',  'url' => '/api/cti/contactmoment/{id}/recording',   'verb' => 'POST'],
        ['name' => 'cti#getConfig',        'url' => '/api/cti/config',                     'verb' => 'GET'],
        ['name' => 'cti#updateConfig',     'url' => '/api/cti/config',                     'verb' => 'PUT'],
        ['name' => 'cti#testConnection',   'url' => '/api/cti/test-connection',            'verb' => 'GET'],
        ['name' => 'cti#eventLog',         'url' => '/api/cti/event-log',                  'verb' => 'GET'],

        // Callback management endpoints
        ['name' => 'callback#attempt', 'url' => '/api/callbacks/{id}/attempts', 'verb' => 'POST'],
        ['name' => 'callback#claim', 'url' => '/api/callbacks/{id}/claim', 'verb' => 'POST'],
        ['name' => 'callback#complete', 'url' => '/api/callbacks/{id}/complete', 'verb' => 'POST'],
        ['name' => 'callback#reassign', 'url' => '/api/callbacks/{id}/reassign', 'verb' => 'POST'],
        ['name' => 'callReview#agree', 'url' => '/api/call-reviews/{id}/coaching-points/{index}/agree', 'verb' => 'POST'],

        // Prometheus metrics endpoint.
        ['name' => 'metrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
        // Health check endpoint.
        ['name' => 'health#index', 'url' => '/api/health', 'verb' => 'GET'],

        // Public website forms (website-forms-submit-into-tickets, decision 179).
        // Anonymous and cross-origin: a submit creates the object its published
        // webForm names (a ticket, a lead, ...), in the request. /api/enquiry is
        // the address conduction-website already posts to, its `source` being the
        // form's key; the submit no longer becomes an enquiry. Only the fields the
        // form maps reach the object. See WebFormIntakeService's class docblock.
        ['name' => 'webForm#submitBySource', 'url' => '/api/enquiry', 'verb' => 'POST'],
        ['name' => 'webForm#submit', 'url' => '/api/web-forms/{key}/submit', 'verb' => 'POST', 'requirements' => ['key' => '[a-z0-9][a-z0-9-]{0,99}']],
        // The admin screen checks a form as publishing would, without saving it (board PqIntakeForm, task 3.5).
        ['name' => 'webFormCheck#check', 'url' => '/api/web-forms/check', 'verb' => 'POST'],
        // The Intake forms list: per published form, its submits this month and whether it needs a check.
        ['name' => 'webFormCheck#overview', 'url' => '/api/web-forms/overview', 'verb' => 'GET'],
        // The binding screen: a Forms form's questions and the destination's properties.
        ['name' => 'webFormCheck#bindingOptions', 'url' => '/api/web-forms/binding-options', 'verb' => 'GET'],

        // Website chat (requests-web-chat-and-bot). The window and its three routes
        // are public: a visitor has no account and no cookie, and proves a chat by
        // the secret in the body. The window may only be framed by the channel's
        // own websites. The colleague's routes check per chat that they may read it.
        [
            'name' => 'webChatWindow#show',
            'url' => '/chat/{channelToken}',
            'verb' => 'GET',
            'requirements' => ['channelToken' => '[A-Za-z0-9]{16,64}'],
        ],
        [
            'name' => 'webChat#start',
            'url' => '/api/web-chat/{channelToken}/start',
            'verb' => 'POST',
            'requirements' => ['channelToken' => '[A-Za-z0-9]{16,64}'],
        ],
        [
            'name' => 'webChat#send',
            'url' => '/api/web-chat/{channelToken}/send',
            'verb' => 'POST',
            'requirements' => ['channelToken' => '[A-Za-z0-9]{16,64}'],
        ],
        [
            'name' => 'webChat#poll',
            'url' => '/api/web-chat/{channelToken}/poll',
            'verb' => 'POST',
            'requirements' => ['channelToken' => '[A-Za-z0-9]{16,64}'],
        ],
        ['name' => 'webChatAgent#show', 'url' => '/api/web-chat/conversations/{id}', 'verb' => 'GET'],
        ['name' => 'webChatAgent#take', 'url' => '/api/web-chat/conversations/{id}/take', 'verb' => 'POST'],
        ['name' => 'webChatAgent#reply', 'url' => '/api/web-chat/conversations/{id}/reply', 'verb' => 'POST'],
        ['name' => 'webChatAgent#end', 'url' => '/api/web-chat/conversations/{id}/end', 'verb' => 'POST'],

        // Schedules API — pending MUST appear before {id} so the slug does not catch "pending".
        ['name' => 'schedules#index',   'url' => '/api/schedules',         'verb' => 'GET'],
        ['name' => 'schedules#create',  'url' => '/api/schedules',         'verb' => 'POST'],
        ['name' => 'schedules#pending', 'url' => '/api/schedules/pending', 'verb' => 'GET'],
        ['name' => 'schedules#show',    'url' => '/api/schedules/{id}',    'verb' => 'GET'],
        ['name' => 'schedules#update',  'url' => '/api/schedules/{id}',    'verb' => 'PUT'],
        ['name' => 'schedules#destroy', 'url' => '/api/schedules/{id}',    'verb' => 'DELETE'],

        // Activity timeline and worklog endpoints (camelCase slug matches ActivityTimelineController class name)
        ['name' => 'activityTimeline#getTimeline',  'url' => '/api/timeline', 'verb' => 'GET'],
        ['name' => 'activityTimeline#getWorklog',   'url' => '/api/worklog',  'verb' => 'GET'],
        ['name' => 'activityTimeline#createWorklog','url' => '/api/worklog',  'verb' => 'POST'],

        // Skill-based routing suggestions — must precede SPA catch-all.
        ['name' => 'routing#getSuggestions', 'url' => '/api/routing/suggestions', 'verb' => 'GET'],
        ['name' => 'teamLoad#index',         'url' => '/api/routing/team-load',   'verb' => 'GET'],

        // POS transaction lifecycle (camelCase slug matches PosTransactionController class name).
        // CRUD is handled by OpenRegister's generic object API; these are the lifecycle actions.
        // The per-rate BTW compliance report must precede the {id} wildcard routes.
        ['name' => 'posTransaction#taxReport', 'url' => '/api/pos-transactions/tax-report', 'verb' => 'GET'],
        ['name' => 'posTransaction#confirm', 'url' => '/api/pos-transactions/{id}/confirm', 'verb' => 'POST'],
        ['name' => 'posTransaction#settle',  'url' => '/api/pos-transactions/{id}/settle',  'verb' => 'POST'],
        ['name' => 'posTransaction#refund',  'url' => '/api/pos-transactions/{id}/refund',  'verb' => 'POST'],
        ['name' => 'posTransaction#park',    'url' => '/api/pos-transactions/{id}/park',    'verb' => 'POST'],
        ['name' => 'posTransaction#resume',  'url' => '/api/pos-transactions/{id}/resume',  'verb' => 'POST'],
        // The till asks the server to price the open sale it shows (till-server-priced-lines).
        ['name' => 'posCart#recalculate', 'url' => '/api/pos-transactions/{id}/recalculate', 'verb' => 'POST'],

        // POS customer-link surface (search, attach, detach, history) — pos-customer-link.
        // Static /search route precedes the wildcard /{id} routes per Symfony ordering.
        ['name' => 'posCustomer#search',  'url' => '/api/pos-customers/search',          'verb' => 'GET'],
        ['name' => 'posCustomer#history', 'url' => '/api/pos-customers/{id}/history',    'verb' => 'GET'],
        ['name' => 'posCustomer#attach',  'url' => '/api/pos-transactions/{id}/customer', 'verb' => 'POST'],
        ['name' => 'posCustomer#detach',  'url' => '/api/pos-transactions/{id}/customer', 'verb' => 'DELETE'],

        // POS customer-link admin settings (admin-only via #[AuthorizedAdminSetting]).
        ['name' => 'posCustomerSettings#index',  'url' => '/api/admin/pos-customer-settings', 'verb' => 'GET'],
        ['name' => 'posCustomerSettings#update', 'url' => '/api/admin/pos-customer-settings', 'verb' => 'POST'],

        // POS product catalogue resolution (barcode lookup + server-authoritative price).
        ['name' => 'productCatalog#lookupBarcode', 'url' => '/api/products/barcode-lookup', 'verb' => 'POST'],
        ['name' => 'productCatalog#resolvePrice',  'url' => '/api/products/resolve-price',  'verb' => 'POST'],
        ['name' => 'productStock#show',            'url' => '/api/products/{id}/stock',      'verb' => 'GET'],

        // POS receipt operations (camelCase slug matches PosReceiptController class name).
        // receiptTemplate / receiptPrintLog CRUD is handled by OpenRegister's generic
        // object API; these are the render/email/thermal-print actions on a transaction.
        ['name' => 'posReceipt#preview', 'url' => '/api/pos-transactions/{id}/receipt/preview', 'verb' => 'GET'],
        ['name' => 'posReceipt#log',     'url' => '/api/pos-transactions/{id}/receipt/log',     'verb' => 'GET'],
        ['name' => 'posReceipt#email',   'url' => '/api/pos-transactions/{id}/receipt/email',   'verb' => 'POST'],
        ['name' => 'posReceipt#print',   'url' => '/api/pos-transactions/{id}/receipt/print',   'verb' => 'POST'],

        // POS refund lifecycle (camelCase slug matches PosRefundController class name).
        // posRefund / posRefundLine / refundReason CRUD is handled by OpenRegister's generic
        // object API; these are the manager-gated confirm/reject lifecycle actions.
        ['name' => 'posRefund#confirm', 'url' => '/api/pos-refunds/{id}/confirm', 'verb' => 'POST'],
        ['name' => 'posRefund#reject',  'url' => '/api/pos-refunds/{id}/reject',  'verb' => 'POST'],

        // POS cash-drawer lifecycle (camelCase slug matches CashShiftController class name).
        // cashShift / cashDrop / cashCount / cashDiff CRUD reads are handled by OpenRegister's
        // generic object API; these are the server-authoritative lifecycle actions. The static
        // open route precedes every {id} wildcard route below it (ADR-016).
        ['name' => 'cashShift#open',    'url' => '/api/pos-shifts',                   'verb' => 'POST'],
        ['name' => 'cashShift#drop',    'url' => '/api/pos-shifts/{id}/drop',         'verb' => 'POST'],
        ['name' => 'cashShift#count',   'url' => '/api/pos-shifts/{id}/count',        'verb' => 'POST'],
        ['name' => 'cashShift#approve', 'url' => '/api/pos-shifts/{id}/diff/approve', 'verb' => 'POST'],
        ['name' => 'cashShift#reject',  'url' => '/api/pos-shifts/{id}/diff/reject',  'verb' => 'POST'],
        ['name' => 'cashShift#summary', 'url' => '/api/pos-shifts/summary/{measure}', 'verb' => 'GET'],
        ['name' => 'cashShift#shiftSummary', 'url' => '/api/pos-shifts/{id}/summary', 'verb' => 'GET'],

        // POS staff + role permissions (pos-staff-pin-permissions). Static auth
        // route precedes the {id} wildcard routes for the same resource.
        ['name' => 'posStaff#authenticate', 'url' => '/api/pos/staff/auth', 'verb' => 'POST'],

        ['name' => 'posRole#index',   'url' => '/api/pos/roles',         'verb' => 'GET'],
        ['name' => 'posRole#create',  'url' => '/api/pos/roles',         'verb' => 'POST'],
        ['name' => 'posRole#show',    'url' => '/api/pos/roles/{id}',    'verb' => 'GET'],
        ['name' => 'posRole#update',  'url' => '/api/pos/roles/{id}',    'verb' => 'PUT'],
        ['name' => 'posRole#destroy', 'url' => '/api/pos/roles/{id}',    'verb' => 'DELETE'],

        ['name' => 'posStaff#index',   'url' => '/api/pos/staff',        'verb' => 'GET'],
        ['name' => 'posStaff#create',  'url' => '/api/pos/staff',        'verb' => 'POST'],
        ['name' => 'posStaff#show',    'url' => '/api/pos/staff/{id}',   'verb' => 'GET'],
        ['name' => 'posStaff#update',  'url' => '/api/pos/staff/{id}',   'verb' => 'PUT'],
        ['name' => 'posStaff#destroy', 'url' => '/api/pos/staff/{id}',   'verb' => 'DELETE'],

        // Per-staff sales report (pos-staff-pin-permissions REQ-PSP-008).
        ['name' => 'posStaffReport#staffSales', 'url' => '/api/pos/reports/staff-sales', 'verb' => 'GET'],

        // POS payment provider adapter (pos-payment-provider-adapter).
        // - /api/pos-payments/{id}/* are the per-transaction payment actions (cashier-facing).
        // - /api/payment-providers* are the admin-only credential + connection management endpoints.
        // - /api/pos-payment-webhook/{provider} is the public, signature-validated webhook
        //   inbound from Mollie / CCV / Adyen / Stripe (REQ-PAY-006).
        // Specific routes precede any wildcard {path} catch-all (ADR-016).
        ['name' => 'posPayment#methods',  'url' => '/api/pos-payments/methods',       'verb' => 'GET'],
        ['name' => 'posPayment#initiate', 'url' => '/api/pos-payments/{id}/initiate', 'verb' => 'POST'],
        ['name' => 'posPayment#capture',  'url' => '/api/pos-payments/{id}/capture',  'verb' => 'POST'],
        ['name' => 'posPayment#refund',   'url' => '/api/pos-payments/{id}/refund',   'verb' => 'POST'],
        ['name' => 'posPayment#index',    'url' => '/api/payment-providers',          'verb' => 'GET'],
        ['name' => 'posPayment#show',     'url' => '/api/payment-providers/{name}',   'verb' => 'GET'],
        ['name' => 'posPayment#update',   'url' => '/api/payment-providers/{name}',   'verb' => 'PUT'],
        ['name' => 'posPayment#test',     'url' => '/api/payment-providers/{name}/test', 'verb' => 'POST'],
        ['name' => 'posPayment#webhook',  'url' => '/api/pos-payment-webhook/{provider}', 'verb' => 'POST'],

        // POS end-of-day journal raise (pipelinq-bookkeeping-to-shillinq / REQ-PBTS-001).
        // Manager-gated raise / re-raise of a posZReport's journal entry in shillinq
        // through the ADR-019 integration registry. The GL chart + journal are owned
        // by shillinq; pipelinq only sends the Z-report business facts. The retired
        // /api/admin/pos-bookkeeping/config GL-mapping admin endpoint is removed.
        ['name' => 'posBookkeeping#post',         'url' => '/api/pos-bookkeeping/post',         'verb' => 'POST'],

        // POS split-tender (pos-split-tender). Admin tender-type CRUD +
        // cashier-facing per-transaction tender CRUD + validate-only helper
        // for the settle preflight. Specific routes precede the {id}/{tenderId}
        // wildcards (ADR-016). Tender-type CRUD is admin-only via
        // #[AuthorizedAdminSetting]; transaction-scoped routes are #[NoAdminRequired].
        ['name' => 'posTender#indexTypes',  'url' => '/api/pos/tender-types',        'verb' => 'GET'],
        ['name' => 'posTender#createType',  'url' => '/api/pos/tender-types',        'verb' => 'POST'],
        ['name' => 'posTender#showType',    'url' => '/api/pos/tender-types/{id}',   'verb' => 'GET'],
        ['name' => 'posTender#updateType',  'url' => '/api/pos/tender-types/{id}',   'verb' => 'PUT'],
        ['name' => 'posTender#destroyType', 'url' => '/api/pos/tender-types/{id}',   'verb' => 'DELETE'],
        ['name' => 'posTender#summary',     'url' => '/api/pos-transactions/{transactionId}/tenders/summary', 'verb' => 'GET'],
        ['name' => 'posTender#indexTenders','url' => '/api/pos-transactions/{transactionId}/tenders',         'verb' => 'GET'],
        ['name' => 'posTender#addTender',   'url' => '/api/pos-transactions/{transactionId}/tenders',         'verb' => 'POST'],
        ['name' => 'posTender#removeTender','url' => '/api/pos-transactions/{transactionId}/tenders/{tenderId}', 'verb' => 'DELETE'],

        // POS Kassakoppeling-compliant Audit Log (pos-kassakoppeling-audit).
        // Append-only signed audit entries with per-register hash chain + admin-gated
        // Belastingdienst export. The static `/export` route precedes the `{id}`
        // wildcard so the Symfony router never mistakes "export" for an id (ADR-016).
        // camelCase slug matches KassakoppelingAuditController class name.
        ['name' => 'kassakoppelingAudit#index',  'url' => '/api/kassakoppeling/audit',           'verb' => 'GET'],
        ['name' => 'kassakoppelingAudit#create', 'url' => '/api/kassakoppeling/audit',           'verb' => 'POST'],
        ['name' => 'kassakoppelingAudit#export', 'url' => '/api/kassakoppeling/audit/export',    'verb' => 'GET'],
        ['name' => 'kassakoppelingAudit#verify', 'url' => '/api/kassakoppeling/audit/{id}/verify', 'verb' => 'POST'],
        ['name' => 'kassakoppelingAudit#show',   'url' => '/api/kassakoppeling/audit/{id}',      'verb' => 'GET'],

        // ---------------------------------------------------------------------
        // Customer portal (separate auth domain — ADR-005). All /portal/api/*
        // endpoints are #[PublicPage]; the portal session bearer token (not a
        // Nextcloud user) authenticates each request inside the controller via
        // PortalRequestGuard. Static routes precede {id} wildcards (ADR-016).
        // ---------------------------------------------------------------------

        // Public (pre-login) tenant branding.
        ['name' => 'portalTenant#config', 'url' => '/portal/api/tenant-config', 'verb' => 'GET'],

        // Auth (unauthenticated entry / token-authenticated session actions).
        ['name' => 'portalAuth#login',                'url' => '/portal/api/auth/login',                  'verb' => 'POST'],
        ['name' => 'portalAuth#logout',               'url' => '/portal/api/auth/logout',                 'verb' => 'POST'],
        ['name' => 'portalAuth#extendSession',         'url' => '/portal/api/auth/extend-session',         'verb' => 'POST'],
        ['name' => 'portalAuth#passwordResetRequest',  'url' => '/portal/api/auth/password-reset-request', 'verb' => 'POST'],
        ['name' => 'portalAuth#passwordReset',         'url' => '/portal/api/auth/password-reset',         'verb' => 'POST'],
        ['name' => 'portalAuth#mfaEnroll',             'url' => '/portal/api/auth/mfa-enroll',             'verb' => 'POST'],
        ['name' => 'portalAuth#mfaVerify',             'url' => '/portal/api/auth/mfa-verify',             'verb' => 'POST'],

        // Profile + account lifecycle.
        ['name' => 'portalAccount#profile',        'url' => '/portal/api/accounts/profile',       'verb' => 'GET'],
        ['name' => 'portalAccount#updateProfile',  'url' => '/portal/api/accounts/profile',       'verb' => 'PUT'],
        ['name' => 'portalAccount#verifyEmail',    'url' => '/portal/api/accounts/verify-email',  'verb' => 'POST'],
        ['name' => 'portalAccount#requestExport',  'url' => '/portal/api/exports',                'verb' => 'POST'],
        ['name' => 'portalAccount#requestClose',   'url' => '/portal/api/accounts/close',         'verb' => 'POST'],
        ['name' => 'portalAccount#confirmClose',   'url' => '/portal/api/accounts/close/confirm', 'verb' => 'POST'],

        // Own audit trail.
        ['name' => 'portalAudit#index', 'url' => '/portal/api/audit-events', 'verb' => 'GET'],

        // Delegations (B2B). Static before {id}.
        ['name' => 'portalDelegation#index',   'url' => '/portal/api/delegations',      'verb' => 'GET'],
        ['name' => 'portalDelegation#create',  'url' => '/portal/api/delegations',      'verb' => 'POST'],
        ['name' => 'portalDelegation#destroy', 'url' => '/portal/api/delegations/{id}', 'verb' => 'DELETE'],

        // Documents (signed-URL proxy). Static sign route before the token route.
        ['name' => 'portalDocument#sign',     'url' => '/portal/api/documents/sign',              'verb' => 'POST'],
        ['name' => 'portalDocument#download', 'url' => '/portal/api/documents/{token}/download',  'verb' => 'GET'],

        // Requests. Static create/list before {id} detail/reply.
        ['name' => 'portalRequest#categories', 'url' => '/portal/api/request-categories', 'verb' => 'GET'],
        ['name' => 'portalRequest#index',  'url' => '/portal/api/requests',           'verb' => 'GET'],
        ['name' => 'portalRequest#create', 'url' => '/portal/api/requests',           'verb' => 'POST'],
        ['name' => 'portalRequest#show',   'url' => '/portal/api/requests/{id}',       'verb' => 'GET'],
        ['name' => 'portalRequest#reply',  'url' => '/portal/api/requests/{id}/reply', 'verb' => 'POST'],
        ['name' => 'portalRequestAttachment#attach', 'url' => '/portal/api/requests/{id}/attachments', 'verb' => 'POST'],

        // Invoices / contracts / orders. Static list before {id} detail.
        ['name' => 'portalData#invoices',  'url' => '/portal/api/invoices',       'verb' => 'GET'],
        ['name' => 'portalData#invoice',   'url' => '/portal/api/invoices/{id}',  'verb' => 'GET'],
        ['name' => 'portalData#contracts', 'url' => '/portal/api/contracts',      'verb' => 'GET'],
        ['name' => 'portalData#contract',  'url' => '/portal/api/contracts/{id}', 'verb' => 'GET'],
        ['name' => 'portalData#orders',    'url' => '/portal/api/orders',         'verb' => 'GET'],
        ['name' => 'portalData#order',     'url' => '/portal/api/orders/{id}',    'verb' => 'GET'],

        // Forecast roll-up API (snapshot export + manager overrides). Static
        // paths precede the {id} wildcard (ADR-016); all are #[NoAdminRequired]
        // with per-action scope enforced in ForecastAccessPolicy (ADR-005).
        ['name' => 'forecast#snapshots',      'url' => '/api/forecast/snapshots',     'verb' => 'GET'],
        ['name' => 'forecast#createOverride', 'url' => '/api/forecast/overrides',     'verb' => 'POST'],
        ['name' => 'forecast#deleteOverride', 'url' => '/api/forecast/overrides/{id}', 'verb' => 'DELETE'],

        // Forecast admin configuration (Nextcloud admin only; #[AuthorizedAdminSetting]).
        ['name' => 'forecastSettings#index',  'url' => '/api/settings/forecast', 'verb' => 'GET'],
        ['name' => 'forecastSettings#update', 'url' => '/api/settings/forecast', 'verb' => 'PUT'],

        // Deal value conversion for LeadDetail: rate, source and date (pipeline-live-exchange-rates).
        ['name' => 'exchangeRate#convert', 'url' => '/api/exchange-rates/convert', 'verb' => 'GET'],

        // Admin / DPO (Nextcloud admin only; no #[PublicPage] — admin-default).
        ['name' => 'portalAdmin#getConfig',    'url' => '/portal/api/admin/tenant-config', 'verb' => 'GET'],
        ['name' => 'portalAdmin#saveConfig',   'url' => '/portal/api/admin/tenant-config', 'verb' => 'POST'],
        ['name' => 'portalAdmin#accounts',     'url' => '/portal/api/admin/accounts',      'verb' => 'GET'],
        ['name' => 'portalAdmin#tenants',      'url' => '/portal/api/admin/tenants',       'verb' => 'GET'],
        ['name' => 'portalAdmin#auditEvents',  'url' => '/portal/api/admin/audit-events',  'verb' => 'GET'],
        ['name' => 'portalAdmin#getServiceAccount',  'url' => '/portal/api/admin/service-account', 'verb' => 'GET'],
        ['name' => 'portalAdmin#saveServiceAccount', 'url' => '/portal/api/admin/service-account', 'verb' => 'PUT'],

        // Appointment booking portal (anonymous customer self-booking; ADR-005 /
        // ADR-016). Lives under /portal/api/booking/* so the portalPage SPA
        // catch-all (excludes /portal/api/*) does not eat the GETs. All endpoints
        // carry @PublicPage in PortalController.php — reschedule/cancel require
        // an HMAC-SHA256 signed token (member 05 of the appointment-booking chain).
        ['name' => 'portal#services',     'url' => '/portal/api/booking/services',            'verb' => 'GET'],
        ['name' => 'portal#availability', 'url' => '/portal/api/booking/availability',        'verb' => 'GET'],
        ['name' => 'portal#book',         'url' => '/portal/api/booking/book',                'verb' => 'POST'],
        ['name' => 'portal#reschedule',   'url' => '/portal/api/booking/reschedule',          'verb' => 'POST'],
        ['name' => 'portal#cancel',       'url' => '/portal/api/booking/cancel',              'verb' => 'POST'],
        ['name' => 'portal#getBooking',   'url' => '/portal/api/booking/{bookingId}',         'verb' => 'GET'],

        // Public portal SPA shell. Registered AFTER all /portal/api/* routes so
        // the API wins, and BEFORE the main-app catch-all so /portal serves the
        // isolated portal bundle rather than the Nextcloud-authenticated app.
        ['name' => 'portalPage#index', 'url' => '/portal', 'verb' => 'GET'],
        ['name' => 'portalPage#subpath', 'url' => '/portal/{path}', 'verb' => 'GET', 'requirements' => ['path' => '^(?!api/).*'], 'defaults' => ['path' => '']],

        // BI export + data-warehouse sink (camelCase slugs match the controller class names).
        // exportDestination / exportJob / exportRun / exportSchemaSnapshot object CRUD is handled
        // by OpenRegister's generic object API; these are the validation, test, scheduling,
        // history-filter and retry actions the generic API cannot express (REQ-BIE-001/002/003/011).
        // Static collection + action routes are declared before the {id} member routes so the
        // router never mistakes "test-run" or "destinations" for an {id} (ADR-016).
        // Export all data in one archive (data-portability-full-export REQ-DPE-002), administrators only.
        ['name' => 'fullExport#start',          'url' => '/api/export/full',                  'verb' => 'POST'],
        ['name' => 'fullExport#status',         'url' => '/api/export/full',                  'verb' => 'GET'],
        ['name' => 'exportJob#listDestinations',  'url' => '/api/export/destinations',          'verb' => 'GET'],
        ['name' => 'exportJob#createDestination', 'url' => '/api/export/destinations',          'verb' => 'POST'],
        ['name' => 'exportJob#updateDestination', 'url' => '/api/export/destinations/{id}',      'verb' => 'PUT'],
        ['name' => 'exportJob#deleteDestination', 'url' => '/api/export/destinations/{id}',      'verb' => 'DELETE'],
        ['name' => 'exportJob#testDestination',   'url' => '/api/export/destinations/{id}/test', 'verb' => 'POST'],

        ['name' => 'exportJob#describeSchedule', 'url' => '/api/export/schedule/describe', 'verb' => 'GET'],
        ['name' => 'exportJob#listJobs',   'url' => '/api/export/jobs',              'verb' => 'GET'],
        ['name' => 'exportJob#createJob',  'url' => '/api/export/jobs',              'verb' => 'POST'],
        ['name' => 'exportJob#showJob',    'url' => '/api/export/jobs/{id}',         'verb' => 'GET'],
        ['name' => 'exportJob#updateJob',  'url' => '/api/export/jobs/{id}',         'verb' => 'PUT'],
        ['name' => 'exportJob#deleteJob',  'url' => '/api/export/jobs/{id}',         'verb' => 'DELETE'],
        ['name' => 'exportJob#testRun',    'url' => '/api/export/jobs/{id}/test-run', 'verb' => 'POST'],
        ['name' => 'exportJob#enableJob',  'url' => '/api/export/jobs/{id}/enable',   'verb' => 'POST'],
        ['name' => 'exportJob#disableJob', 'url' => '/api/export/jobs/{id}/disable',  'verb' => 'POST'],

        ['name' => 'exportRun#listRuns', 'url' => '/api/export/runs',           'verb' => 'GET'],
        ['name' => 'exportRun#showRun',  'url' => '/api/export/runs/{id}',       'verb' => 'GET'],
        ['name' => 'exportRun#retryRun', 'url' => '/api/export/runs/{id}/retry', 'verb' => 'POST'],

        // Appointment booking — admin lifecycle actions (member 11 of 12).
        // All endpoints require an authenticated user (#[NoAdminRequired]);
        // BookingService runs the per-status transition + IDOR guards.
        ['name' => 'bookingAdmin#reschedule',     'url' => '/api/bookings/{id}/reschedule',     'verb' => 'POST'],
        ['name' => 'bookingAdmin#cancel',         'url' => '/api/bookings/{id}/cancel',         'verb' => 'POST'],
        ['name' => 'bookingAdmin#markCompleted',  'url' => '/api/bookings/{id}/complete',       'verb' => 'POST'],
        ['name' => 'bookingAdmin#markNoShow',     'url' => '/api/bookings/{id}/no-show',        'verb' => 'POST'],
        ['name' => 'bookingAdmin#sendReminder',   'url' => '/api/bookings/{id}/send-reminder',  'verb' => 'POST'],
        ['name' => 'bookingAdmin#confirmDeposit', 'url' => '/api/bookings/{id}/confirm-deposit', 'verb' => 'POST'],

        // Which active, bookable resources match a service (REQ-SRG-002): one
        // service, and the count per service for the services list.
        ['name' => 'appointmentEligibility#eligibleResourceCounts', 'url' => '/api/appointment-services/eligible-resources', 'verb' => 'GET'],
        ['name' => 'appointmentEligibility#eligibleResources',      'url' => '/api/appointment-services/{id}/eligible-resources', 'verb' => 'GET'],
        // How busy a service or resource is (REQ-SRG-003, REQ-SRG-004): one call per page.
        ['name' => 'appointmentFigures#serviceFigures',  'url' => '/api/appointment-services/{id}/figures',  'verb' => 'GET'],
        ['name' => 'appointmentFigures#resourceFigures', 'url' => '/api/appointment-resources/{id}/figures', 'verb' => 'GET'],

        // Loyalty program (loyalty-program — REQ-LOY-001..010).
        ['name' => 'loyalty#getAccount',         'url' => '/api/loyalty/accounts/{accountId}',          'verb' => 'GET'],
        ['name' => 'loyalty#getAccountHistory',  'url' => '/api/loyalty/accounts/{accountId}/history',  'verb' => 'GET'],
        ['name' => 'loyalty#getRedemptionOptions',    'url' => '/api/loyalty/redemption/options/{programmeId}/{accountId}', 'verb' => 'GET'],
        ['name' => 'loyaltyPayment#pay',               'url' => '/api/loyalty/accounts/{accountId}/pay',                   'verb' => 'POST'],
        ['name' => 'loyalty#initiateRedemption',      'url' => '/api/loyalty/redemption/initiate/{accountId}/{optionId}',   'verb' => 'POST'],
        ['name' => 'loyalty#lookupRedemptionCode',    'url' => '/api/loyalty/redemption/{code}/validate',                   'verb' => 'POST'],
        ['name' => 'loyalty#useRedemptionCode',       'url' => '/api/loyalty/redemption/{code}/use',                        'verb' => 'POST'],
        ['name' => 'loyalty#issueGiftCard',     'url' => '/api/loyalty/gift-card/issue',                 'verb' => 'POST'],
        ['name' => 'loyalty#lookupGiftCard',    'url' => '/api/loyalty/gift-card/validate',              'verb' => 'POST'],
        ['name' => 'loyalty#redeemGiftCard',    'url' => '/api/loyalty/gift-card/redeem',                'verb' => 'POST'],
        ['name' => 'loyalty#activateGiftCard',  'url' => '/api/loyalty/gift-card/activate/{giftCardId}', 'verb' => 'POST'],
        ['name' => 'loyalty#activateProgramme', 'url' => '/api/loyalty/programme/{programmeId}/activate', 'verb' => 'POST'],
        ['name' => 'loyaltyReporting#kpis',               'url' => '/api/loyalty/reporting/{programmeId}/kpis',          'verb' => 'GET'],
        ['name' => 'loyaltyReporting#liability',          'url' => '/api/loyalty/reporting/{programmeId}/liability',     'verb' => 'GET'],
        ['name' => 'loyaltyReporting#tierDistribution',   'url' => '/api/loyalty/reporting/{programmeId}/tiers',         'verb' => 'GET'],
        ['name' => 'loyaltyReporting#expiryForecast',     'url' => '/api/loyalty/reporting/{programmeId}/expiry-forecast', 'verb' => 'GET'],
        // loyaltyGdpr#* routes retired (ADR-047 Phase-3): loyalty GDPR export/erase
        // is subsumed by OpenRegister's cross-register DSAR erase; LoyaltyGdprController removed.

        // CRM workflow automation has been migrated to the OpenRegister
        // flow leaf (NC Flow / n8n) per migrate-automation-to-flow-leaf;
        // no automation / webhook / dmn endpoints remain in pipelinq.

        // Marketing blast provider webhooks (signature-verified, PublicPage)
        // marketing-segmentation-and-blast-05-jobs-and-webhooks.
        // camelCase slug matches BlastWebhookController class name.
        ['name' => 'blastWebhook#sendgrid', 'url' => '/api/blast-webhooks/sendgrid', 'verb' => 'POST'],
        ['name' => 'blastWebhook#ses',      'url' => '/api/blast-webhooks/ses',      'verb' => 'POST'],
        ['name' => 'blastWebhook#twilio',   'url' => '/api/blast-webhooks/twilio',   'verb' => 'POST'],
        // marketing-mail-transports: four more bulk-provider webhooks,
        // same signature-verified/PublicPage shape as the three above.
        ['name' => 'blastWebhook#brevo',    'url' => '/api/blast-webhooks/brevo',    'verb' => 'POST'],
        ['name' => 'blastWebhook#mailjet',  'url' => '/api/blast-webhooks/mailjet',  'verb' => 'POST'],
        ['name' => 'blastWebhook#mailgun',  'url' => '/api/blast-webhooks/mailgun',  'verb' => 'POST'],
        ['name' => 'blastWebhook#postmark', 'url' => '/api/blast-webhooks/postmark', 'verb' => 'POST'],

        // marketing-mail-transports: deliverability panel's SPF/DKIM/DMARC
        // check (AuthorizedAdminSetting; not CRUD, so it is not on
        // useObjectStore). camelCase slug matches MailTransportController.
        ['name' => 'mailTransport#checkDeliverability', 'url' => '/api/mail-transports/{id}/check-deliverability', 'verb' => 'POST'],

        // First-party marketing-email open/click tracking (HMAC-signed
        // tokens, PublicPage, fail-closed) — marketing-email-open-click-tracking.
        // camelCase slug matches BlastTrackingController class name.
        ['name' => 'blastTracking#open',  'url' => '/api/blast/track/open/{token}',  'verb' => 'GET'],
        ['name' => 'blastTracking#click', 'url' => '/api/blast/track/click/{token}', 'verb' => 'GET'],

        // Mailing lists — the subscriber's four doors (marketing-lists-and-
        // double-opt-in). PublicPage + signed token + throttled per ADR-082;
        // they stay on pipelinq rather than moving to portaliq because an
        // RFC 8058 List-Unsubscribe header names the URL (ADR-108).
        // camelCase slug matches ListPublicController class name.
        // The literal-prefixed paths come FIRST: `/api/lists/confirm/{token}`
        // and `/api/lists/{id}/subscribe` are different shapes, but ordering
        // them by specificity keeps that true if either ever gains a segment.
        ['name' => 'listPublic#confirm',          'url' => '/api/lists/confirm/{token}',     'verb' => 'GET'],
        ['name' => 'listPublic#unsubscribePage',  'url' => '/api/lists/unsubscribe/{token}', 'verb' => 'GET'],
        ['name' => 'listPublic#unsubscribe',      'url' => '/api/lists/unsubscribe/{token}', 'verb' => 'POST'],
        ['name' => 'listPublic#preferences',      'url' => '/api/lists/preferences/{token}', 'verb' => 'GET'],
        ['name' => 'listPublic#savePreferences',  'url' => '/api/lists/preferences/{token}', 'verb' => 'POST'],
        ['name' => 'listPublic#subscribe',        'url' => '/api/lists/{id}/subscribe',      'verb' => 'POST'],

        // Appointment booking — deposit payment webhook (signature-verified, PublicPage)
        // appointment-booking-08-deposit-payment / REQ-APT-010.
        // openconnector hits this URL with the payment outcome.
        ['name' => 'appointmentPaymentWebhook#callback', 'url' => '/api/appointment-payment-webhook', 'verb' => 'POST'],

        // ZGW API bridge — NRC notification inbox (bearer-authenticated, PublicPage)
        // zgw-api-bridge / REQ-ZGW-007. Open Notificaties posts here on every
        // zaak/status/besluit/catalogi event for a subscribed gemeente.
        ['name' => 'zgwNotification#inbox', 'url' => '/api/zgw/notificaties/inbox', 'verb' => 'POST'],

        // WhatsApp / SMS messaging webhooks (signature-verified, PublicPage)
        // whatsapp-sms-channel-adapter / REQ-003. Specific routes precede
        // any wildcard catch-alls (ADR-016).
        ['name' => 'messagingWebhook#whatsapp', 'url' => '/api/messaging-webhooks/whatsapp/{providerId}', 'verb' => 'POST'],
        ['name' => 'messagingWebhook#sms',      'url' => '/api/messaging-webhooks/sms/{providerId}',      'verb' => 'POST'],
        // Outbound agent messaging (outbound-messaging-provider-wiring):
        // server-side send + composer preflight + consent recording +
        // admin-gated zero-cost provider connectivity test.
        ['name' => 'messaging#send',         'url' => '/api/messaging/send',                    'verb' => 'POST'],
        ['name' => 'messaging#resend',       'url' => '/api/messaging/messages/{id}/resend',    'verb' => 'POST'],
        ['name' => 'messaging#preflight',    'url' => '/api/messaging/preflight/{contactId}',   'verb' => 'GET'],
        ['name' => 'messaging#consent',      'url' => '/api/messaging/consent',                 'verb' => 'POST'],
        ['name' => 'messaging#testProvider', 'url' => '/api/messaging/providers/{id}/test',     'verb' => 'POST'],
        // The account the SMS and WhatsApp webhooks write as (admin only).
        ['name' => 'messagingAdmin#getServiceAccount',  'url' => '/api/messaging/service-account', 'verb' => 'GET'],
        ['name' => 'messagingAdmin#saveServiceAccount', 'url' => '/api/messaging/service-account', 'verb' => 'PUT'],
        // The ticket mailboxes: Mail accounts whose inbox opens tickets in the Queue (admin only).
        ['name' => 'mailIntakeAdmin#accounts',     'url' => '/api/admin/mail-intake/accounts', 'verb' => 'GET'],
        ['name' => 'mailIntakeAdmin#saveAccounts', 'url' => '/api/admin/mail-intake/accounts', 'verb' => 'PUT'],
        // The account background work (the call mirror) writes as (admin only).
        ['name' => 'backgroundServiceAccount#show', 'url' => '/api/background/service-account', 'verb' => 'GET'],
        ['name' => 'backgroundServiceAccount#save', 'url' => '/api/background/service-account', 'verb' => 'PUT'],
        // Semantic object handoff emit (ADR-051 / semantic-handoff-emit):
        // request -> ns#Case, active contract -> ns#Invoice. Kind-addressed via
        // OpenRegister's handoff engine; actions hide when no app implements the kind.
        ['name' => 'semanticHandoff#requestAvailability',    'url' => '/api/handoff/request/{id}/availability',       'verb' => 'GET'],
        ['name' => 'semanticHandoff#convertRequestToCase',   'url' => '/api/handoff/request/{id}/convert-to-case',    'verb' => 'POST'],
        ['name' => 'semanticHandoff#contractAvailability',   'url' => '/api/handoff/contract/{id}/availability',      'verb' => 'GET'],
        ['name' => 'semanticHandoff#sendContractToInvoicing','url' => '/api/handoff/contract/{id}/send-to-invoicing', 'verb' => 'POST'],

        // Woo citizen journey J4 (questions-about-a-citizen-dossier): the two
        // portal endpoint actions portaliq forwards with a signed
        // X-Portal-Subject assertion (the only credential), and the employee's
        // conversion of a question into a dossiq Woo request.
        ['name' => 'portalQuestion#ask',              'url' => '/api/portal/questions',                     'verb' => 'POST'],
        ['name' => 'portalQuestion#reply',            'url' => '/api/portal/questions/reply',               'verb' => 'POST'],
        ['name' => 'portalQuote#accept',              'url' => '/api/portal/quotes/accept',                 'verb' => 'POST'],
        ['name' => 'portalContract#sign',             'url' => '/api/portal/contracts/sign',                'verb' => 'POST'],
        ['name' => 'portalContract#refuse',           'url' => '/api/portal/contracts/refuse',              'verb' => 'POST'],
        ['name' => 'portalQuoteSigning#sign',         'url' => '/api/portal/quotes/sign',                   'verb' => 'POST'],
        ['name' => 'portalQuoteSigning#decline',      'url' => '/api/portal/quotes/decline',                'verb' => 'POST'],
        ['name' => 'portalQuoteSigning#document',     'url' => '/api/portal/quotes/document',               'verb' => 'POST'],
        ['name' => 'portalOwnTicket#resolve',         'url' => '/api/portal/requests/resolve',              'verb' => 'POST'],
        ['name' => 'portalOwnTicket#approve',         'url' => '/api/portal/requests/approve',              'verb' => 'POST'],
        ['name' => 'portalMessage#replyToRequest',    'url' => '/api/portal/requests/reply',                'verb' => 'POST'],
        ['name' => 'portalMessage#reply',             'url' => '/api/portal/messages/reply',                'verb' => 'POST'],
        ['name' => 'portalMessage#send',              'url' => '/api/portal/messages',                      'verb' => 'POST'],
        ['name' => 'ticketWooRequest#availability',   'url' => '/api/tickets/{id}/woo-request/availability', 'verb' => 'GET'],
        ['name' => 'ticketWooRequest#convert',        'url' => '/api/tickets/{id}/woo-request',              'verb' => 'POST'],
        // "Assign to me" on TicketDetail and the Queue (detail-pages-read-at-a-glance).
        // The phone search over tickets (contact-moments-phone-lookup).
        ['name' => 'ticketPhone#byPhone',             'url' => '/api/tickets/by-phone',                     'verb' => 'GET'],
        ['name' => 'ticketAssign#assignOldest',       'url' => '/api/tickets/assign-oldest',                 'verb' => 'POST'],
        ['name' => 'ticketAssign#assignToMe',         'url' => '/api/tickets/{id}/assign-to-me',             'verb' => 'POST'],
        ['name' => 'ticketAssign#passOn',             'url' => '/api/tickets/{id}/pass-on',                  'verb' => 'POST'],
        // What the resident reads of a ticket, for the preview on TicketDetail (portal-resident-view-preview).
        ['name' => 'residentView#show',               'url' => '/api/tickets/{id}/resident-view',            'verb' => 'GET'],

        // Shillinq time-intake billing handoff — real emit side of the
        // time-approval-workflow delegation (time-billing-handoff-emit).
        // Manager-gated; the deep-link to the detected Shillinq app stays the fallback
        // when unavailable.
        ['name' => 'billingHandoff#availability', 'url' => '/api/billing/handoff/{clientId}/availability', 'verb' => 'GET'],
        ['name' => 'billingHandoff#trigger',      'url' => '/api/billing/handoff/{clientId}',              'verb' => 'POST'],
        // Berichtenbox bridge (burgerportaal-mijnoverheid-bridge).
        // Logius webhooks for read-receipt + inbound replies — HMAC-SHA256
        // signature-verified (REQ-RECEIPT-005 / REQ-INBOUND-006).
        ['name' => 'berichtenboxWebhook#readReceipt',  'url' => '/api/webhook/berichtenbox/read',  'verb' => 'POST'],
        ['name' => 'berichtenboxWebhook#inboundReply', 'url' => '/api/webhook/berichtenbox/reply', 'verb' => 'POST'],
        // Admin ops — retry a failed message + read aggregate stats.
        ['name' => 'berichtenboxAdmin#retry', 'url' => '/api/admin/berichtenbox/message/{id}/retry', 'verb' => 'POST'],
        ['name' => 'berichtenboxAdmin#stats', 'url' => '/api/admin/berichtenbox/stats',              'verb' => 'GET'],
        // Marketing — Segments (marketing-segmentation-and-blast chain member 06).
        // Specific routes precede any wildcard {slug} routes (ADR-016).
        ['name' => 'segment#index',         'url' => '/api/segments',                  'verb' => 'GET'],
        // Above `{id}` so "signals" is never captured as a segment id.
        ['name' => 'segment#signals',       'url' => '/api/segments/signals',          'verb' => 'GET'],
        ['name' => 'segment#create',        'url' => '/api/segments',                  'verb' => 'POST'],
        ['name' => 'segment#preview',       'url' => '/api/segments/preview',          'verb' => 'POST'],
        ['name' => 'segment#refreshSize',   'url' => '/api/segments/{id}/size',        'verb' => 'POST'],
        ['name' => 'segment#members',       'url' => '/api/segments/{id}/members',     'verb' => 'GET'],
        ['name' => 'segment#compliance',    'url' => '/api/segments/{id}/compliance',  'verb' => 'GET'],
        ['name' => 'segment#show',          'url' => '/api/segments/{id}',             'verb' => 'GET'],
        ['name' => 'segment#update',        'url' => '/api/segments/{id}',             'verb' => 'PATCH'],

        // Marketing — Mailing lists and subscriptions (marketing-lists-and-
        // double-opt-in). The marketer's side; the subscriber's side is the
        // PublicPage block above. Specific routes precede any wildcard {id}
        // routes (ADR-016).
        ['name' => 'mailingList#index',         'url' => '/api/mailing-lists',                    'verb' => 'GET'],
        ['name' => 'mailingList#create',        'url' => '/api/mailing-lists',                    'verb' => 'POST'],
        ['name' => 'mailingList#subscriptions', 'url' => '/api/mailing-lists/{id}/subscriptions', 'verb' => 'GET'],
        ['name' => 'mailingList#show',          'url' => '/api/mailing-lists/{id}',               'verb' => 'GET'],
        ['name' => 'mailingList#update',        'url' => '/api/mailing-lists/{id}',               'verb' => 'PATCH'],
        ['name' => 'subscription#softOptIn',    'url' => '/api/subscriptions/soft-opt-in',        'verb' => 'POST'],
        ['name' => 'subscription#unsubscribe',  'url' => '/api/subscriptions/unsubscribe',        'verb' => 'POST'],
        ['name' => 'subscription#forContact',      'url' => '/api/contacts/{contactId}/subscriptions',  'verb' => 'GET'],
        ['name' => 'subscription#preferenceLink',  'url' => '/api/contacts/{contactId}/preference-link', 'verb' => 'GET'],

        // Marketing — CampaignTemplates (marketing-segmentation-and-blast chain member 06).
        // Specific routes precede any wildcard {slug} routes (ADR-016).
        ['name' => 'template#index',   'url' => '/api/templates',          'verb' => 'GET'],
        ['name' => 'template#create',  'url' => '/api/templates',          'verb' => 'POST'],
        // The Blocks editor's preview of unsaved blocks (marketing-block-editor).
        ['name' => 'template#render',  'url' => '/api/templates/render',   'verb' => 'POST'],
        ['name' => 'template#articles', 'url' => '/api/templates/articles', 'verb' => 'GET'],
        ['name' => 'template#preview', 'url' => '/api/templates/{id}/preview', 'verb' => 'GET'],
        ['name' => 'template#validate', 'url' => '/api/templates/{id}/validate', 'verb' => 'POST'],
        // How many recipients of an audience a template's variables leave empty (marketing-mail-templates).
        ['name' => 'templateVariable#emptyVariables', 'url' => '/api/templates/{id}/empty-variables', 'verb' => 'GET'],
        ['name' => 'template#show',    'url' => '/api/templates/{id}',     'verb' => 'GET'],
        ['name' => 'template#update',  'url' => '/api/templates/{id}',     'verb' => 'PATCH'],

        // Shared label list: a rename also rewrites the items that carry the label.
        ['name' => 'label#rename', 'url' => '/api/labels/{id}/rename', 'verb' => 'POST'],

        // Marketing — Social publishing (social-publishing, phase 3). Three
        // objects, three controllers. Literal-suffixed routes (connect,
        // attach, revoke, sync, submit, approve, reject, publications, retry,
        // share, confirm-share) precede the bare {id} routes (ADR-016), and
        // the static /api/social-performance is declared before anything that
        // could take it for an id.
        ['name' => 'socialAccount#index',   'url' => '/api/social-accounts',              'verb' => 'GET'],
        ['name' => 'socialAccount#create',  'url' => '/api/social-accounts',              'verb' => 'POST'],
        ['name' => 'socialAccount#connect', 'url' => '/api/social-accounts/{id}/connect', 'verb' => 'POST'],
        ['name' => 'socialAccount#attach',  'url' => '/api/social-accounts/{id}/attach',  'verb' => 'POST'],
        ['name' => 'socialAccount#revoke',  'url' => '/api/social-accounts/{id}/revoke',  'verb' => 'POST'],
        ['name' => 'socialAccount#sync',    'url' => '/api/social-accounts/{id}/sync',    'verb' => 'POST'],
        ['name' => 'socialAccount#show',    'url' => '/api/social-accounts/{id}',         'verb' => 'GET'],

        ['name' => 'socialPost#networkPerformance', 'url' => '/api/social-performance/networks', 'verb' => 'GET'],
        ['name' => 'socialPost#performance',  'url' => '/api/social-performance',              'verb' => 'GET'],
        ['name' => 'socialPost#index',        'url' => '/api/social-posts',                    'verb' => 'GET'],
        ['name' => 'socialPost#create',       'url' => '/api/social-posts',                    'verb' => 'POST'],
        ['name' => 'socialPost#submit',       'url' => '/api/social-posts/{id}/submit',        'verb' => 'POST'],
        ['name' => 'socialPost#approve',      'url' => '/api/social-posts/{id}/approve',       'verb' => 'POST'],
        ['name' => 'socialPost#reject',       'url' => '/api/social-posts/{id}/reject',        'verb' => 'POST'],
        ['name' => 'socialPost#publications', 'url' => '/api/social-posts/{id}/publications',  'verb' => 'GET'],
        ['name' => 'socialPost#show',         'url' => '/api/social-posts/{id}',               'verb' => 'GET'],
        ['name' => 'socialPost#update',       'url' => '/api/social-posts/{id}',               'verb' => 'PATCH'],

        ['name' => 'socialPost#retry',              'url' => '/api/social-publications/{id}/retry',         'verb' => 'POST'],
        ['name' => 'socialAdvocacy#share',          'url' => '/api/social-publications/{id}/share',         'verb' => 'GET'],
        ['name' => 'socialAdvocacy#confirmShare',   'url' => '/api/social-publications/{id}/confirm-share', 'verb' => 'POST'],

        // Marketing — Search Console (marketing-campaign-attribution): top queries
        // over a window plus the connection status. Static path, no wildcard.
        ['name' => 'searchConsole#index', 'url' => '/api/marketing/search-queries', 'verb' => 'GET'],

        // Marketing — search intelligence (marketing-search-intelligence, phase 5).
        // The proposals read serves the whole Keywords page in ONE request; the
        // confirmation is the only path that creates a keywordTarget. Every
        // path here is literal except the watch id, which comes last (ADR-016).
        ['name' => 'keywordIntelligence#proposals', 'url' => '/api/marketing/keyword-proposals', 'verb' => 'GET'],
        ['name' => 'keywordIntelligence#targets',   'url' => '/api/marketing/keyword-targets',   'verb' => 'GET'],
        ['name' => 'keywordIntelligence#confirm',   'url' => '/api/marketing/keyword-targets',   'verb' => 'POST'],
        ['name' => 'marketingConnector#matomo',          'url' => '/api/marketing/matomo/report',    'verb' => 'GET'],
        ['name' => 'marketingConnector#siteVisits',      'url' => '/api/marketing/matomo/visits',    'verb' => 'GET'],
        ['name' => 'marketingConnector#connectionAudit', 'url' => '/api/marketing/connection-audit', 'verb' => 'GET'],
        ['name' => 'competitorWatch#index', 'url' => '/api/marketing/watch-events', 'verb' => 'GET'],
        ['name' => 'competitorWatch#run',   'url' => '/api/marketing/competitor-watches/{id}/run', 'verb' => 'POST'],

        // Marketing — Campaigns (marketing-campaigns): the aggregate report the
        // one campaign report page renders from, and the action that asks
        // portaliq for a landing page. Plain campaign reads and writes go
        // through OpenRegister's object API, so no CRUD routes live here.
        // The static vocabulary route precedes every {id} route (ADR-016);
        // reads and lists still go through OpenRegister's object API.
        ['name' => 'campaign#vocabularies',      'url' => '/api/campaigns/vocabulary',        'verb' => 'GET'],
        ['name' => 'campaign#create',            'url' => '/api/campaigns',                   'verb' => 'POST'],
        ['name' => 'campaign#report',            'url' => '/api/campaigns/{id}/report',       'verb' => 'GET'],
        ['name' => 'campaign#createLandingPage', 'url' => '/api/campaigns/{id}/landing-page', 'verb' => 'POST'],
        // marketing-events REQ-MEV-001: the campaign page's Create event.
        ['name' => 'campaignEvent#create',       'url' => '/api/campaigns/{id}/events',       'verb' => 'POST'],
        ['name' => 'campaign#update',            'url' => '/api/campaigns/{id}',              'verb' => 'PATCH'],

        // Marketing — Journeys (marketing-integrated-campaigns). A journey is
        // compiled into an OpenRegister flow on every write, so the write path
        // cannot be the plain object API: a journey saved through it would be
        // stored and never compiled, which looks exactly like a journey whose
        // trigger has not fired yet.
        ['name' => 'journey#index',   'url' => '/api/journeys',              'verb' => 'GET'],
        ['name' => 'journey#create',  'url' => '/api/journeys',              'verb' => 'POST'],
        ['name' => 'journey#compile', 'url' => '/api/journeys/{id}/compile', 'verb' => 'POST'],
        ['name' => 'journey#runs',    'url' => '/api/journeys/{id}/runs',    'verb' => 'GET'],
        ['name' => 'journey#setStatus', 'url' => '/api/journeys/{id}/status', 'verb' => 'POST'],
        ['name' => 'journey#show',    'url' => '/api/journeys/{id}',         'verb' => 'GET'],
        ['name' => 'journey#update',  'url' => '/api/journeys/{id}',         'verb' => 'PATCH'],

        // Marketing — Weekly review (marketing-integrated-campaigns, ADR-112).
        ['name' => 'weeklyReview#show',     'url' => '/api/weekly-review',          'verb' => 'GET'],
        ['name' => 'weeklyReview#generate', 'url' => '/api/weekly-review/generate', 'verb' => 'POST'],

        // Marketing — Blasts (marketing-segmentation-and-blast chain member 06).
        // Specific routes precede any wildcard {slug} routes (ADR-016).
        ['name' => 'blast#index',      'url' => '/api/blasts',                     'verb' => 'GET'],
        ['name' => 'blast#create',     'url' => '/api/blasts',                     'verb' => 'POST'],
        ['name' => 'blast#send',       'url' => '/api/blasts/{id}/send',           'verb' => 'POST'],
        ['name' => 'blast#cancel',     'url' => '/api/blasts/{id}/cancel',         'verb' => 'POST'],
        ['name' => 'blast#deliveries', 'url' => '/api/blasts/{id}/deliveries',     'verb' => 'GET'],
        ['name' => 'blast#attribution', 'url' => '/api/blasts/{id}/attribution',   'verb' => 'GET'],
        // Phase 2 of the fleet traffic programme (marketing-campaign-attribution):
        // mailbox numbers plus the site sessions Portaliq attributed to the campaign.
        ['name' => 'blast#performance', 'url' => '/api/blasts/{id}/performance',   'verb' => 'GET'],
        ['name' => 'blast#show',       'url' => '/api/blasts/{id}',                'verb' => 'GET'],
        ['name' => 'blast#update',     'url' => '/api/blasts/{id}',                'verb' => 'PATCH'],

        // BRP / BSN — Haalcentraal Personen integration (bsn-validatie-en-brp-lookup).
        // Specific routes precede any wildcard {slug} routes (ADR-016).
        ['name' => 'brp#lookup',           'url' => '/api/brp/lookup',                    'verb' => 'POST'],
        ['name' => 'brp#access',           'url' => '/api/brp/access',                    'verb' => 'GET'],
        ['name' => 'brp#revealAddress',    'url' => '/api/brp/contact/{id}/reveal-address', 'verb' => 'POST'],
        ['name' => 'brp#optOutCreate',     'url' => '/api/brp/opt-out',                   'verb' => 'POST'],
        ['name' => 'brp#mutationWebhook',  'url' => '/api/brp/mutations',                 'verb' => 'POST'],
        ['name' => 'brpAdmin#get',                 'url' => '/api/brp/settings',                  'verb' => 'GET'],
        ['name' => 'brpAdmin#save',                'url' => '/api/brp/settings',                  'verb' => 'POST'],
        ['name' => 'brpAdmin#rotateWebhookSecret', 'url' => '/api/brp/settings/webhook-secret',   'verb' => 'POST'],
        // KCC Werkplek — unified agent workspace (kcc-werkplek).
        // Specific routes precede any wildcard {path} catch-all (ADR-016).
        ['name' => 'kccWerkplek#stateAction',           'url' => '/api/kcc-werkplek/state',        'verb' => 'GET'],
        ['name' => 'kccWerkplek#setAvailabilityAction', 'url' => '/api/kcc-werkplek/availability', 'verb' => 'PUT'],

        // xWiki integration proxy (xwiki-integration). Thin GET proxy to the
        // xWiki REST API; all endpoints are #[NoAdminRequired] + #[NoCSRFRequired]
        // and admin-tunable via xwiki_* settings.
        ['name' => 'xWiki#search', 'url' => '/api/xwiki/search',                    'verb' => 'GET'],
        ['name' => 'xWiki#pages',  'url' => '/api/xwiki/pages',                     'verb' => 'GET'],
        ['name' => 'xWiki#page',   'url' => '/api/xwiki/page/{wiki}/{page}',        'verb' => 'GET', 'requirements' => ['page' => '.+']],
        ['name' => 'xWiki#status', 'url' => '/api/xwiki/status',                    'verb' => 'GET'],

        // AVG / DSAR (GDPR data-subject request) — the entire app-side workflow
        // (avgVerzoek#*, avgEvidence#*, avgRedaction#*, avgDenial#*, avgBundle#*)
        // and the MDM right-of-deletion workflow (mdmAvgWorkflow#*) were removed
        // by consume-or-dsar (ADR-047 Phase 3). DSAR is owned by OpenRegister's
        // case engine (/apps/openregister/avg + /api/gdpr/*); pipelinq registers
        // as an evidence source (PipelinqEvidenceSourceProvider) and deep-links
        // handlers into OR's AVG surface. Existing avgVerzoek objects are
        // migrated to OR dataSubjectRequest cases by MigrateAvgVerzoekenToOrDsar.

        // Master Data Management — the app-side read-API (`/api/mdm/master*`,
        // MdmApiController) was removed by retire-mdm-sync-queue (ADR-022 /
        // ADR-045 #D): downstream apps read master entities directly from
        // OpenRegister's `/api/objects` surface, and MDM steward views, merge
        // tooling, trust-config CRUD and the sync queue are all hosted by
        // OpenRegister.

        // Contract & renewal tracking (contract-renewal-tracking) — app-logic only
        // (numbering, guarded transitions, recurring-revenue metrics). Plain CRUD
        // reads go through OpenRegister directly via useObjectStore (ADR-022).
        ['name' => 'contract#create',         'url' => '/api/contracts', 'verb' => 'POST'],
        ['name' => 'contract#figures',        'url' => '/api/contracts/{id}/figures', 'verb' => 'GET'],
        ['name' => 'contractSigning#offerSignature', 'url' => '/api/contracts/{id}/offer-signature', 'verb' => 'POST'],
        ['name' => 'contract#summary',        'url' => '/api/contracts/metrics/summary', 'verb' => 'GET'],
        ['name' => 'contract#renewalMetrics', 'url' => '/api/contracts/metrics/renewal', 'verb' => 'GET'],

        // Commercial-configuration store (ADR-080). Consume-only: pipelinq browses a
        // remote registry through OpenRegister AppHost's GenericStoreService and
        // installs CONFIGURATION only (pipelines, queues, skills, catalogues,
        // POS and loyalty setup). The record schemas are refused by
        // StoreController::INSTALLABLE_SLUGS. These sit ABOVE the SPA catch-all
        // because that route matches `.*` and would otherwise answer them with HTML.
        ['name' => 'store#search',       'url' => '/api/store/items',                 'verb' => 'GET'],
        ['name' => 'store#install',      'url' => '/api/store/items/{slug}/install',  'verb' => 'POST', 'requirements' => ['slug' => '[a-z0-9][a-z0-9-]*[a-z0-9]']],
        ['name' => 'store#getSettings',  'url' => '/api/store/settings',              'verb' => 'GET'],
        ['name' => 'store#saveSettings', 'url' => '/api/store/settings',              'verb' => 'PUT'],
        ['name' => 'store#publishable',  'url' => '/api/store/publishable',           'verb' => 'GET'],
        ['name' => 'store#publish',      'url' => '/api/store/publish',               'verb' => 'POST'],

        // SPA catch-all — serves the Vue app for any frontend route (history mode)
        ['name' => 'dashboard#page', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.*'], 'defaults' => ['path' => '']],
    ],
]);
