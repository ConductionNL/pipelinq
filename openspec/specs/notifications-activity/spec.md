---
status: done
---

# Notifications & Activity Stream Specification

## Purpose

Deliver real-time notifications and a team-visible activity timeline for CRM events so users stay informed about leads, requests, and collaboration actions. This spec covers the notification dispatch logic, activity stream integration, per-category user preferences, notification rendering, and CRM-specific event types including SLA breach warnings, deal won celebrations, and quote lifecycle events.

**Feature tier:** V1 (core notifications), Enterprise (SLA, advanced events)

**Competitor context:** EspoCRM provides granular notification settings per entity type with in-app, email, and webhook channels. Krayin CRM uses Laravel events for notification dispatch with configurable workflows. Twenty CRM has basic in-app notifications without per-category settings. This spec positions Pipelinq to leverage Nextcloud's mature notification and activity infrastructure (OCP APIs) while adding CRM-specific event intelligence.

---

## Requirements

### Requirement: CRM Notifications [V1]

Users MUST receive Nextcloud notifications when CRM actions directly affect them. Notifications are dispatched via `NotificationService.php` using Nextcloud's `OCP\Notification\IManager`.

#### Scenario: Lead assignment notification
@e2e exclude covered by NotificationServiceTest::testNotifyAssignmentSendsForLead (phpunit): a lead assignment notifies the new assignee once with subject lead_assigned; NotifierSubjectGoldenTest::testGolden (phpunit) pins the text 'Lead assigned: {title}' and the #/leads/{id} link.
- GIVEN a user assigns a lead to another user
- WHEN the lead is saved with a new assignee
- THEN the new assignee MUST receive a notification with subject "Lead assigned: {title}"
- AND the notification MUST link to the lead detail view (via `#/leads/{objectId}` deep link)
- AND if the previous assignee is different, no notification is sent to them (only the new assignee is notified)

#### Scenario: Ticket assignment notification
@e2e exclude covered by NotificationServiceTest::testNotifyAssignmentSendsForTicket (phpunit): a ticket assignment notifies the new assignee once with subject ticket_assigned; ObjectEventListenerTicketTest (phpunit) runs a created, a reassigned and a status-changed ticket through the listener, handler, dispatcher and services; NotifierSubjectGoldenTest::testGolden (phpunit) pins the text 'Ticket assigned: {title}'; NotifierAssignmentMessageTest::testTheLinkOpensTheDetailViewOfTheEntityType pins the #/tickets/{id} link.
- GIVEN a user creates a ticket for another user, or assigns a ticket to another user
- WHEN the ticket is saved with a new assignee
- THEN the new assignee MUST receive a notification with subject "Ticket assigned: {title}"
- AND the notification MUST link to the ticket detail view
- AND a status change of the ticket MUST notify its assignee with subject `ticket_status_changed`, linking to the ticket
- AND a ticket written by a quiet run (`isQuiet()`) MUST notify nobody
- AND notifications stored earlier with the `request_*` subjects MUST still render

#### Scenario: Note added notification
@e2e exclude covered by NotificationServiceTest::testNotifyNoteAddedNotifiesTheAssigneeAboutTheEntity (phpunit): the assignee gets one note_added notification on the entity carrying its type and title; testNotifyNoteAddedSkipsSelf asserts the author is not notified, and NotifierSubjectGoldenTest renders it as 'New note on lead: Acme'.
- GIVEN a user adds a note to an entity (lead, request, client, contact)
- WHEN the note is created via `NotesController`
- THEN the entity's assignee MUST receive a notification (if different from note author)
- AND the notification subject MUST be "New note on {entityType}: {title}"

#### Scenario: Stage change notification
@e2e exclude covered by NotificationServiceTest::testNotifyStageChangeNotifiesTheAssigneeWithTheNewStage (phpunit): the assignee gets one lead_stage_changed notification carrying the new stage; testNotifyStageChangeSkipsSelf asserts the user making the change is not notified, and NotifierSubjectGoldenTest renders 'Lead Acme moved to Proposal'.
- GIVEN a lead's pipeline stage changes (detected by `ObjectEventHandlerService`)
- WHEN the lead is saved with a new stage value
- THEN the lead's assignee MUST receive a notification (if different from the user making the change)
- AND the notification subject MUST include the new stage name

