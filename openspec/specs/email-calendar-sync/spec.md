---
status: done
---

# email-calendar-sync Specification

## Purpose

Enable bidirectional email and calendar synchronization in Pipelinq. Emails are automatically linked to contacts and pipeline items by matching sender/recipient addresses. Calendar events for follow-ups and meetings are synced with Nextcloud Calendar. This ensures that all communication context is captured in the CRM without manual data entry, leveraging Nextcloud's existing Mail and Calendar apps.

Email/calendar sync is a standard CRM capability, with modern platforms offering Gmail and Outlook sync with automatic contact matching and domain-based company linking, IMAP/SMTP integration with email-to-entity linking, and calendar sync with auto-contact creation from meeting participants. Nextcloud's built-in Mail and Calendar apps provide a natural integration path that standalone backends cannot match.

**Standards**: CalDAV (RFC 4791), iCalendar (RFC 5545), IMAP (RFC 3501), vCard (RFC 6350)
**Feature tier**: V1 (core sync), Enterprise (advanced analytics)
**Tender frequency**: Implicitly required by 32/69 tenders requiring communication and notification capabilities

## Data Model

Email and calendar sync metadata is stored as OpenRegister objects in the `pipelinq` register:
- **EmailLink**: email message ID, subject, sender, recipients (array), date, thread ID, linked entity type (client/contact/lead/request), linked entity UUID, direction (inbound/outbound), sync source (mail account ID), excluded (boolean)
- **CalendarLink**: calendar event UID, title, start datetime, end datetime, attendees (array), linked entity type, linked entity UUID, status (scheduled/completed/cancelled), created from (pipelinq/calendar)
- **SyncConfig**: per-user configuration stored via `IConfig` (user preferences) -- enabled accounts, sync scope, visibility settings

## Requirements

---

### Requirement: Emails MUST be automatically linked to CRM contacts

Inbound and outbound emails MUST be matched to Pipelinq contacts by email address.

**Feature tier**: V1

#### Scenario: Incoming email matched to contact
@e2e exclude background job: runs from Nextcloud cron, not from a page; no browser surface

- GIVEN contact `Jan de Vries` has email `jan@gemeente-utrecht.nl` in Pipelinq
- AND the Nextcloud Mail app receives an email from `jan@gemeente-utrecht.nl`
- WHEN the email sync background job runs (every 5 minutes via `ITimedJob`)
- THEN the system MUST create an `EmailLink` object linking the email to Jan's contact record
- AND the email MUST appear in Jan's klantbeeld interaction timeline showing: subject, sender, date, and a preview of the body (first 200 characters)

#### Scenario: Outgoing email matched to contact
@e2e exclude background job: runs from Nextcloud cron, not from a page; no browser surface

- GIVEN a user sends an email to `jan@gemeente-utrecht.nl` via Nextcloud Mail
- WHEN the email sync background job runs
- THEN the system MUST create an `EmailLink` object with direction "outbound" linked to Jan's contact record
- AND the email MUST appear in Jan's timeline as an outgoing interaction with a distinct icon (arrow-out)

#### Scenario: Email matched to organization by domain

- GIVEN organization `Gemeente Utrecht` has domain `gemeente-utrecht.nl` configured in a `domains` property on the client schema
- AND an email arrives from `info@gemeente-utrecht.nl` (no matching contact person)
- WHEN the email sync runs
- THEN the email MUST appear in the Gemeente Utrecht organization timeline
- AND the system MUST display a suggestion banner: "Contactpersoon aanmaken voor info@gemeente-utrecht.nl?"
- AND clicking the suggestion MUST open the contact creation form pre-filled with the email address and linked to the organization

#### Scenario: No match found
@e2e exclude covered by EmailMatchScenarioTest::testAnUnknownAddressMatchesAndLinksNothing (phpunit): a message from an unknown address links nothing (the email leaf is never resolved) and the Mail database is only read, never written.

- GIVEN an email arrives from an address not matching any contact, contact person, or organization domain
- THEN the email MUST NOT be added to any timeline
- AND the email MUST remain in the user's regular Nextcloud Mail inbox without modification

#### Scenario: Email matched to multiple contacts

- GIVEN an email is sent to both `jan@devries.nl` (Contact A) and `petra@bakker.nl` (Contact B)
- WHEN the email sync runs
- THEN the system MUST create an `EmailLink` for EACH matching contact
- AND the email MUST appear in both Contact A's and Contact B's timelines
- AND each link MUST indicate the role: "To", "CC", or "BCC" (if detectable)

---

### Requirement: Users MUST be able to manually link emails to pipeline items

Mail on a client, contact, lead or request SHALL be read through the mail leaf on the detail page (requirement "Enable email + calendar leaves on CRM detail pages"); the content is read in Nextcloud Mail. Pipelinq SHALL NOT keep an EmailLink timeline of its own. Board: pipelinq/PqSynchronisation.

