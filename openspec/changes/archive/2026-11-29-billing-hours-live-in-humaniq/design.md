# Design: billing-hours-live-in-humaniq

## Decision (28 November 2026, coordinator, delegated by Ruben; FINISH-ORDER.md DECISIONS)

Option (a) of the 21:06Z question: keep `hours`, `date`, `user` and `description` on
`billingTimeEntry` until humaniq offers a write seam and a read seam and the migration has run on
every install; drop them in a later change. Build the humaniq seams first, amend REQ-TEC-032/033
so no field is removed and pipelinq never writes humaniq's register. Why: no data loss on an
install without humaniq, fully reversible.

## The seams (humaniq#1378, humaniq REQ-TEC-010/011)

- Write: `OCA\Humaniq\Event\TimeEntryRequestedEvent('pipelinq', request)`. Request: `user`,
  `date` (Y-m-d), `hours` (0 < h <= 24), `description`, `domainObjectType` (`app:schema`),
  `domainObjectRef`, `origin` (`import` | `migration`). Answer `entry` + `created`; humaniq books
  one entry per object, so a rerun answers the existing entry with `created: false`. Refusals:
  `invalid-request`, `not-allowed`, `no-employee`, `refused`, `unavailable`.
- Read: `TimeEntriesRequestedEvent('pipelinq', ids)`. Not used yet: nothing reads hours from
  humaniq until the later change drops the copy.

## Pipelinq side

- `HumaniqTimeEntryClient` finds the event by string behind `class_exists()` (gate-27: no humaniq
  import) and turns every outcome into `booked`/`entryId`/`created`/`code`/`reason`; nothing throws.
- `BillingHoursMigrationService` reads every billing line, skips linked and incomplete ones, asks
  humaniq to book the rest and saves `timeEntry` on the line. The line's own fields are untouched.
- `BookBillingLinesInHumaniq` (post-migration repair step, after `MigrateConsentToIntegriq`) runs it
  on every upgrade and never fails the upgrade.
- The repair step runs without a session, so humaniq's `mayBookFor` lets it book for any user;
  a line whose user is no humaniq employee is refused (`no-employee`) and keeps its hours.

## Later change (not this one)

Drop the four fields, make `BillingCategoryWidget` `requiredApp: humaniq` and read hours through
`TimeEntriesRequestedEvent` in `TimeBillingHandoffService`, `ShillinqWipService` and
`LeadRelatedSummary`, once every install has run the repair step with no line left unlinked.