#### Scenario: Self-action does not notify
@e2e exclude covered by NotificationServiceTest::testNotifyAssignmentSkipsSelfAssignment (phpunit): author equal to assignee creates no notification (same for stage change, status change and note added in the sibling skip-self tests).
- GIVEN a user performs an action on their own item (self-assign, add own note, change own lead's stage)
- THEN NO notification MUST be sent to that user
- AND this is enforced by the `if ($author === $assigneeUserId) return;` check in `NotificationService`

#### Scenario: Notification links to correct view
@e2e exclude covered by NotifierAssignmentMessageTest::testTheLinkOpensTheDetailViewOfTheEntityType (phpunit): lead, request, client and contact notifications link to #/{type}s/{id}.
- GIVEN a notification is received for any CRM event
- WHEN the user clicks the notification in the notification center
- THEN they MUST be navigated to the relevant detail view in Pipelinq
- AND the deep link MUST use the format `#/{objectType}s/{objectId}`

---

### Requirement: CRM Activity Stream [V1]

All significant CRM actions MUST be published to the Nextcloud Activity stream via `ActivityService.php`.

#### Scenario: Lead lifecycle activities
@e2e exclude covered by ActivityServiceTest::testLifecycleEventsUseTheirCategoryAndAuthor (phpunit): lead created, assigned and stage-changed events are published via IManager::publish with the acting user as author, the lead title and the pipelinq_assignment or pipelinq_stage_status category; the stream itself is Nextcloud's Activity app
- GIVEN a lead is created, assigned, or has its stage changed
- THEN an activity event MUST be published via `activityManager->publish()`
- AND the event MUST appear in the Activity stream of the affected user
- AND the event MUST show the author, action, and lead title
- AND the event type MUST use the appropriate category: `pipelinq_assignment` or `pipelinq_stage_status`

#### Scenario: Request lifecycle activities
@e2e exclude covered by ActivityServiceTest::testLifecycleEventsUseTheirCategoryAndAuthor (phpunit): request created and status-changed events are published, the status change under pipelinq_stage_status; the stream itself is Nextcloud's Activity app
- GIVEN a request is created or has its status changed
- THEN an activity event MUST be published
- AND the event MUST appear in the Activity stream of the affected user
- AND request status changes MUST use the `pipelinq_stage_status` type

#### Scenario: Note activity
@e2e exclude covered by ActivityServiceTest::testLifecycleEventsUseTheirCategoryAndAuthor (phpunit): a note publishes note_added under pipelinq_notes with the acting user as author and the entity's title
- GIVEN a note is added to any entity
- THEN an activity event MUST be published with type `pipelinq_notes`
- AND the activity MUST show who added the note and on which entity

#### Scenario: Activity filtering
@e2e exclude covered by FilterBehaviourTest::testOnlyPipelinqTypesPassWhateverIsAsked (phpunit): the filter passes exactly pipelinq_assignment, pipelinq_stage_status, pipelinq_notes, pipelinq_deals and pipelinq_quotes whatever types are asked for, and allows only the pipelinq app.
- GIVEN a user views the Activity app
- WHEN they filter by "Pipelinq" using the `Filter.php` implementation
- THEN only CRM-related activities MUST be shown
- AND all five types (assignment, stage_status, notes, deals, quotes) MUST be included, the same five the Activity settings declare

#### Scenario: Activity user settings
@e2e exclude covered by ActivitySettingsGoldenTest::testEveryValue (phpunit): each Pipelinq setting class reports canChangeStream and canChangeMail true, so both the stream and the email toggle are offered.
- GIVEN a user opens Activity settings
- THEN they MUST be able to toggle Pipelinq activities on/off for the stream
- AND they MUST be able to toggle Pipelinq activities on/off for email notifications
- AND this is provided by the three Setting classes in `lib/Activity/Setting/`

---

### Requirement: Per-Category Notification Preferences [V1]

Users MUST be able to configure which types of CRM notifications they receive via Nextcloud's standard user settings. This is implemented via Activity settings and the `SUBJECT_SETTING_MAP` in `NotificationService`.

#### Scenario: Granular activity settings
@e2e exclude covered by ActivitySettingsGoldenTest::testEveryValue (phpunit): assignments, stage and status changes, and notes each have their own setting class (pipelinq_assignment, pipelinq_stage_status, pipelinq_notes) with their own name and independent stream and mail toggles.
- GIVEN a user opens Settings > Activity
- THEN they MUST see separate toggles for each Pipelinq notification category:
  - "Lead & request assignments" (via `AssignmentSetting.php`)
  - "Pipeline stage & status changes" (via `StageStatusSetting.php`)
  - "Notes & comments" (via `NoteSetting.php`)
- AND each category MUST have independent stream and email toggles
- AND all settings MUST be grouped under "Pipelinq" in the Activity settings UI

#### Scenario: Disabled category suppresses notifications
- GIVEN a user has disabled "Lead & request assignments" in their Activity settings
- WHEN a lead is assigned to them
- THEN they MUST NOT receive a notification for the assignment
- AND the `NotificationService.send()` method MUST check the user's `notify_assignments` config key
- BUT the activity event MUST still be published (visible if they re-enable)
@e2e exclude covered by NotificationServiceTest::testSwitchedOffAssignmentsAreReadFromNotifyAssignments and testNotificationSuppressedByUserSetting, with ObjectEventDispatcherTest::testDispatchStatusChange for the activity side (phpunit): a user who switched off assignment notifications is looked up under notify_assignments and gets no notification for a lead or request, while the dispatcher publishes the activity event independently of the notification preference

#### Scenario: Default notification settings
@e2e exclude covered by NotificationServiceTest::testAUserWhoNeverChangedSettingsIsNotifiedByDefault (phpunit): a user with no stored value gets the default 'true' from the service and is notified; the stream-on defaults are pinned by ActivitySettingsGoldenTest::testEveryValue. The email-off default holds for assignments, stages and notes but the deal setting defaults mail on, so that part of the scenario is not asserted.
- GIVEN a new user has not changed any Activity settings
- THEN all Pipelinq notification categories MUST be enabled for the activity stream by default
- AND all Pipelinq notification categories MUST be disabled for email by default
- AND the `config->getUserValue()` default MUST be 'true' for in-app notifications

---

### Requirement: Notification Rendering [V1]

Notifications MUST be properly localized and formatted for display in the Nextcloud notification center.

#### Scenario: Localized notification text
@e2e exclude covered by NotifierRecipientLanguageTest::testALeadAssignmentReadsInTheRecipientsDutch (phpunit): the notifier resolves the recipient's language and the lead assignment reads in Dutch.
- GIVEN a user's language is set to Dutch (nl)
- WHEN they receive a Pipelinq notification
- THEN the notification text MUST be in Dutch
- AND this is handled by `Notifier.php` using `$this->l10nFactory->get(Application::APP_ID, $languageCode)`

#### Scenario: Rich notification subject
@e2e exclude covered by NotifierSubjectGoldenTest::testGolden (phpunit): each entity subject sets a rich subject with the title as a highlight parameter.
- GIVEN a notification references a lead or request
- WHEN displayed in the notification center
- THEN the entity title MUST be shown as a rich parameter (bold/linked text)
- AND the rich parameter MUST use the `highlight` type for visual emphasis

#### Scenario: Notification icon
@e2e exclude covered by NotifierSubjectGoldenTest::testGolden (phpunit): every rendered notification sets the app-dark.svg icon URL.
- GIVEN any Pipelinq notification
- WHEN displayed in the notification center
- THEN the Pipelinq app icon MUST be shown (via `IURLGenerator::imagePath` for `app-dark.svg`)

#### Scenario: Notification subject formatting
@e2e exclude covered by NotifierSubjectGoldenTest::testGolden (phpunit): each subject renders its title and context text, and an unknown subject throws UnknownNotificationException.
- GIVEN the notification subjects `lead_assigned`, `request_assigned`, `ticket_assigned`, `lead_stage_changed`, `request_status_changed`, `ticket_status_changed`, `note_added`
- WHEN each is rendered by the `Notifier`
- THEN each MUST produce human-readable text including the entity title and relevant context (stage name, author name)
- AND unknown subjects MUST throw `UnknownNotificationException`

---

### Requirement: Deal Won Notification [V1]

The system MUST send celebratory notifications when leads reach the "Won" stage.

#### Scenario: Deal won notification to team
@e2e exclude covered by NotificationServiceTest::testNotifyDealWonNotifiesTheAssigneeWithTitleAndValue (phpunit): the assignee gets one lead_won notification with title and 'EUR 50.000', which NotifierSubjectGoldenTest renders as 'Deal won: {title} (EUR {value})'; notifying pipeline team members is a SHOULD and is not covered.
- GIVEN a lead with value EUR 50,000 is moved to the "Won" stage
- WHEN the stage change is detected
- THEN the lead's assignee MUST receive a notification: "Deal won: {title} (EUR 50.000)"
- AND if the pipeline has team members configured, they SHOULD also be notified

#### Scenario: Deal won activity event
@e2e exclude covered by ActivityServiceTest::testPublishDealWon (phpunit): a won lead publishes subject lead_won with the deal value in its parameters
- GIVEN a lead is won
- WHEN the activity event is published
- THEN the activity MUST use a distinct subject type `lead_won` for filtering
- AND the activity text MUST include the deal value

#### Scenario: Deal lost notification
@e2e exclude covered by ObjectEventDispatcherTest::testDispatchDealLost, NotificationServiceTest::testNotifyDealLostSendsNotification and NotifierSubjectGoldenTest::testGolden (phpunit): a lead moved to lost sends a `lead_lost` notice through sendNotification, which notifies the assignee (setUser user2) with subject lead_lost and the lead's title, and the Notifier renders it as 'Deal lost: Acme'
- GIVEN a lead is moved to the "Lost" stage
- WHEN the stage change is detected
- THEN the lead's assignee MUST receive a notification: "Deal lost: {title}"
- AND a reason field SHOULD be prompted before the transition completes

---

### Requirement: SLA Breach Warning Notifications [Enterprise]

The system MUST send proactive notifications when items approach or breach service level thresholds.

#### Scenario: Lead approaching stale threshold
@e2e exclude no test asserts this yet: no job or text in the app warns the assignee that a lead is becoming stale; the stale flag is only drawn on the board and the list (see pipeline-insights)
- GIVEN a lead has not been modified for 12 days (stale threshold is 14 days)
- WHEN the system performs a periodic check (via cron background job or on dashboard load)
- THEN the lead's assignee MUST receive a warning notification: "Lead {title} is becoming stale (12 days without activity)"
- AND the notification MUST link to the lead detail view

#### Scenario: Request SLA breach
@e2e exclude no test asserts this yet: SlaDeadlineSweepGoldenTest::testTheSweepMatchesTheGolden (phpunit) checks the scheduled sweep that escalates SLA deadline crossings, but no test or text covers a warning five days before a 30-day threshold on `requestedAt`, nor the "approaches SLA deadline (5 days remaining)" wording
- GIVEN a request with `requestedAt` 25 days ago and the 30-day SLA threshold
- WHEN the system checks for upcoming SLA breaches (at 25 days, 5 days before breach)
- THEN the request's assignee MUST receive a warning: "Request {title} approaches SLA deadline (5 days remaining)"

#### Scenario: Overdue escalation
@e2e exclude no test asserts this yet: no test covers an escalation to the assignee and a manager seven days after a lead became overdue, or a high-priority flag on it
- GIVEN a lead is overdue (past expectedCloseDate) and has not been acted on for 7 additional days
- WHEN the escalation check runs
- THEN the lead's assignee AND their manager (if configured) SHOULD receive an escalation notification
- AND the notification MUST be flagged as high priority

#### Scenario: SLA notification deduplication
@e2e exclude no test asserts this yet: no test covers a stale warning that is not repeated on the next check, or a last-warning timestamp on the object
- GIVEN a stale warning was sent for a lead 2 days ago
- WHEN the periodic check runs again
- THEN the system MUST NOT send another warning for the same lead unless the threshold escalates (e.g., from "approaching" to "breached")
- AND deduplication SHOULD use a notification tracking mechanism (e.g., last warning timestamp on the object)

---

### Requirement: Activity Timeline Component [V1]

The system MUST provide an in-app activity timeline component for entity detail views.

#### Scenario: Activity timeline on lead detail
@e2e exclude no test asserts this yet: the only timeline tested is the client's (tests/vitest/clientActivityCard.spec.js); no test covers an activity timeline on the lead detail sidebar
- GIVEN a lead with multiple activities (created, assigned, stage changed, note added)
- WHEN the user views the lead detail sidebar
- THEN an activity timeline MUST be displayed showing all events in reverse chronological order
- AND each event MUST show: timestamp, user avatar, action description

#### Scenario: Activity timeline on client detail
@e2e exclude covered in part by tests/vitest/clientActivityCard.spec.js 'reads the merged timeline, newest first, as feed rows with the author by name' (vitest): the client's activity card reads the merged timeline from `/api/timeline` for the client, newest first, as feed rows with the author by name. Not asserted: that the timeline can be filtered by entity type
- GIVEN a client with linked leads and requests
- WHEN the user views the client detail
- THEN the activity timeline SHOULD aggregate activities from all linked entities
- AND the timeline MUST be filterable by entity type

#### Scenario: Recent Activities dashboard widget
@e2e exclude covered in part by tests/vitest/recentActivitiesTimeAgo.spec.js 'humanises the time since a change by its largest unit under a week' and 'opens a lead on the leads route and anything else on the tickets route' (vitest), and tests/vitest/myWorkRecentActivity.spec.js 'shows the kind, the title, how long ago, who and what changed, and opens the item' (vitest): an entry shows its kind, title and relative time, and opens the lead or the ticket. The widget reads leads and tickets only, not clients or contacts. Not asserted: the action icon
- GIVEN the existing `RecentActivitiesWidget` component
- WHEN the dashboard is loaded
- THEN the widget MUST show the most recent CRM activities across all entities
- AND each entry MUST show: action icon, entity type badge, title, and relative timestamp
- AND clicking an entry MUST navigate to the relevant entity detail view

#### Scenario: Activity pagination
@e2e exclude no test asserts this yet: the Recent Activities widget asks for the latest 10 leads and 10 tickets and has no Load more button, so the 20 events and the older-events fetch of this scenario are not built
- GIVEN an entity with more than 20 activity events
- WHEN the timeline is displayed
- THEN only the most recent 20 events MUST be loaded initially
- AND a "Load more" button MUST be available to fetch older events

---

### Requirement: Email Notification Integration [V1]

The system MUST integrate with Nextcloud's email notification system for CRM events.

#### Scenario: Email notification for assignments
@e2e exclude covered in part by tests/Unit/Activity/Setting/PipelinqActivitySettingTest.php::testStreamIsOnByDefaultAndMailIsOffButChangeable (phpunit): the Pipelinq activity settings offer mail, off by default and changeable by the user. The mail itself is sent by Nextcloud's Activity app. Not asserted: the subject line, entity title, link and author in the mail
- GIVEN a user has enabled email notifications for "Lead & request assignments" in Activity settings
- WHEN a lead is assigned to them
- THEN an email notification MUST be sent via Nextcloud's standard email mechanism
- AND the email MUST include: subject line, entity title, link to the entity, author name

#### Scenario: Email digest for CRM activities
@e2e exclude covered in part by ProviderSubjectGoldenTest (phpunit, tests/Unit/Activity): the activity provider renders each CRM event's text through `ProviderSubjectHandler`, which is what a digest shows. Not asserted: the digest mail itself, which Nextcloud's Activity app builds
- GIVEN a user has enabled the Nextcloud Activity email digest
- THEN CRM activities MUST be included in the periodic email digest
- AND each CRM event MUST be rendered with the appropriate text from `ProviderSubjectHandler`

#### Scenario: Email notification opt-out
@e2e exclude covered in part by tests/Unit/Activity/Setting/PipelinqActivitySettingTest.php::testStreamIsOnByDefaultAndMailIsOffButChangeable (phpunit): mail is a per-user setting that the user can switch. Not asserted: that no mail goes out when it is off, or that in-app notifications keep working independently
- GIVEN a user has disabled email notifications for all Pipelinq categories
- WHEN CRM events occur
- THEN no email notifications MUST be sent for Pipelinq events
- AND in-app notifications MUST still function independently

---

### Requirement: Webhook and Integration Notifications [Enterprise]

The system MUST support external notification channels for CRM events via n8n workflows.

#### Scenario: Webhook on deal won
@e2e exclude covered in part by ActivityServiceTest::testPublishDealWon (phpunit): winning a deal publishes a `lead_won` activity event with the lead title and value. Not asserted: an n8n workflow receiving it, or the client, assignee and timestamp in a webhook payload
- GIVEN an n8n workflow is configured to listen for "lead_won" events
- WHEN a deal is won
- THEN the event MUST be available for n8n to process
- AND the webhook payload MUST include: lead title, value, client, assignee, timestamp

#### Scenario: Slack/Teams notification via n8n
@e2e exclude no test asserts this yet: no test covers an n8n workflow triggered by the OpenRegister object update on a lead assignment, or the parameters it receives
- GIVEN an n8n workflow is configured to send Slack messages on lead assignment
- WHEN a lead is assigned
- THEN the n8n workflow MUST be triggerable by the OpenRegister object update event
- AND the workflow MUST have access to the notification parameters (title, assignee, author)

#### Scenario: Custom notification rules
@e2e exclude no test asserts this yet: no test covers an admin-built n8n rule for leads above EUR 100,000 or its delivery through a channel
- GIVEN an admin wants to notify a specific user when any lead exceeds EUR 100,000
- WHEN the admin creates an n8n workflow with this condition
- THEN the workflow MUST fire on lead creation/update events
- AND the notification MUST be delivered through the configured channel (Nextcloud notification, email, Slack, etc.)

---

### Requirement: Notification Analytics [Enterprise]

The system MUST track notification effectiveness metrics.

#### Scenario: Notification read rate
@e2e exclude no test asserts this yet: no test or code tracks how many notifications are read against dismissed
- GIVEN notifications are sent for CRM events
- THEN the system SHOULD track how many notifications are read vs dismissed
- AND the data SHOULD be available for admin review

#### Scenario: Response time tracking
@e2e exclude timing property: a response-time budget a page test cannot measure reliably
- GIVEN a notification is sent for a lead assignment
- WHEN the assignee first opens the lead after receiving the notification
- THEN the system SHOULD record the response time
- AND average response times SHOULD be available in the analytics view

#### Scenario: Notification volume monitoring
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser
- GIVEN the Prometheus metrics endpoint at `lib/Controller/MetricsController.php`
- THEN CRM notification counts SHOULD be exposed as metrics
- AND the metrics SHOULD be broken down by: subject type, delivery channel, and outcome (sent, suppressed by user settings)

---

### Requirement: Batch and Rate Limiting [V1]

The system MUST handle notification volume gracefully to prevent notification fatigue.

#### Scenario: Rapid successive changes
@e2e exclude no test asserts this yet: NotificationService has no batching or suppression, and NotificationServiceTest::testNotifyStageChangeNotifiesTheAssigneeWithTheNewStage (phpunit) shows each stage change notifies on its own
- GIVEN a user changes a lead's stage 3 times in 60 seconds (Prospect -> Qualified -> Proposal)
- WHEN notifications are dispatched
- THEN only the most recent stage change notification SHOULD be sent to the assignee
- AND intermediate notifications SHOULD be suppressed or batched

#### Scenario: Bulk operation notifications
@e2e exclude no test asserts this yet: NotificationService sends one notification per assignment (NotificationServiceTest::testNotifyAssignmentSendsForLead, phpunit) and has no "{count} leads assigned to you" summary
- GIVEN an admin reassigns 20 leads to a new user in a bulk operation
- WHEN notifications are dispatched
- THEN the system SHOULD batch the notifications into a single summary: "{count} leads assigned to you"
- AND the notification MUST link to a filtered lead list showing the newly assigned items

#### Scenario: Rate limiting per user
@e2e exclude no test asserts this yet: NotificationService has no hourly limit or batch mode, so the "You have {count} new Pipelinq updates" summary is not built
- GIVEN a user would receive more than 50 Pipelinq notifications in a single hour
- THEN the system SHOULD switch to batch mode for that user
- AND a summary notification SHOULD be sent: "You have {count} new Pipelinq updates"

---

### Requirement: Activity and notification dispatch — documented operations

The activity publishing and notification delivery implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `publishDealLost`, `sendNotification`; a deal won or lost goes out through `sendNotification` with the subject `lead_won` or `lead_lost`). Each listed method realises an observable part of activity publishing and notification delivery and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available for activity and notification dispatch