#### Scenario: A user reads mail from the detail page
- WHEN a user opens the E-mails tab of a client
- THEN the mail leaf lists the matched mails with "De inhoud lees je in Nextcloud Mail"

### Requirement: Calendar events MUST sync with Nextcloud Calendar

Follow-ups and meetings created in Pipelinq MUST appear in Nextcloud Calendar and vice versa.

**Feature tier**: V1

#### Scenario: Create follow-up from Pipelinq

- GIVEN a user creates a follow-up for contact `Jan de Vries` on March 25 at 14:00
- WHEN the follow-up is saved
- THEN a calendar event MUST be created in the user's Nextcloud Calendar via `\OCA\DAV\CalDAV\CalDavBackend`
- AND the event MUST include: title "Follow-up: Jan de Vries", contact name in description, and a link back to the Pipelinq contact (URL in DESCRIPTION field)
- AND a `CalendarLink` object MUST be created linking the event to the contact
- AND the event MUST appear on the contact's timeline as a scheduled activity

#### Scenario: Create meeting with multiple attendees

- GIVEN a user creates a meeting for lead "Adviestraject Acme B.V." with attendees jan@devries.nl and petra@bakker.nl
- WHEN the meeting is saved
- THEN a calendar event MUST be created with both attendees in the ATTENDEE fields
- AND the event MUST be linked to the lead AND to each matching contact
- AND invitation emails MUST be sent via Nextcloud Calendar's standard invitation mechanism

#### Scenario: Calendar event with contact creates timeline entry

- GIVEN a user creates a calendar event in Nextcloud Calendar with attendee `jan@gemeente-utrecht.nl`
- AND `jan@gemeente-utrecht.nl` matches contact `Jan de Vries` in Pipelinq
- WHEN the calendar sync background job runs (every 5 minutes)
- THEN a `CalendarLink` object MUST be created linking the event to Jan's contact record
- AND the event MUST appear in Jan's klantbeeld timeline as type "Afspraak"

#### Scenario: Calendar event completion logging

- GIVEN a follow-up calendar event for March 25 exists linked to contact "Jan de Vries"
- WHEN the date passes
- THEN the timeline entry status MUST update to "Afgerond" (completed) automatically
- AND the system MUST display a prompt in the contact's timeline: "Notities toevoegen over het gesprek?"
- AND the user MUST be able to add notes that are stored as a comment on the `CalendarLink` object

#### Scenario: Reschedule follow-up

- GIVEN a follow-up for March 25 is linked to contact "Jan de Vries"
- WHEN the user reschedules the calendar event to March 28 via Nextcloud Calendar
- THEN the `CalendarLink` MUST be updated with the new date
- AND the timeline entry MUST reflect the new date
- AND the reschedule MUST be noted in the timeline: "Afspraak verplaatst van 25-03 naar 28-03"

---

### Requirement: Email sync MUST respect privacy and scope controls

The matching job SHALL only read the mailboxes the user enabled in their own settings (requirement "Per-user matching-job settings"); nobody else's mailbox is read. The leaf SHALL show only what the current user may read in Nextcloud Mail; there are no per-mail privacy toggles. Board: pipelinq/PqSynchronisation.

#### Scenario: A colleague does not see another user's mail
- GIVEN user A enabled matching for their mailbox
- WHEN user B opens the same client
- THEN the mail leaf lists only mail B may read in Nextcloud Mail

### Requirement: Sync MUST be near-real-time and handle conflicts

Email and calendar sync MUST be near-real-time and handle conflicts gracefully.

**Feature tier**: V1

#### Scenario: Sync frequency configuration
@e2e exclude background job: runs from Nextcloud cron, not from a page; no browser surface

- GIVEN email sync is enabled for a user
- THEN new emails MUST be synced within 5 minutes of arrival (via `ITimedJob` running every 5 minutes)
- AND calendar events MUST be synced within 5 minutes of creation/modification (same job cycle)
- AND an admin MUST be able to configure the sync interval globally (minimum: 2 minutes, maximum: 60 minutes)

#### Scenario: Deleted email handling

- GIVEN an email linked to contact `Jan` is deleted from Nextcloud Mail
- WHEN the next sync runs
- THEN the `EmailLink` object MUST be updated with a "deleted" flag
- AND the timeline entry MUST show "E-mail verwijderd" with the subject and date preserved
- AND the `EmailLink` MUST NOT be removed (audit trail preservation)

#### Scenario: Sync error handling
@e2e exclude background job: runs from Nextcloud cron, not from a page; no browser surface

- GIVEN the Nextcloud Mail app is temporarily unavailable or the mail account connection fails
- WHEN the sync job runs
- THEN the system MUST log the error and retry on the next cycle
- AND the user's sync status MUST show "Laatst gesynchroniseerd: [timestamp] - Fout bij synchronisatie"
- AND no data MUST be lost or corrupted due to the sync failure

