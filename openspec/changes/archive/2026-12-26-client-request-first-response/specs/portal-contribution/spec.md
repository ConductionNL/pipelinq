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

When a ticket holds `firstResponseAt`, every SLA re-evaluation of the ticket SHALL mark its `firstResponse` target met at that moment (`status` met, `withAt` the moment), unless the target was already breached at that moment. The target SHALL be judged at the answer's own moment, in the target's calendar, so an answer in time counts as met however late the evaluation runs, and a late answer stays breached. No other target SHALL be marked by the answer. A ticket without a readable `firstResponseAt` SHALL leave the target open.

#### Scenario: An answer in time meets the target
@e2e exclude covered by SlaObjectUpdatedListenerTest::testTheFirstAnswerMeetsTheFirstResponseTargetOnlyInTime (phpunit): a PT4H 24x7 target started 08:00 and answered 09:40 reads met with withAt 09:40, evaluated weeks later; the resolution target is not met.

- **GIVEN** a request ticket whose first-response target of 4 hours started at 08:00
- **WHEN** the organisation first answers at 09:40 and the ticket is re-evaluated later
- **THEN** the first-response target is met at 09:40

#### Scenario: A late answer stays breached
@e2e exclude covered by SlaObjectUpdatedListenerTest::testTheFirstAnswerMeetsTheFirstResponseTargetOnlyInTime (phpunit): the same target answered at 13:00 reads breached.

- **GIVEN** the same ticket answered first at 13:00
- **WHEN** the ticket is re-evaluated
- **THEN** the first-response target is breached, not met

#### Scenario: No answer leaves the target open
@e2e exclude covered by SlaObjectUpdatedListenerTest::testNoFirstAnswerLeavesTheTargetOpen (phpunit): no, an empty and an unreadable firstResponseAt leave the target not met and without withAt.

- **GIVEN** a ticket without a first answer
- **WHEN** the ticket is re-evaluated
- **THEN** the first-response target is not met