- GIVEN the backend service/controller is loaded
- WHEN a caller invokes one of the documented operations for activity publishing and notification delivery
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Activity and notification dispatch — results derived from current CRM state

Operations for activity publishing and notification delivery MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state for activity and notification dispatch

- GIVEN CRM data backing activity publishing and notification delivery
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Activity and notification dispatch — defensive handling of absent or invalid input

Operations for activity publishing and notification delivery MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow for activity and notification dispatch

- GIVEN an operation for activity publishing and notification delivery is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: Domain event dispatch — documented operations

The object lifecycle event dispatch and deep-link registration implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `handle`, `handle`, `dispatchAssigneeChange`, `dispatchCreated`, `dispatchDealLost`, `dispatchDealWon`). Each listed method realises an observable part of object lifecycle event dispatch and deep-link registration and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available for domain event dispatch
@e2e exclude covered by ObjectEventDispatcherLiveStateTest::testEveryDocumentedOperationExecutes (phpunit): dispatchCreated, dispatchAssigneeChange, dispatchDealWon and dispatchDealLost each run and publish their activity entry

- GIVEN the backend service/controller is loaded
- WHEN a caller invokes one of the documented operations for object lifecycle event dispatch and deep-link registration
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Domain event dispatch — results derived from current CRM state