#### Scenario: Large mailbox initial sync

- GIVEN a user enables email sync for an account with 10,000 emails
- WHEN the initial sync starts
- THEN the system MUST process emails in batches (100 per cycle) starting from the most recent
- AND the sync MUST NOT block other background jobs or cause timeouts
- AND a progress indicator MUST be shown: "Synchronisatie: 500/10.000 e-mails verwerkt"

---

### Requirement: Email sync MUST be configurable per user

Each user MUST be able to control their own email sync preferences.

**Feature tier**: V1

#### Scenario: User opt-in to email sync
@e2e exclude covered by EmailMatchScenarioTest::testANewUserHasMatchingSwitchedOff (phpunit): a user without saved settings reads back enabled false and no account.

- GIVEN a new Pipelinq user
- THEN email sync MUST be disabled by default
- AND the user MUST explicitly enable it via Pipelinq personal settings and select mail accounts
- AND the settings page MUST explain what data will be synced and who can see it

#### Scenario: Admin enforcement of email sync

- GIVEN an organization requires all KCC agents to have email sync enabled
- WHEN an admin enables "Force email sync" in Pipelinq admin settings
- THEN all users with the Nextcloud Mail app MUST have sync enabled
- AND users MUST still be able to select which accounts to sync (but cannot fully disable sync)

#### Scenario: Disable email sync

- GIVEN a user has email sync enabled with 500 linked emails
- WHEN the user disables email sync in personal settings
- THEN no new emails MUST be synced from that point forward
- AND existing `EmailLink` objects MUST be preserved (historical data remains on timelines)
- AND the user MUST be informed: "Bestaande koppelingen blijven bewaard"

---

### Requirement: Email Template Quick-Send

The system MUST support sending templated emails from CRM entity context for common communication scenarios.

**Feature tier**: V1

#### Scenario: Send follow-up template from lead

- GIVEN a user is viewing lead "Adviestraject Acme B.V." linked to contact "Petra Bakker"
- WHEN the user clicks "E-mail template" and selects "Offerte follow-up"
- THEN the system MUST open Nextcloud Mail compose with: recipient pre-filled (petra@bakker.nl), subject from template, body from template with merge fields resolved (e.g., {contact.name}, {lead.title})
- AND after sending, the email MUST be automatically linked to both the lead and the contact

#### Scenario: Manage email templates

- GIVEN an admin accesses Pipelinq's email template settings
- WHEN they create a template with name "Offerte follow-up", subject "Follow-up: {lead.title}", and body text with merge fields
- THEN the template MUST be stored as an OpenRegister object with schema `emailTemplate` in the pipelinq register
- AND the template MUST be available to all users when sending emails from entity context

#### Scenario: Template preview before sending

- GIVEN a user selects template "Offerte follow-up" for lead "Adviestraject Acme B.V."
- WHEN the template is selected
- THEN the system MUST display a preview with merge fields resolved showing the actual values
- AND the user MUST be able to edit the preview before sending

---

### Requirement: Activity Logging for CRM Events

The system MUST log email and calendar interactions as activities on the CRM entity for comprehensive activity tracking.

**Feature tier**: V1

#### Scenario: Email logged as activity

- GIVEN an email from "jan@devries.nl" is synced and linked to client "Jan de Vries"
- WHEN the `EmailLink` is created
- THEN an activity MUST be logged via `ActivityService` with type "email_received" or "email_sent"
- AND the activity MUST be visible in the Nextcloud Activity app feed for users watching that entity

#### Scenario: Calendar event logged as activity

- GIVEN a follow-up meeting is created for contact "Jan de Vries"
- WHEN the `CalendarLink` is created
- THEN an activity MUST be logged with type "meeting_scheduled"
- AND when the meeting date passes, an activity "meeting_completed" MUST be logged

#### Scenario: Activity feed aggregation

- GIVEN a user views the Pipelinq dashboard
- WHEN the "Recente activiteiten" widget loads
- THEN the widget MUST include email and calendar activities alongside other CRM activities (lead created, request updated, etc.)
- AND the activities MUST be chronologically sorted and type-filterable

---

### Requirement: Domain-to-Organization Mapping

The system MUST support configuring email domains to organizations for automatic email-to-organization matching.

**Feature tier**: V1

#### Scenario: Configure domain for organization

- GIVEN organization "Gemeente Utrecht" exists in Pipelinq
- WHEN an agent adds domain "gemeente-utrecht.nl" to the organization's profile
- THEN all future emails from any `@gemeente-utrecht.nl` address MUST be linked to the organization
- AND the domain MUST be stored in a `domains` array property on the client schema

#### Scenario: Multiple domains for one organization

- GIVEN organization "Acme Corp" has domains "acme.nl" and "acme-group.com"
- WHEN emails arrive from both domains
- THEN both MUST be matched to the Acme Corp organization

