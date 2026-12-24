## ADDED Requirements

### Requirement: A ticket records when the organisation first answered it

A ticket SHALL keep `firstResponseAt`, the creation moment of the first
outbound portal interaction whose `parentTicket` is the ticket. It SHALL be
written once and SHALL NOT change on later replies. An inbound interaction (the
customer's own message) SHALL NOT set it. It SHALL hold no actor and no message.

#### Scenario: The organisation answers a ticket for the first time
@e2e exclude covered by TicketFirstResponseListenerTest::testAnOutboundPortalReplyQueuesItsTicketWithTheReplyMoment and TicketFirstResponseListenerTest::testTheDeferredWorkWritesTheMomentOnATicketWithoutOne (phpunit): an outbound portal reply on t-1 created 2026-12-02T11:30 queues t-1 with that moment, and the deferred work writes firstResponseAt 2026-12-02T11:30:00+00:00 on the ticket, keeping its other fields

- **GIVEN** request ticket `t-1` without `firstResponseAt`, opened on 2 December 09:00
- **WHEN** a handler's portal reply with `parentTicket` `t-1` is created on 2 December 11:30
- **THEN** `t-1`'s `firstResponseAt` is 2 December 11:30

#### Scenario: A second reply does not move the moment
@e2e exclude covered by TicketFirstResponseListenerTest::testALaterReplyNeverMovesTheMoment (phpunit): with firstResponseAt 2026-12-02T11:30 stored, a reply of 3 December saves nothing

- **GIVEN** request ticket `t-1` with `firstResponseAt` 2 December 11:30
- **WHEN** another outbound reply on `t-1` is created on 3 December
- **THEN** `t-1`'s `firstResponseAt` stays 2 December 11:30

#### Scenario: The customer's own message is no answer
@e2e exclude covered by TicketFirstResponseListenerTest::testTheCustomersOwnMessageIsNoAnswer (phpunit): an inbound portal interaction on t-1 queues no first-response work

- **GIVEN** request ticket `t-1` without `firstResponseAt`
- **WHEN** an inbound portal interaction with `parentTicket` `t-1` is created
- **THEN** `t-1` keeps no `firstResponseAt`

### Requirement: The first answer meets the SLA first-response target

When a ticket under an SLA policy gets its `firstResponseAt`, its open
`firstResponse` target SHALL be marked met at that moment (`withAt` is the
answer, not the evaluation), provided the answer came no later than the
target's `dueAt`. A later answer SHALL NOT meet the target; the evaluation
reports it as it stands, breached once its window is used up. A target already
met or breached SHALL keep its outcome, and the ticket's other targets
(resolution, acknowledgement) SHALL NOT change because of the answer.

#### Scenario: An answer within the window meets the target
@e2e exclude covered by SlaObjectUpdatedListenerTest::testAFirstAnswerInTimeMeetsTheFirstResponseTarget (phpunit): firstResponse due 13:00, firstResponseAt 11:30, the re-evaluation stores the target met with withAt 11:30 and leaves the resolution target on-track

- **GIVEN** ticket `t-1` with a `firstResponse` target due on 2 December 13:00
- **WHEN** its `firstResponseAt` becomes 2 December 11:30
- **THEN** the target is `met` with `withAt` 2 December 11:30
- **AND** the resolution target is unchanged

#### Scenario: A late answer meets nothing
@e2e exclude covered by SlaObjectUpdatedListenerTest::testALateFirstAnswerMeetsNothing (phpunit): firstResponse due 13:00, firstResponseAt 14:00, the target keeps its evaluated status and no withAt

- **GIVEN** ticket `t-1` with a `firstResponse` target due on 2 December 13:00
- **WHEN** its `firstResponseAt` becomes 2 December 14:00
- **THEN** the target is not marked met

#### Scenario: A decided target keeps its outcome
@e2e exclude covered by SlaObjectUpdatedListenerTest::testADecidedTargetAndAnUnansweredTicketStayAsTheyAre (phpunit): a met and a breached firstResponse target are stored unchanged after an answer, and an unanswered ticket changes no target

- **GIVEN** ticket `t-1` whose `firstResponse` target is already `met` or `breached`
- **WHEN** the ticket is re-evaluated with a `firstResponseAt`
- **THEN** the target keeps its status and `withAt`
