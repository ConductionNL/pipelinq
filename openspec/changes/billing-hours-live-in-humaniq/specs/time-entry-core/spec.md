# Time entry core

## ADDED Requirements

### Requirement: A billing line keeps its hours until humaniq holds every booking (REQ-TEC-032)

Until a later change drops them, a `billingTimeEntry` SHALL keep its own `hours`, `date`, `user`
and `description`, and the billing category widget, the WIP handoff, the invoice handoff and the
lead summary SHALL keep reading them from the line (decision 28 November 2026, option a: no hours
are lost on an install without humaniq). Pipelinq SHALL NOT write humaniq's register: it books
hours only through humaniq's `TimeEntryRequestedEvent` and reads them only through
`TimeEntriesRequestedEvent` (ADR-022, ADR-041, ADR-066). Dropping the four fields, and making the
billing category widget a `requiredApp: humaniq` widget that sums the bookings' hours, is a later
change, started only once the repair step of REQ-TEC-033 has run on every install.

#### Scenario: The billing line keeps its hours

- **GIVEN** a billing line of 4 hours that names a humaniq booking
- **WHEN** the billing category widget renders
- **THEN** it counts the line's own 4 hours, and the line still carries `hours`, `date`, `user`
  and `description`.

#### Scenario: Without humaniq nothing changes

- **GIVEN** an install without humaniq
- **WHEN** pipelinq is upgraded
- **THEN** every billing line keeps its hours and the billing category widget shows them as before.

### Requirement: Existing billing lines are booked in humaniq (REQ-TEC-033)

A repair step SHALL ask humaniq, through `TimeEntryRequestedEvent` with `origin: migration`,
`domainObjectType: pipelinq:billingTimeEntry` and the line's id as `domainObjectRef`, to book one
`TimeEntry` per existing billing line that names none, carrying the line's hours, date, user and
description (its title when it has no description), and SHALL point the line's `timeEntry` at the
entry humaniq answers. It SHALL be idempotent: a line that already names a booking is left alone,
and humaniq answers the entry an object already has instead of booking a second one. A line
without a user, a date or hours, a line humaniq refuses, and a link that cannot be saved SHALL be
counted and left as it was, so the next upgrade retries it. Without humaniq the step SHALL do
nothing.

#### Scenario: A line without a booking gets one

- **GIVEN** a billing line of 4 hours with no `timeEntry`
- **WHEN** the repair step runs
- **THEN** humaniq holds a `TimeEntry` of 4 hours for that line, the line's `timeEntry` names it,
  and the line keeps its own 4 hours.

#### Scenario: A second run changes nothing

- **GIVEN** the repair step ran once
- **WHEN** it runs again
- **THEN** no booking is requested and no line changes.

#### Scenario: A refused line keeps its hours

- **GIVEN** a billing line whose user is no humaniq employee
- **WHEN** the repair step runs
- **THEN** humaniq's refusal is counted and logged, and the line is left as it was.

#### Scenario: Without humaniq the step does nothing

- **GIVEN** an install without humaniq
- **WHEN** the repair step runs
- **THEN** no line is read or written.