#### Scenario: Domain conflict detection

- GIVEN domain "gmail.com" would match thousands of unrelated contacts
- WHEN an admin attempts to add "gmail.com" as an organization domain
- THEN the system MUST display a warning: "Dit domein is te algemeen en zal veel onterechte koppelingen veroorzaken"
- AND the system MUST maintain a blocklist of common public email domains (gmail.com, outlook.com, hotmail.com, yahoo.com, etc.)

---

### Requirement: Enable email + calendar leaves on CRM detail pages

The app manifest MUST add `email` and `calendar` to the `linkedTypes` of the `client`, `contact`, `lead`, and `request` schemas so that the leaves' tabs and cards render on those detail pages. The system MUST NOT define pipelinq-local `emailLink` or `calendarLink` schemas.

#### Scenario: Email tab appears on client detail

- **GIVEN** the Nextcloud Mail app is installed and the `client` schema lists `email` in `linkedTypes`
- **WHEN** an agent opens a client detail page
- **THEN** the `email` leaf's `CnEmailTab` MUST render the client's linked emails
- **AND** no pipelinq-local email-timeline component is loaded

#### Scenario: Calendar card appears on lead detail

- **GIVEN** the Nextcloud Calendar app is installed and the `lead` schema lists `calendar` in `linkedTypes`
- **WHEN** an agent opens a lead detail page
- **THEN** the `calendar` leaf's `CnCalendarCard` MUST render the lead's linked events

#### Scenario: No pipelinq-local link schema is registered
@e2e exclude pure data rule: a register/schema invariant that no page renders

- **GIVEN** the pipelinq register file `lib/Settings/pipelinq_register.json`
- **WHEN** the register is imported
- **THEN** it MUST NOT contain an `emailLink` or `calendarLink` schema definition

---

### Requirement: CRM email-to-entity matching job

The system MUST run an `ITimedJob` (`EmailMatchJob`) every 5 minutes that resolves a Nextcloud Mail message's sender/recipient to a CRM entity and links the message to that entity **through the `email` leaf's link API** (`openregister_email_links`), not through a pipelinq-local table.

#### Scenario: New inbound email from known contact is linked via the leaf
@e2e exclude covered by EmailMatchServiceLinkTest::testLinksEachMatchedEntityThroughTheEmailLeaf (phpunit): a message from a known contact's address is linked to that contact through OpenRegister's EmailLinkService::linkEmail (the email leaf).

- **GIVEN** a contact exists with email address `contact@example.nl`
- **AND** sync is enabled for the Pipelinq mail account
- **WHEN** a new email arrives from `contact@example.nl`
- **THEN** within 5 minutes the message MUST be linked to that contact via the email leaf
- **AND** the link MUST be visible in the leaf's `CnEmailTab` on the contact detail page

#### Scenario: Duplicate email is not re-linked
@e2e exclude background job: runs from Nextcloud cron, not from a page; no browser surface

- **GIVEN** the email leaf already holds a link for message X on the matched entity
- **WHEN** the matching job runs again
- **THEN** no duplicate link is created

#### Scenario: Sync disabled for account
@e2e exclude covered by EmailMatchScenarioTest::testADisabledAccountLinksNothing (phpunit): with enabled false on the account the run returns 0 linked/0 scanned, never queries Mail and never asks for the email leaf.

- **GIVEN** the user has disabled sync for a mail account
- **WHEN** the `EmailMatchJob` runs
- **THEN** no email links are created from that account's messages

---

### Requirement: Email-to-contact matching rule

The `EmailMatchJob` MUST match sender/recipient addresses to `contact.email` and `client.email` fields in OpenRegister. This CRM matching rule is pipelinq-specific and stays in pipelinq.

#### Scenario: Match by exact email address
@e2e exclude covered by EmailMatchServiceTest::testMatchEmailToEntitiesReturnsExactMatch (phpunit): matchEmailToEntities returns the contact whose email equals the address (case-insensitive).

- **GIVEN** a contact exists with `email: "j.devries@gemeente-utrecht.nl"`
- **WHEN** an email is processed with sender `j.devries@gemeente-utrecht.nl`
- **THEN** the matcher MUST return that contact's entity reference

#### Scenario: No match returns empty
@e2e exclude covered by EmailMatchScenarioTest::testAnUnknownAddressMatchesAndLinksNothing (phpunit): matchEmailToEntities returns [] for an unknown address and matchAndLinkMessage links nothing for it.

- **GIVEN** no contact or client has email `unknown@example.nl`
- **WHEN** the matcher is called for `unknown@example.nl`
- **THEN** it MUST return an empty result and create no link

---

### Requirement: Domain-to-organization matching rule

When no exact email match is found, the matcher MUST attempt to match the sender's domain against client organizations — unless the domain is a public email provider.