Operations for object lifecycle event dispatch and deep-link registration MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state for domain event dispatch
@e2e exclude covered by ObjectEventDispatcherLiveStateTest::testAssigneeChangeFollowsTheGivenAssigneeAndObject, testDealWonNotificationCarriesTheDealData and testDealLostNotifiesOnlyWhenThereIsAnAssignee (phpunit): the notification's recipient, object and parameters follow the data each call is given, and a lost deal with no assignee notifies nobody

- GIVEN CRM data backing object lifecycle event dispatch and deep-link registration
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Domain event dispatch — defensive handling of absent or invalid input

Operations for object lifecycle event dispatch and deep-link registration MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow for domain event dispatch
@e2e exclude covered by ObjectEventHandlerMissingInputTest::testCreatedWithoutTitleOrAssigneeUsesEmptyDefaults (phpunit)

- GIVEN an operation for object lifecycle event dispatch and deep-link registration is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: Notification dispatch declarative/imperative split — migration decision of record

The system MUST express every CRM notification whose trigger, recipient, and
channel are representable by OpenRegister's `x-openregister-notifications` engine
as a declarative rule on the schema register, and MUST retain an imperative
dispatcher ONLY where the notification encodes a behaviour the OR
`AnnotationNotificationDispatcher` cannot express. The set of OR-non-expressible
behaviours that justify a retained imperative dispatcher is: per-recipient
actor-suppression (notify everyone except the user who made the change),
leaf-app per-category user opt-out, in-call object mutation, app-defined immutable
audit-ledger recording used as the dispatch idempotency guard, and rich
transactional email templates beyond the OR `email` channel's subject-as-body.

