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