#### Scenario: Corporate domain matched to organization
@e2e exclude covered by EmailMatchServiceTest::testMatchDomainToOrganizationReturnsOrg (phpunit): matchDomainToOrganization returns the organization client whose email is on the domain.

- **GIVEN** a client of type `organization` with email `info@bakker-installaties.nl` exists
- **AND** no individual contact has the address `p.bakker@bakker-installaties.nl`
- **WHEN** an email from `p.bakker@bakker-installaties.nl` is processed
- **THEN** the matcher MUST return the organization's entity reference

#### Scenario: Public domain is not matched
@e2e exclude covered by EmailMatchServiceTest::testMatchDomainToOrganizationSkipsPublicDomains (phpunit): gmail.com returns null even when an organization has an @gmail.com address.

- **GIVEN** an email from `iemand@gmail.com`
- **WHEN** the matcher evaluates `gmail.com`
- **THEN** it MUST treat the domain as public and skip domain matching

---

### Requirement: Follow-up events use the calendar leaf create flow

Creating a follow-up event from a lead, request, or client detail page MUST use the `calendar` leaf's inline create flow (`CnCalendarTab`). The system MUST NOT implement a pipelinq-local `createFollowUpEvent` or `calendarLink` write.

#### Scenario: Follow-up event created via the leaf

- **GIVEN** a lead detail page is open with a linked contact
- **WHEN** the agent uses the calendar leaf's "Add meeting" create flow
- **THEN** the VEVENT MUST be created and linked to the lead by the calendar leaf
- **AND** the new event MUST appear in the leaf's `CnCalendarCard` without a page reload

#### Scenario: Follow-up form pre-fills attendees from contact

- **GIVEN** a lead is linked to a contact with email `j.devries@gemeente-utrecht.nl`
- **WHEN** the calendar leaf's create form opens from that lead
- **THEN** the attendees field MUST be pre-filled with `j.devries@gemeente-utrecht.nl`

---

### Requirement: Per-user matching-job settings

Each Nextcloud user MUST be able to configure their own matching-job preferences (mail account to index, sync enabled toggle, excluded addresses) independently via the in-app settings modal. These settings govern the matching job only; link display/storage is owned by the email leaf.

#### Scenario: Settings saved per user
@e2e exclude covered by EmailMatchScenarioTest::testSettingsAreStoredPerUser (phpunit): each user's settings go to their own email_match_settings.<user> IAppConfig key, and re-saving bob leaves alice's settings unchanged.

- **GIVEN** two users have different mail account configurations
- **WHEN** each saves their sync settings
- **THEN** each user's settings MUST be stored independently in `IAppConfig`
- **AND** changing one user's settings MUST NOT affect the other

#### Scenario: Settings surfaced in user settings modal

- **GIVEN** a user opens the in-app settings modal (gear menu)
- **WHEN** the sync settings section is rendered
- **THEN** it MUST show: mail account selector, sync enabled toggle, excluded addresses field, last run status, and a "Sync now" button

---

### Requirement: Matching-job status display

The sync settings UI MUST display the last matching-job run timestamp, count of links created, and any error messages from the last run.

#### Scenario: Status shows last run time

- **GIVEN** a matching-job run completed successfully at 14:30
- **WHEN** the user views sync settings
- **THEN** the status MUST show "Last synced: [date] at 14:30" (formatted per user locale)

#### Scenario: Status shows error when run failed
@e2e exclude covered by EmailMatchJobTest::testContinuesOnPerUserFailure and EmailMatchServiceCoverageTest::testStatusReadBack (phpunit), and emailCalendarSettings.spec.js::shows the stored error of a failed run as the last error (vitest): a failed run stores the fixed message 'Match run failed' (no exception text, path or SQL), getStatus returns it as the error, and the settings section shows it under Last error.

- **GIVEN** the last run produced an error (e.g., mail account unreachable)
- **WHEN** the user views sync settings
- **THEN** the status MUST show an error indicator with the error message
- **AND** the error message MUST NOT expose internal paths, SQL, or stack traces (per ADR-005)

---

### Requirement: Automation trigger types

The `automation` entity MUST accept `email.received` and `calendar.event.start` as valid `trigger` values. This is pipelinq-specific automation wiring and stays in pipelinq.

#### Scenario: email.received automation triggers on new linked email

- **GIVEN** an `automation` with `trigger: email.received` and `isActive: true` exists
- **WHEN** the `EmailMatchJob` links a new inbound email to a client
- **THEN** the automation engine MUST evaluate trigger conditions against the linked entity
- **AND** execute configured actions if conditions match

#### Scenario: calendar.event.start automation triggers on event start

- **GIVEN** an `automation` with `trigger: calendar.event.start` exists
- **AND** a calendar-leaf-linked event has a `startDate` in the next evaluation window
- **WHEN** the automation engine processes the window
- **THEN** it MUST evaluate the trigger against the linked entity

