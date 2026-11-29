# Tasks: billing-hours-live-in-humaniq

Moved here from `the-billing-time-entry-is-a-satellite` (its tasks 5.1 and 5.2), which named this
as the next change.

## 1. The hours live once

- [x] 1.1 Move `hours`, `date`, `user` and `description` onto humaniq's `TimeEntry` so they live
      once, and make `BillingCategoryWidget` a `requiredApp: humaniq` widget that joins the two:
      the same pattern this app already uses to read planninq's `project` (REQ-TEC-032).
  - Amended by the 28 Nov 2026 decision (FINISH-ORDER.md DECISIONS, option a): no field is removed
    yet and pipelinq never writes humaniq's register. humaniq built the write and read seams
    (`TimeEntryRequestedEvent`, `TimeEntriesRequestedEvent`, humaniq#1378). REQ-TEC-032 now says the
    line names its humaniq booking in `timeEntry`, asked through the event, and keeps its own hours;
    the billing category widget keeps summing the lines (it already reads `billingTimeEntry`,
    pipelinq#4220). Dropping the four fields and joining the widget to humaniq is a later change,
    once 2.1 has run on every install.

## 2. Existing rows

- [x] 2.1 Migrate existing rows: one humaniq `TimeEntry` per billing line, and the line's
      `timeEntry` pointed at it (REQ-TEC-033).
  - Built: repair step `BookBillingLinesInHumaniq` (post-migration, after the import) runs
    `BillingLineBookingBackfill`: for every line without `timeEntry`, `HumaniqBookingRequest` dispatches
    humaniq's `TimeEntryRequestedEvent` (`domainObjectType` `pipelinq:billingTimeEntry`, origin
    `migration`; humaniq books once per line) and the line's `timeEntry` is set to the answered id, in
    pipelinq's own register. Without humaniq or OpenRegister it does nothing; a refused line keeps its
    hours and is asked again next run. PHPUnit `tests/Unit/Service/Time/HumaniqBookingRequestTest.php`,
    `tests/Unit/Service/Time/BillingLineBookingBackfillTest.php`, `tests/Unit/Repair/BookBillingLinesInHumaniqTest.php`.
    Not run live here.
