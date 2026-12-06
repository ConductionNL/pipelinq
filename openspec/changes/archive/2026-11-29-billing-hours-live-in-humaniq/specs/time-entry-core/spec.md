# Time entry core

Amended 29 November 2026 by the decision of 28 November 2026 (FINISH-ORDER.md DECISIONS, option
a): no field is removed from `billingTimeEntry` yet, and pipelinq never writes humaniq's register.
The billing line names its humaniq booking and keeps its own hours until a later change drops
them, once the booking step below has run on every install.

## ADDED Requirements

### Requirement: The hours of a billing line are booked once, in humaniq (REQ-TEC-032)

A `billingTimeEntry` SHALL name, in `timeEntry`, the humaniq `TimeEntry` that books its hours.
Pipelinq SHALL NOT write humaniq's register: it SHALL ask humaniq through humaniq's
`TimeEntryRequestedEvent` (user, date, hours, description, `domainObjectType`
`pipelinq:billingTimeEntry`, `domainObjectRef` the line's uuid) and SHALL store only the id humaniq
answers with. Until a later change removes them, the line SHALL keep its own `hours`, `date`,
`user` and `description`, and the billing category widget SHALL keep summing the line's own hours.

#### Scenario: The widget sums the hours of the lines

- **GIVEN** two billing lines in one billing category, of 2 and 3 hours
- **WHEN** the billing category widget renders
- **THEN** it shows 5 hours for that category, whether or not the lines name a humaniq booking.

#### Scenario: Without humaniq nothing is asked

- **GIVEN** an install without humaniq
- **WHEN** the booking step runs
- **THEN** no booking is asked for and every line keeps its own hours.

### Requirement: Existing billing lines are moved onto bookings (REQ-TEC-033)

A repair step SHALL ask humaniq to book every existing billing line that names no `timeEntry`,
carrying the line's hours, date, user and description, and SHALL point the line's `timeEntry` at
the entry humaniq answers with. It SHALL be idempotent: a line that already names a booking is left
alone, and humaniq books once per line. A line humaniq refuses SHALL keep its own hours and be asked
again on the next run.

#### Scenario: A line without a booking gets one

- **GIVEN** a billing line of 4 hours with no `timeEntry`
- **WHEN** the repair step runs
- **THEN** humaniq is asked to book 4 hours for that line, and the line's `timeEntry` names the entry
  humaniq answers with.

#### Scenario: A second run changes nothing

- **GIVEN** the repair step ran once
- **WHEN** it runs again
- **THEN** no booking is asked for and no line changes.

#### Scenario: A refused line keeps its hours

- **GIVEN** a billing line whose user has no humaniq employee
- **WHEN** the repair step runs
- **THEN** humaniq refuses the booking, the line keeps its hours and names no `timeEntry`.