---

### Requirement: Unit tests

Every new PHP service and controller MUST have PHPUnit tests with at least 3 test methods per class.

#### Scenario: Matcher tests cover matching logic
@e2e exclude covered by EmailMatchServiceTest::testMatchEmailToEntitiesReturnsExactMatch (phpunit): this and its siblings testMatchDomainToOrganizationReturnsOrg and testMatchDomainToOrganizationSkipsPublicDomains pass (exact match, domain match, public-domain skip).

- **GIVEN** `EmailMatchJobTest.php` (or the matcher service test) exists
- **WHEN** `composer test` runs
- **THEN** tests for exact-address match, domain match, and public-domain skip MUST pass

#### Scenario: Settings controller error paths tested
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser

- **GIVEN** the sync-settings controller test exists
- **THEN** tests MUST cover: 200 success, 401 unauthenticated, and 400 invalid input for each endpoint

---

### Requirement: Translation coverage

All user-visible strings in the sync-settings UI MUST have `en.json` and `nl.json` entries.

#### Scenario: No hardcoded strings in sync settings

- **GIVEN** the sync settings section is rendered
- **WHEN** the app language is set to Dutch (nl)
- **THEN** all labels, buttons, empty states, and error messages MUST display in Dutch
- **AND** no raw English string MUST appear in Dutch locale

### Requirement: Calendar leaf widget on ClientDetail

The ClientDetail manifest page SHALL render the calendar leaf's integration widget — `{ "type": "integration", "integrationId": "calendar" }`, the exact shape LeadDetail (`lead-calendar`) and ContactDetail (`contact-calendar`) already declare — so that a client's leaf-linked events are visible on the account hub. The widget SHALL be declared in `src/manifest.json` only; the system SHALL NOT add any pipelinq-local calendar component, store, or schema for it (the `client` schema already lists `calendar` in `linkedTypes`).

**Standards**: iCalendar (RFC 5545), Schema.org (`Event`)
**Feature tier**: V1 (widget parity across CRM hubs)

#### Scenario: Meetings widget appears on client detail

- **GIVEN** the Nextcloud Calendar app is installed and the `client` schema lists `calendar` in `linkedTypes`
- **WHEN** an agent opens a client detail page
- **THEN** a "Meetings" widget SHALL render the client's leaf-linked events through the calendar leaf
- **AND** creating a follow-up from that widget SHALL use the leaf's inline create flow, per the existing "Follow-up events use the calendar leaf create flow" requirement

#### Scenario: Calendar app absent degrades the widget, not the page

- **GIVEN** the Nextcloud Calendar app is not installed
- **WHEN** an agent opens a client detail page
- **THEN** the ClientDetail page SHALL render normally with the Meetings widget present
- **AND** the widget SHALL show its empty state ("No meetings"), because the calendar leaf reads Nextcloud's own CalDAV and answers without the Calendar app; only when the leaf answers 503 SHALL it read "Calendar is currently unavailable."
- **AND** no error SHALL be raised by pipelinq code

---

### Requirement: Follow-up reminders driven by the calendar leaf

The system SHALL remind assignees of upcoming follow-ups without performing any calendar I/O of its own. A `FollowUpReminderJob` (`TimedJob`) SHALL periodically (a) read upcoming leaf-linked events for open leads exclusively through the calendar leaf's read surface (`OCA\OpenRegister\Service\CalendarLinkService::getLinkedEvents` resolved via the DI container, or the leaf's `GET /api/objects/{register}/{schema}/{id}/events` shape) and dispatch a Nextcloud notification to the lead's `assignee` ahead of the event's `dtstart`, and (b) dispatch a notification to the assignee of an open `followUpTask` whose `deadline` falls due. Each reminder SHALL be dispatched at most once per event/task occurrence (recently-notified marker, mirroring `CallbackOverdueJob`). When the calendar leaf, the openregister app, or the configured register is unavailable, the job SHALL be a logged no-op — it SHALL NOT fall back to reading CalDAV, and it SHALL NOT write to any calendar. Calendar-native alarms (VALARM) are the leaf's capability (companion change `calendar-leaf-inbound`, openregister) and SHALL NOT be implemented in pipelinq.

**Standards**: iCalendar (RFC 5545 VALARM — leaf-side only), Schema.org (`ScheduleAction`)
**Feature tier**: V1 (follow-up reminders)

#### Scenario: Lead assignee is reminded before a linked meeting
@e2e exclude covered by FollowUpReminderJobTest::testTheLeadAssigneeIsRemindedOfALinkedMeeting (phpunit): the assignee gets a followup_event_upcoming notification naming the event and pointing at the lead; sibling testASecondRunDoesNotRemindAgain asserts no duplicate.

