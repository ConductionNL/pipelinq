# Tasks: billing-hours-live-in-humaniq

Moved here from `the-billing-time-entry-is-a-satellite` (its tasks 5.1 and 5.2), which named this
as the next change. Amended per the 28 November 2026 decision (option a, see design.md): the
fields stay on the billing line until a later change, and pipelinq never writes humaniq's register.

## 1. The hours stay on the line, humaniq holds the booking

- [x] 1.1 Keep `hours`, `date`, `user` and `description` on `billingTimeEntry` and every reader of
      them as it is; book hours only through humaniq's `TimeEntryRequestedEvent`
      (`HumaniqTimeEntryClient`, behind `class_exists()`, no humaniq import) (REQ-TEC-032).
      Verify: `HumaniqTimeEntryClientTest` (answer, existing entry, refusal, unavailable,
      no event class), and the migration test asserts the line keeps its fields.

## 2. Existing rows

- [x] 2.1 Book existing rows: one humaniq `TimeEntry` per billing line through the event
      (`origin: migration`), and the line's `timeEntry` pointed at it; idempotent, a no-op without
      humaniq (`BillingHoursMigrationService`, repair step `BookBillingLinesInHumaniq`)
      (REQ-TEC-033). Verify: `BillingHoursMigrationServiceTest` (first run, second run, incomplete,
      refused, failed link, no humaniq/OR/schema, repair step output).
