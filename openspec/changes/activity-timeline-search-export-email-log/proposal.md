# Activity timeline: search, export and manual e-mail logging

## Why

Three behaviours were written into the activity-timeline spec but never built. `GET /api/timeline` (ActivityTimelineController::getTimeline) takes an entity, activity types and a date range and returns notes, messages, bookings, linked mails and worklogs. There is no search over the timeline, no export of it and no control to log an e-mail by hand. The spec described them as shipped, so its scenarios counted as uncovered work. They are removed from the spec here and kept below, so a change that builds one of them can take its scenarios back.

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

## Spec

The living spec openspec/specs/activity-timeline/spec.md now lists only behaviour the timeline has. A change that builds search, export or manual e-mail logging adds its requirement back as a delta, with the scenarios above.