**Feature tier**: V1

#### Scenario: Representable notifications are declarative
@e2e exclude covered by RepresentableNotificationsDeclarativeTest::testCreateAndTransitionNotificationsAreRegisterRules and NotificationDeclarationSplitTest::testRepresentableNotificationsAreDeclared (phpunit): the merged register declares group and assignee-field recipients for create and transition triggers as x-openregister-notifications rules, and NotificationService has no public dispatcher beyond the recorded imperative set

- GIVEN a CRM notification whose trigger is object create / lifecycle transition and whose recipients are a group, an assignee field, or the object ACL
- WHEN the notification is authored
- THEN it MUST be declared as an `x-openregister-notifications` rule in `lib/Settings/pipelinq_register.json` (or a `register.d/*.json` fragment)
- AND no imperative `NotificationService` method MUST be added for it

#### Scenario: Assignee / stage / status notifications stay imperative
@e2e exclude in-process event listener: fires inside a PHP request with no screen of its own

- GIVEN the directed "to you" notifications dispatched by `ObjectEventHandlerService` via `NotificationService`
- WHEN evaluated against the OR notification contract
- THEN they MUST remain imperative because OR cannot express the codified self-action suppression (`if author === assignee return`) nor the per-category user opt-out (`SUBJECT_SETTING_MAP`)
- AND moving them MUST NOT be done, since it would notify the actor, ignore opt-outs, and double-fire against the dormant lifecycle `transition` rules

