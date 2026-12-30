# Activity timeline: search, export, manual e-mail logging, follow-ups, templates and reporting

## Why

Several behaviours were written into the activity-timeline spec but never built. `GET /api/timeline` (ActivityTimelineController::getTimeline) takes an entity, activity types and a date range and returns notes, messages, bookings, linked mails and worklogs. There is no search over the timeline, no export of it, no control to log an e-mail by hand, no scheduled follow-ups (`scheduled_call`, "Plan opvolging"), no activity templates, no agent productivity report, and Activity settings exist only for assignment, stage status, notes, deals and quotes, not for call, meeting, e-mail, document or field-change activities. The spec described them as shipped, so its scenarios counted as uncovered work. They are removed from the spec here and kept below, so a change that builds one of them can take its scenarios back.

## Not built

#### Scenario: Search timeline content
- GIVEN a contact has 100 timeline entries
- WHEN a user searches for "offerte"
- THEN only entries containing "offerte" in their description or content MUST be shown

### Requirement: Timeline MUST support activity search with full-text matching

Timeline MUST support activity search with full-text matching.
Users must be able to search across all timeline content for an entity.

#### Scenario: Search finds matches in note content
- GIVEN contact "Maria Bakker" has 80 timeline entries, 3 of which contain the word "subsidie" in their content
- WHEN the user types "subsidie" in the timeline search box
- THEN exactly 3 entries MUST be shown
- AND the search term MUST be highlighted in the results
- AND the search MUST match against both `content` and `description` fields

#### Scenario: Search with no results shows empty state
- GIVEN a lead timeline has 20 entries
- WHEN the user searches for "xyznonexistent"
- THEN an empty state MUST be shown with the message "Geen activiteiten gevonden voor 'xyznonexistent'"
- AND a button MUST allow clearing the search to return to the full timeline

### Requirement: Activity export MUST support CSV and JSON formats

Activity export MUST support CSV and JSON formats.
Timeline data must be exportable for reporting and compliance purposes.

#### Scenario: Export contact timeline as CSV
- GIVEN contact "Jan de Vries" has 45 timeline entries
- WHEN the user clicks "Exporteer tijdlijn" and selects CSV format
- THEN a CSV file MUST be downloaded with columns: Datum, Type, Beschrijving, Gebruiker, Inhoud
- AND all 45 entries MUST be included regardless of current filter settings
- AND timestamps MUST be formatted as "dd-mm-yyyy HH:mm" in the Dutch locale

#### Scenario: Export filtered timeline as JSON
- GIVEN a lead timeline is filtered to show only "call" and "meeting" entries (12 entries)
- WHEN the user clicks "Exporteer gefilterd" and selects JSON format
- THEN a JSON file MUST be downloaded containing only the 12 filtered entries
- AND each entry MUST include all fields: id, entityType, entityId, activityType, actor, timestamp, content, metadata

#### Scenario: Manually log an outbound email
- GIVEN a user clicks "Log e-mail" on contact "Piet Jansen"
- WHEN they fill in: subject ("Offerte Q2 2026"), recipient (piet@example.nl), and summary ("Offerte verstuurd per e-mail")
- THEN a timeline entry MUST be created with:
  - `activityType`: "email"
  - `direction`: "outbound"
  - `metadata`: `{"subject": "Offerte Q2 2026", "recipient": "piet@example.nl"}`
- AND the entry MUST appear on both the contact's and any linked lead's timeline

## Also not built

### Requirement: Scheduled activities MUST support follow-up reminders

Scheduled activities MUST support follow-up reminders.
Users must be able to schedule follow-up activities with due dates that trigger reminders.

#### Scenario: Schedule a follow-up call
- GIVEN a user is viewing lead "Enterprise deal" timeline
- WHEN they click "Plan opvolging" (Schedule follow-up) and set:
  - type: "call"
  - due date: 2026-03-25 at 14:00
  - note: "Bel terug over offerte"
- THEN a timeline entry MUST be created with:
  - `activityType`: "scheduled_call"
  - `dueDate`: "2026-03-25T14:00:00+01:00"
  - `status`: "pending"
  - `content`: "Bel terug over offerte"
- AND the entry MUST appear in the timeline with a clock icon and the due date prominently displayed

#### Scenario: Overdue follow-up generates notification
- GIVEN a scheduled follow-up call for lead "Enterprise deal" has due date 2026-03-20 14:00
- AND the current time is 2026-03-20 14:00
- THEN a Nextcloud notification MUST be sent to the assigned user: "Opvolging vervallen: Bel terug over offerte"
- AND the timeline entry MUST display a warning indicator showing it is overdue

#### Scenario: Complete a scheduled activity
- GIVEN a scheduled follow-up exists with status "pending"
- WHEN the user clicks "Markeer als voltooid" (Mark as completed) and optionally adds a completion note
- THEN the timeline entry status MUST change to "completed"
- AND a new timeline entry MUST be created recording the completion: `activityType`: "call", with reference to the scheduled entry

### Requirement: Activity templates MUST allow quick entry of common interactions

Activity templates MUST allow quick entry of common interactions.
Pre-defined templates reduce data entry for frequently logged activity types.

#### Scenario: Use a call template
- GIVEN the system has a template "Standaard telefoongesprek" with pre-filled fields:
  - type: "call"
  - duration: 15 minutes
  - outcome options: ["Terugbellen", "Offerte sturen", "Geen interesse", "Doorverbinden"]