- **GIVEN** an open lead with `assignee` set and a leaf-linked event starting within the reminder window
- **WHEN** the `FollowUpReminderJob` runs
- **THEN** the assignee SHALL receive a Nextcloud notification naming the event and linking to the lead detail page
- **AND** a subsequent run within the window SHALL NOT dispatch a duplicate notification

#### Scenario: Follow-up task deadline reminder
@e2e exclude covered by FollowUpReminderJobTest::testAFollowUpTaskDueSoonIsRemindedOnceLinkedToItsLead (phpunit): an open followUpTask due in the window notifies its assigneeUserId exactly once over two runs.

- **GIVEN** an open task of type `followUpTask` with a `deadline` inside the reminder window and an assignee resolved from `assigneeUserId` or `assigneeGroupId`
- **WHEN** the `FollowUpReminderJob` runs
- **THEN** the assignee SHALL be notified once that the follow-up is due

#### Scenario: Leaf unavailable is a no-op, not a fallback
@e2e exclude pure data rule: a register/schema invariant that no page renders

- **GIVEN** the openregister app is disabled or the pipelinq `register` app-config is unset
- **WHEN** the `FollowUpReminderJob` runs
- **THEN** the job SHALL log and return without dispatching notifications
- **AND** it SHALL NOT open a CalDAV or database connection to calendar storage

---

### Requirement: Follow-up tasks attach to leads and contacts

The `task` schema SHALL gain optional `leadId` and `contactId` relation properties so that a follow-up task can be attached to the lead or contact it follows up, and task-typed follow-ups SHALL surface on the owning record's detail page through the existing FK-scoped related-collection mechanism. The addition SHALL be purely additive (no rename, no existing property touched, no data migration).

**Standards**: Schema.org (`PlanAction.object`)
**Feature tier**: V1 (follow-up reminders)