#### Scenario: AVG deadline notifications stay imperative

- GIVEN the 7-day reminder, <72h escalation, and breach notifications in `Avg\DeadlineTrackerService` / `Avg\AvgNotificationService`
- WHEN evaluated against the OR scheduled-notification contract
- THEN they MUST remain imperative because the breach mutates the object (`termijnOverschreden`, `fgGeinformeerd`) and every milestone records an immutable `TermijnEvent` audit row that also serves as the dispatch idempotency guard
- AND the staged legal escalation chain MUST NOT be split into independent OR scheduled rules

#### Scenario: 24-hour booking reminder stays imperative
@e2e exclude covered in part by tests/Unit/Service/AppointmentReminderStampTest.php::testAnAcceptedReminderStampsTheBooking (phpunit): the reminder leaves through the mailer alone, and only an accepted one writes reminderSentAt back, which is the dedupe; the absence of an in-app or push leg is not asserted

- GIVEN the `ReminderDispatchJob` 24-hour booking reminder dispatched via `AppointmentEmailService::sendReminder`
- WHEN evaluated against the OR notification contract
- THEN it MUST remain imperative because it is an email-only rich transactional template with a `reminderSentAt` write-back dedupe and carries no in-app/push leg to extract

#### Scenario: Retained dispatchers are documented, not un-triaged

- GIVEN the `notification-dialect` gate-18 advisory WARN on imperative dispatch sites
- WHEN the gate runs against pipelinq
- THEN gate-18 MUST be PASS (no legacy notification dialect tokens)
- AND each WARN site (`NotificationService`, `Avg\AvgNotificationService`, `Notifier.php`) MUST carry a `@spec` pointer to this change documenting the OR-non-expressible behaviour that retains it, so the WARN is a reviewed retention rather than un-triaged debt

### Requirement: Each object type publishes its own created activity
Pipelinq MUST publish a created activity only for the object types that have one: a lead publishes `lead_created` and a ticket publishes `ticket_created`, each carrying the object's own name. Any other object type, a contact among them, MUST NOT publish a pipelinq created activity. A contact's name MUST be read from its `name` field.

#### Scenario: A contact is created
@e2e exclude The activity is rendered by Nextcloud's Activity app, not a pipelinq page. Asserted in tests/Unit/Service/ObjectEventHandlerServiceTest.php (testCreatedActivityThroughRealServices, through the real handler, dispatcher and ActivityService) and tests/Unit/Service/ActivityServiceTest.php (testPublishCreatedForContactPublishesNothing).
- **GIVEN** a user adds a contact person to a client
- **WHEN** the contact is saved
- **THEN** pipelinq MUST NOT publish a "Lead created" activity
- **AND** the only created activity for it MUST be the one OpenRegister writes, which names the contact

#### Scenario: A lead is created
@e2e exclude covered by ActivityServiceTest::testLifecycleEventsUseTheirCategoryAndAuthor (phpunit): creating the lead 'Tender' publishes lead_created with the title 'Tender'
- **GIVEN** a user creates a lead titled "Tender"
- **WHEN** the lead is saved
- **THEN** pipelinq MUST publish `lead_created` with the title "Tender"

### Requirement: A task notification opens the task in pipelinq
Every schema that sends a notification and has a pipelinq detail page MUST
declare a manifest deep link to that page, so OpenRegister links the
notification there and not to its generic object view.