- WHEN a user clicks "Log gesprek" on a contact
- THEN the call logging form MUST offer the template as a quick-fill option
- AND selecting it MUST pre-populate the duration field
- AND the outcome MUST be selectable from the template's predefined options

#### Scenario: Admin configures activity templates
- GIVEN an admin navigates to Pipelinq settings
- WHEN they create a new activity template with name "Klachtafhandeling" and fields:
  - type: "note"
  - category: "klacht"
  - required fields: ["summary", "resolution"]
- THEN the template MUST be available to all users when adding timeline entries
- AND the template MUST enforce that "summary" and "resolution" fields are filled before saving

### Requirement: Activity reporting MUST provide agent productivity metrics

Activity reporting MUST provide agent productivity metrics.
Managers must be able to view aggregated activity statistics per user for performance tracking.

#### Scenario: View agent activity summary
- GIVEN user "sales1" has logged 15 calls, 8 meetings, 25 notes, and 5 emails in the current month
- WHEN a manager navigates to Pipelinq Dashboard > Agent Productiviteit
- THEN a summary card MUST show:
  - Total activities: 53
  - Breakdown by type: Gesprekken: 15, Vergaderingen: 8, Notities: 25, E-mails: 5
  - Comparison to previous month (e.g., "+12% ten opzichte van vorige maand")

#### Scenario: Activity count per pipeline stage
- GIVEN pipeline "Verkoop" has stages "Prospectie", "Offerte", "Onderhandeling", "Gewonnen"
- WHEN a manager views the pipeline activity report
- THEN each stage MUST display the total number of activities logged in the current period
- AND stages with zero activities in the last 7 days MUST be highlighted as potentially stale

### Requirement: Activity notifications MUST be configurable per type

Activity notifications MUST be configurable per type.
Users must be able to enable or disable notifications for each activity type independently, extending the existing AssignmentSetting, StageStatusSetting, and NoteSetting pattern.

#### Scenario: User disables call activity notifications
- GIVEN user "sales1" navigates to Personal Settings > Activity
- WHEN they uncheck "Pipelinq call activities" for email notification
- THEN call-type timeline entries MUST NOT generate email notifications for "sales1"
- AND call entries MUST still appear in the activity stream and entity timeline

#### Scenario: New activity types have default notification settings
- GIVEN a fresh Pipelinq installation with activity types: assignment, stage_status, note, call, meeting, email, document, field_change
- THEN each type MUST have an `IActivitySetting` implementation registered in `Application::register()`
- AND all types MUST default to "enabled" for activity stream display
- AND email/push notifications MUST default to "enabled" only for assignment and stage_status types

### Opening a linked mail from the timeline

Moved from the living spec's scenario "Email activity links to Nextcloud Mail message": no timeline component opens the linked mail yet.

- GIVEN a timeline entry for a linked mail with `mailMessageId` in its metadata
- WHEN the user clicks the entry
- THEN the linked mail MUST open in Nextcloud Mail

## Spec

The living spec openspec/specs/activity-timeline/spec.md now lists only behaviour the timeline has. A change that builds search, export or manual e-mail logging adds its requirement back as a delta, with the scenarios above.

### Document and field-change entries on the timeline

Moved from the living spec's requirement "Timeline MUST capture all interaction types": the timeline lists notes, messages, bookings, linked mails, tasks and interactions, and no code writes a `document` or `field_change` entry.

- GIVEN a user uploads `offerte-2026-q1.pdf` to pipeline item `deal-1`
- THEN a timeline entry MUST be created with type `document`, description "Document toegevoegd: offerte-2026-q1.pdf" and metadata `{"fileName", "fileId"}`
- GIVEN a user changes the `expectedValue` of deal `deal-1` from 50000 to 75000
- THEN a timeline entry MUST be created with type `field_change` and metadata `{"field": "expectedValue", "from": 50000, "to": 75000}`

### Logged calls and meetings on several timelines

Moved from the living spec's requirement "Timeline MUST support manual entries": a call is logged as a contact moment and lists only on its own record's timeline, and there is no "Log meeting" control.

- GIVEN a call logged on a contact
- THEN the entry MUST be visible on both the contact's and the related pipeline item's timeline
- GIVEN a user logs a meeting with date, duration, participants and summary
- THEN a timeline entry of type `meeting` MUST be created, and every participant who is a Pipelinq contact MUST have it on their timeline

### Date groups and relative timestamps on the timeline

Moved from the living spec's requirement "Timeline UI MUST display entries grouped by date": the Activity card draws the timeline as a feed, newest first, and names each row's moment as a day, a short month and a time. It draws no date headers and no relative times.

- GIVEN contact "Maria Bakker" has 5 entries from today, 3 from yesterday, and 2 from last week
- WHEN the user views Maria's timeline tab
- THEN entries MUST be grouped under date headers: "Vandaag", "Gisteren", and the specific date (e.g., "13 maart 2026")
- AND within each group, entries MUST be ordered newest-first
- GIVEN a timeline entry was created 3 hours ago
- THEN the entry MUST display "3u geleden" (or "3h ago" in English)
- AND hovering over the relative time MUST show the full ISO 8601 timestamp in a tooltip
