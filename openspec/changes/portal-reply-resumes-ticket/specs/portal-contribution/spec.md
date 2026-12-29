## ADDED Requirements

### Requirement: A client's portal reply hands a waiting ticket back to the handler

When a client files a reply in the portal conversation of a ticket (an interaction with `channel`
portal, `direction` inbound and a `parentTicket`), and that ticket has status `awaiting_customer`
and belongs to the same client, the ticket SHALL move to `in_progress`. The move SHALL run as
deferred work after the reply is saved, never inside the client's write. A ticket in any other
status, or of another client, SHALL keep its status.

#### Scenario: A client's portal reply resumes a waiting ticket
@e2e exclude covered by tests/Unit/Listener/TicketClientReplyListenerTest.php::testAWaitingTicketIsHandedBackToTheHandler (phpunit); the portal side is portaliq's client-support-contract
- **GIVEN** ticket T-2026-0871 of Gemeente Zuiddrecht has status `awaiting_customer`
- **WHEN** Fatima replies to it in the portal
- **THEN** the ticket's status becomes `in_progress`

#### Scenario: A reply to a ticket that does not wait leaves it alone
@e2e exclude covered by tests/Unit/Listener/TicketClientReplyListenerTest.php::testATicketThatDoesNotWaitIsLeftAlone (phpunit)
- **GIVEN** a ticket with status `in_progress` or `completed`
- **WHEN** the client replies in the portal
- **THEN** its status does not change

#### Scenario: A reply naming another organisation's ticket changes nothing
@e2e exclude covered by tests/Unit/Listener/TicketClientReplyListenerTest.php::testAnotherOrganisationsTicketKeepsWaiting (phpunit)
- **GIVEN** a waiting ticket of Gemeente Noorderwaard
- **WHEN** a Zuiddrecht client files a reply whose `parentTicket` names it
- **THEN** the Noorderwaard ticket keeps `awaiting_customer`