#### Scenario: Task changed
- **GIVEN** a task assigned to a user is changed
- **WHEN** the user opens the "Task changed" notification
- **THEN** the link MUST be `/apps/pipelinq/tasks/<uuid>`
@e2e exclude covered by tests/vitest/round5ContactCreateAndTaskLinks.spec.js 'every schema that sends a notification and has a detail page has a deep link to it' (vitest): the crmTask schema notifies and the manifest deep link for it is /apps/pipelinq/tasks/{uuid}, which OpenRegister fills with the task's uuid as the notification link

### Requirement: A task is named after its subject
A task's object name MUST be its subject, so the activity stream and the task
page heading name the task and not its uuid or its type. The activity line shows
in the Nextcloud Activity app; board `PqTask` draws the heading.

#### Scenario: Task activity and heading
- **GIVEN** a task with the subject "Call back about the permit"
- **WHEN** the task is saved
- **THEN** the activity MUST read "Task Call back about the permit updated"
- **AND** the task page heading MUST read "Call back about the permit"

### Requirement: Followers of a ticket or lead receive its update notifications (REQ-NFTL-001)

The `ticket` rule `ticketUpdated` and the `lead` rules `leadUpdated`,
`leadWon` and `leadLost` SHALL each declare the recipient block
`{"watchers": true}` in `x-openregister-notifications`, next to the
recipients they declare today. The system SHALL rely on OpenRegister to
resolve that block to the users who follow the object, to deduplicate them
against the other recipients and to skip a follower who may no longer read
the object.

#### Scenario: A follower hears about a ticket change
@e2e exclude covered by WatcherRecipientsTest::testUpdateRulesAddressTheWatchers (phpunit): ticket.ticketUpdated lists the assignee and the watchers block, so Sanne is notified as today and Jeroen as a follower.

- GIVEN a ticket assigned to Sanne and followed by Jeroen
- WHEN Sanne changes the ticket's status
- THEN Jeroen receives a Nextcloud notification "Ticket changed: <title>"
- AND Sanne receives the same notification as today

#### Scenario: A follower hears that a lead was won
@e2e exclude covered by WatcherRecipientsTest::testUpdateRulesAddressTheWatchers (phpunit): lead.leadWon lists the sales group, the assignee and the watchers block, so a follower outside the group is addressed.

- GIVEN a lead followed by Jeroen, who is not its assignee and not in the `sales` group
- WHEN the lead is moved to won
- THEN Jeroen receives the lead won notification

#### Scenario: A follower who is also the assignee is told once

- GIVEN a lead assigned to Jeroen and followed by Jeroen
- WHEN the lead is changed
- THEN Jeroen receives one "Lead changed" notification, not two

#### Scenario: A ticket nobody follows notifies as before
@e2e exclude covered by WatcherRecipientsTest::testUpdateRulesAddressTheWatchers (phpunit): the assignee recipient stays on every update rule next to the watchers block, which addresses nobody when there are no followers.

- GIVEN a ticket with no followers
- WHEN the ticket is changed
- THEN only the assignee is notified, as before this change

### Requirement: Adding followers keeps every existing recipient (REQ-NFTL-002)

The register configuration SHALL keep the recipients that each of the four
rules declares today: the assignee field on all four and the `sales` group on
`leadWon`. Because a register fragment replaces a list instead of merging it,
the fragment that adds `{"watchers": true}` MUST restate the full recipient
list of each rule.

#### Scenario: The merged register keeps the assignee and the sales group
@e2e exclude covered by WatcherRecipientsTest::testUpdateRulesAddressTheWatchers (phpunit): merges the register with its fragments and asserts the exact recipient lists of the four update rules

- GIVEN the monolith register and every fragment in `lib/Settings/register.d/`
- WHEN they are merged in sorted filename order
- THEN `lead.leadWon` has the recipients `sales` group, the `assignee` field and `{"watchers": true}`
- AND `ticket.ticketUpdated`, `lead.leadUpdated` and `lead.leadLost` each have the `assignee` field and `{"watchers": true}`

#### Scenario: Create rules do not address followers
@e2e exclude covered by WatcherRecipientsTest::testCreateRulesAddressNoWatchers (phpunit): newTicket and newLead keep the assignee and carry no watchers block

- GIVEN the merged register
- WHEN the recipients of `ticket.newTicket` and `lead.newLead` are read
- THEN neither contains a watchers block

### Requirement: The watchers block passes OpenRegister's schema validation (REQ-NFTL-003)

Each watchers block SHALL be spelled `{"watchers": true}`, a boolean with no
`kind` key, so that OpenRegister's notification validator accepts the schema
on import.

#### Scenario: The register imports without a partial import
@e2e exclude repair step / migration: runs on install or upgrade, not from a page; no browser surface

- GIVEN a Nextcloud instance with OpenRegister on a version that includes object watchers
- WHEN pipelinq's register is imported after an upgrade
- THEN the import finishes with no `PARTIAL IMPORT` in the log
- AND the `ticket` and `lead` schemas read back through OpenRegister carry the watchers block on the four rules

### Requirement: A user adds a colleague to a ticket or lead as a follower (REQ-NFTL-004)

The ticket and lead pages SHALL let a user add a colleague as a follower, after which that colleague receives the record's update notifications.

#### Scenario: Sanne adds Jeroen to her ticket

- GIVEN a ticket assigned to Sanne
- WHEN Sanne adds Jeroen as a follower and then changes the ticket's status
- THEN Jeroen is listed as a follower on the ticket
- AND he receives the ticket changed notification

