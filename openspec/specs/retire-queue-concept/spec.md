# retire-queue-concept Specification

## Purpose
Replaces the separate queue objects with one filter over tickets. A ticket sits with whoever it is assigned to, assigning it moves it, and routing suggests an agent rather than a bucket, so a ticket never waits in a queue nobody watches.

## Requirements

### Requirement: There is one queue, and it is a filter

Pipelinq SHALL NOT model a queue as a record. The queue SHALL be every ticket that is
open and has no assignee, rendered on one page at `/queue` as an index over the
`ticket` schema.

The base filter SHALL be `assignee: "IS NULL"` and
`status_notIn: ["resolved", "completed", "rejected", "converted", "closed"]`, naming the
closed half of the lifecycle so a newly added open status is in the queue by default.

`assignee: "IS NULL"` is the literal sentinel every OpenRegister condition builder
matches by value, and it SHALL be preferred over the `assignee_isnull=true` suffix, which
was unimplemented when this page shipped and works only on instances carrying
openregister `isnull-filter-operator`.

#### Scenario: The queue holds unassigned open tickets
@e2e exclude covered by tests/vitest/queueIsAFilter.spec.js::lists only unassigned tickets that are still open (vitest): the /queue index over `ticket` declares `assignee: "IS NULL"` and names the closed statuses in `status_notIn`, so new and in_progress tickets stay; the filtering itself is OpenRegister's

- **WHEN** an agent opens `/queue`
- **THEN** every row is a ticket with no assignee and a status of `new` or
  `in_progress`
- **AND** no ticket with an assignee appears

#### Scenario: The queue narrows by ticket type
@e2e exclude covered by tests/vitest/queueIsAFilter.spec.js::narrows to complaints on the Complaints tab, on top of the base filter (vitest): the Complaints tab adds `ticketType: complaint` to the queue's base filter

- **WHEN** an agent selects the Complaints tab on `/queue`
- **THEN** the rows are the unassigned open tickets whose `ticketType` is `complaint`

#### Scenario: An empty queue says so
@e2e exclude covered by tests/vitest/queueIsAFilter.spec.js::says so when nothing is waiting, instead of drawing an empty table (vitest): the page declares its empty text, translated in Dutch; CnIndexPage draws it in place of the table

- **WHEN** every open ticket has an assignee
- **THEN** `/queue` renders its empty state rather than an empty table

### Requirement: Assigning a ticket moves it to the assignee

Assigning a ticket SHALL remove it from the queue and place it on the assignee's My
Work. The ticket SHALL remain visible on All tickets in both states.

#### Scenario: An assigned ticket leaves the queue
@e2e tests/e2e/queue-take-it-on.spec.ts::the row action makes the agent the assignee, opens the request and takes it off the Queue (the My Work and All tickets steps are not asserted there)

- **GIVEN** a ticket on `/queue`
- **WHEN** an agent is set as its assignee
- **THEN** the ticket no longer appears on `/queue`
- **AND** it appears on that agent's `/my-work`
- **AND** it appears on `/tickets` in both cases

### Requirement: Routing suggests an agent, not a bucket

Skill-based routing SHALL match a ticket's category against agent skills and suggest
the best-matched, least-loaded agent. It SHALL NOT place a ticket in a named
container.

#### Scenario: Routing returns agents
@e2e exclude unchanged behaviour — RoutingController and RoutingService are untouched by this change and keep their existing coverage

- **WHEN** routing suggestions are requested for a ticket
- **THEN** the response ranks agents, and names no queue