#### Scenario: Follow-up task created from a lead is linked to it
@e2e exclude covered in part by tests/Unit/BackgroundJob/FollowUpReminderJobTest.php::testAFollowUpTaskDueSoonIsRemindedOnceLinkedToItsLead (phpunit: a follow-up task due soon reminds its assignee once, and the reminder links to the task's lead when it has one, to the task otherwise). Not asserted: that the task appears in the lead's related tasks

- **GIVEN** an agent creates a `followUpTask` for a lead
- **WHEN** the task is saved with `leadId` set to that lead
- **THEN** the task SHALL appear in the lead's related tasks
- **AND** the reminder for that task SHALL deep-link to the lead

---

### Requirement: Leaf-linked events appear on the record timeline

The record timeline aggregation (`ActivityTimeline` on ClientDetail, and the per-entity feed at `GET /api/activity/{entityType}/{entityId}`) SHALL include the record's leaf-linked calendar events as appointment-typed entries, read live through the calendar leaf's read surface at aggregation time. Leaf events SHALL NOT be persisted, cached, or mirrored into any pipelinq store, and SHALL be deduplicated against entries the timeline already derives from other sources so the same appointment never appears twice. Past events SHALL render as completed activity; future events as scheduled activity.

**Standards**: Schema.org (`Event`, `interactionStatistic` ordering by date)
**Feature tier**: V1 (record timeline)

#### Scenario: Linked meeting shows on the client timeline

- **GIVEN** a client with a leaf-linked event
- **WHEN** an agent opens the client's Activity timeline
- **THEN** the event SHALL appear as an appointment entry in chronological position with its summary and start time
- **AND** the entry SHALL originate from the leaf read call, not from a pipelinq-stored copy

#### Scenario: Timeline degrades without the leaf
@e2e exclude covered by ActivityTimelineLeafEventsTest::testAFailingLeafIsOmitted (phpunit): a failing leaf read is left out and the timeline still answers with its other sources.

- **GIVEN** the openregister app is unavailable
- **WHEN** the timeline is requested
- **THEN** the timeline SHALL render its other sources normally and omit calendar entries without error

---

### Requirement: Inbound event-to-record backfill is consumed, not reimplemented

Pipelinq SHALL rely on the OpenRegister leaf for inbound event-to-record flow: events carrying `X-OPENREGISTER-*` properties that are created or modified on the Calendar-app side SHALL become visible on pipelinq's widgets and timeline solely through the leaf's link table (populated by `BackfillCalendarLinksJob` and the leaf's inbound listeners, per the companion change `calendar-leaf-inbound` in openregister). Pipelinq SHALL NOT scan CalDAV, SHALL NOT write link rows, and SHALL NOT register calendar event listeners of its own. Pipelinq's setup documentation SHALL document enabling the leaf's `backfill_calendar_links` app-config flag for instances upgrading with pre-existing tagged events.

**Standards**: iCalendar (RFC 5545), RFC 9253 (`LINK`)
**Feature tier**: V1 (inbound consumption)

#### Scenario: Event linked from the Calendar side appears in pipelinq

- **GIVEN** the companion leaf change is deployed and a VEVENT tagged with `X-OPENREGISTER-OBJECT` pointing at a lead exists in the user's calendar
- **WHEN** the leaf's backfill or inbound listener has processed the event
- **THEN** the event SHALL appear in the lead's Meetings widget and timeline with no pipelinq-side action

#### Scenario: No pipelinq-local inbound machinery
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser

- **GIVEN** the pipelinq codebase
- **WHEN** it is audited for calendar inbound handling
- **THEN** it SHALL contain no CalDAV client, no calendar event listener, and no calendar link writes outside the leaf's API

---

## Appendix

### Current Implementation Status

**NOT implemented.** No email or calendar sync functionality exists in the codebase.

- No integration with Nextcloud Mail app (`OCA\Mail`).
- No integration with Nextcloud Calendar app (`OCA\DAV`).
- No email-to-contact matching logic.
- No email sync configuration UI.
- No calendar event creation from Pipelinq.
- No follow-up/meeting scheduling from entity detail views.
- No domain-based organization matching (no `domains` property on client schema).
- No "Link to Pipelinq" action in Nextcloud Mail.
- No mail account selection or sync scope configuration.
- No sync frequency or conflict handling.
- The `ContactSyncService` exists for Nextcloud Contacts sync (address book sync) but is separate from email/calendar sync.
- The `ActivityService` exists for logging CRM activities and could be extended for email/calendar events.
- The `NotificationService` and `Notifier.php` exist for push notifications.
- The client schema has `email` and `contactsUid` properties but no `domains` array for domain-based matching.

### Competitor Comparison

- **Twenty**: Full email/calendar sync with Google, Microsoft, and generic providers. Three visibility levels (metadata only, subject, full). Auto-contact creation from interactions. Domain-based company linking. Sync speed ~400 msgs/min, 5-minute update cycle. No HTML signatures, attachments planned for H1 2026.
- **EspoCRM**: Email integration via IMAP/SMTP with auto-linking to contacts, accounts, and cases. Mass email campaigns. Email templates with merge fields. Group email accounts. Real-time email receiving via web hooks.
- **Krayin**: Built-in email client with IMAP and SendGrid webhook support. Email-to-lead/person linking. Threading via References header. Folder management (inbox, sent, drafts, trash). Attachments supported.
- **Pipelinq advantage**: Native Nextcloud Mail and Calendar integration eliminates the need for separate IMAP/SMTP configuration. Users already have their mail in Nextcloud Mail; Pipelinq adds CRM context on top. CalDAV integration provides standards-based calendar sync. No need to manage mail credentials in the CRM -- Nextcloud handles authentication.

### Standards & References
- Nextcloud Mail API -- `OCA\Mail\Service\MailManager` for accessing email accounts and messages
- Nextcloud Calendar/DAV API -- `OCA\DAV\CalDAV\CalDavBackend` for calendar event creation
- CalDAV (RFC 4791) -- calendar protocol used by Nextcloud Calendar
- iCalendar (RFC 5545) -- event format for calendar entries
- IMAP (RFC 3501) -- email retrieval protocol
- vCard RFC 6350 -- for contact matching via email addresses
- GDPR/AVG -- privacy considerations for email content indexing and storage

### Specificity Assessment
- The spec covers the full sync lifecycle: automatic matching, manual linking, calendar bidirectional sync, privacy controls, and configuration.
- **NOT fully implementable as-is** due to Nextcloud Mail API dependencies:
- **Resolved design decisions:**
  - Sync mechanism: **Nextcloud `ITimedJob` background job** running every 5 minutes, querying Nextcloud Mail's database for new messages matching CRM contacts.
  - Email content storage: Pipelinq stores **metadata only** in `EmailLink` objects (subject, sender, date, direction). Full email body is accessed on-demand from Nextcloud Mail.
  - Calendar sync: Uses **`CalDavBackend`** for creating/reading events. Events are created in a dedicated "Pipelinq" calendar (auto-created per user).
  - "Link to Pipelinq" in Mail: Implemented as a **Nextcloud Mail integration** via the Mail app's action menu extension point (if available) or as a separate browser action.
- **Significant risks:**
  - Nextcloud Mail's internal API is not stable for third-party integration. The `MailManager` service may change between Mail app versions.
  - Deep calendar integration requires understanding CalDAV internals and proper iCalendar event generation.
  - Initial sync of large mailboxes needs careful batching to avoid memory/timeout issues.
- **Open questions:**
  - Does Nextcloud Mail expose events (hooks) for new email arrival? If not, polling the Mail database is required. Recommendation: poll `oc_mail_messages` table via `ITimedJob`.
  - Should calendar sync use a dedicated "Pipelinq" calendar or the user's default? Recommendation: dedicated calendar named "Pipelinq" for clarity.
  - How should email thread tracking work across multiple contacts (CC'd contacts, forwarded emails)? Recommendation: create `EmailLink` per matching contact, use thread ID grouping.