### Requirement: A colleague added to a ticket or lead can work on it (REQ-NFTL-005)

Adding a colleague to a ticket or lead SHALL let that colleague open and change it, also when their own role would not give them that record. Removing them SHALL take that access away again.

#### Scenario: Sanne adds Jeroen to her ticket and he can work on it
- GIVEN ticket "Parking permit" assigned to Sanne, which Jeroen's role does not let him read
- WHEN Sanne adds Jeroen to the ticket
- THEN Jeroen can open the ticket and change its status
- AND after Sanne removes Jeroen, he can no longer open it
- @e2e exclude to be covered with task 5.1

## Current Implementation Status

**Implemented:**
- **CRM Notifications:** Fully implemented in `lib/Service/NotificationService.php`:
  - `notifyAssignment()` for lead and request assignments.
  - `notifyStageChange()` for lead stage changes.
  - `notifyStatusChange()` for request status changes.
  - `notifyNoteAdded()` for notes on any entity.
- **Self-action suppression:** All notification methods check `if ($author === $assigneeUserId) return;`.
- **Notifier rendering:** `lib/Notification/Notifier.php` handles 5 subjects with localized text and rich parameters.
- **Notification links:** Deep links using `#/{objectType}s/{objectId}` pattern.
- **Notification icon:** Uses `app-dark.svg` via `IURLGenerator::imagePath`.
- **Rich parameters:** Entity title rendered as highlight parameter.
- **CRM Activity Stream:** Fully implemented in `lib/Service/ActivityService.php`:
  - `publishCreated()` for lead/request creation.
  - `publishAssigned()` for assignments.
  - `publishStageChanged()` for lead stage changes.
  - `publishStatusChanged()` for request status changes.
  - `publishNoteAdded()` for notes.
- **Activity Provider:** `lib/Activity/Provider.php` handles 6 subjects with `ProviderSubjectHandler.php` for text formatting.
- **Activity Filter:** `lib/Activity/Filter.php` provides Pipelinq-specific filtering in the Activity app.
- **Per-Category Notification Preferences:** Three activity settings implemented:
  - `AssignmentSetting.php` -- "Lead & request assignments" (stream on, email off by default).
  - `StageStatusSetting.php` -- "Pipeline stage & status changes".
  - `NoteSetting.php` -- "Notes & comments".
  - All support independent stream/email toggles, grouped under "Pipelinq".
- **User-level notification preferences:** `NotificationService::send()` checks per-user settings via `IConfig::getUserValue()` with `SUBJECT_SETTING_MAP`.
- **Event listener:** `lib/Listener/ObjectEventListener.php` listens for OpenRegister object events and triggers notifications/activities via `ObjectEventHandlerService.php`.
- **Recent Activities Widget:** `RecentActivitiesWidget.php` and `src/views/widgets/RecentActivitiesWidget.vue` provide dashboard widget.

**Not yet implemented:**
- **Deal Won/Lost notifications:** No distinct `lead_won` or `lead_lost` subjects. Stage changes use generic `lead_stage_changed`.
- **SLA breach warning notifications:** No proactive stale/overdue warning notifications via cron.
- **Notification deduplication/batching:** No deduplication for rapid changes or bulk operations.
- **Activity timeline component on entity detail views:** Activities are published but no inline timeline UI on lead/client detail views.
- **Webhook/n8n integration notifications:** Events are available via OpenRegister but no explicit CRM webhook dispatch.
- **Notification analytics:** No tracking of read rates or response times.
- **Rate limiting:** No notification rate limiting mechanism.

**Partial implementations:**
- Email notifications work through Nextcloud's standard Activity email system (if SMTP is configured).
- The `ObjectEventHandlerService` detects field changes (assignment, stage, status) by comparing old vs new values, which provides the foundation for more granular event types.

### Standards & References
- Nextcloud Activity API (`OCP\Activity\IManager`, `IProvider`, `ActivitySettings`).
- Nextcloud Notification API (`OCP\Notification\IManager`, `INotifier`).
- Localization via `OCP\L10N\IFactory` for multi-language support (Dutch/English).
- EUPL-1.2 license.
- EspoCRM notification model: per-entity type, per-action type, per-channel settings.

### Specificity Assessment
- V1 requirements are fully implemented and well-tested. The implementation is comprehensive for core CRM notification patterns.
- Enterprise features (SLA breach, deal won, batching, analytics) require new background jobs and notification subjects.
- **Resolved:** Previous assignee notification -- confirmed not needed (only new assignee is notified).
- **Open question:** Should notification batching use a queue system or rely on cron-based aggregation?
- **Open question:** Should deal won/lost be separate notification subjects or continue using stage_changed with stage metadata?

### Requirement: A change made to a tracked object by another app gets the same follow-up

When another app in the same Nextcloud changes an object that pipelinq tracks, the system SHALL handle the object event the same way as a change made in pipelinq, with the same activity and notifications.

#### Scenario: A lead reassigned from another app

- GIVEN a lead stored in OpenRegister
- WHEN another app changes the lead's assignee through OpenRegister
- THEN the new assignee receives the lead assigned notification
- AND the change appears in the pipelinq activity stream

@e2e exclude covered by ObjectEventListenerReassignedElsewhereTest::testALeadReassignedFromAnotherAppNotifiesAndLogsTheNewAssignee (phpunit): an OpenRegister update event with no pipelinq user behind it runs through the listener, handler, diff and dispatcher, and the new assignee gets the lead assignment notification and activity entry once.
