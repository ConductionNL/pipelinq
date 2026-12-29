## MODIFIED Requirements

### Requirement: A client reads and answers the conversation on one organisation ticket

The `clientRequests` collection SHALL declare a `messages` provider that
returns the opened request's portal interactions from the request's own
`client` only. A `replyToRequest` create action SHALL preset `parentTicket` to
the opened request, stamp kind, channel and direction server-side and stamp
`client` from the `clientId` claim. `organisationRequests` SHALL end with a
`messages` block that asks with `replyToRequest`.

#### Scenario: A client answers their organisation's ticket
@e2e exclude covered by PortalContributionProviderTest::testAnOrganisationTicketCarriesItsConversation and RequestConversationTest::testTheConversationReadsBothWays (phpunit): the reply action creates an inbound portal interaction with parentTicket the request, scoped on client from the clientId claim; the conversation of req-1 lists the client's 'Het werkt nog niet.' and the handler's 'We kijken ernaar.' in order

- **GIVEN** a request ticket of organisation `org-1` with a message from the handler
- **WHEN** a contact of `org-1` opens the ticket and sends "Het werkt nog niet."
- **THEN** an interaction with `parentTicket` the request and `client` `org-1` is stored
- **AND** the conversation lists the handler's message and the reply

#### Scenario: A reply aimed at another organisation's ticket
@e2e exclude covered by RequestConversationTest::testAnotherClientsReplyIsLeftOut (phpunit): a reply of org-2 naming org-1's request as parentTicket is not in its messages.

- **GIVEN** a contact of `org-2` files a reply naming `org-1`'s request as `parentTicket`
- **WHEN** a contact of `org-1` opens that request
- **THEN** the reply of `org-2` is not in its conversation

#### Scenario: The conversation names who wrote
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheReporterOrganisationAndTheHandler (phpunit): the opening carries reporterOrganisation, an answer the handler's first name.

- **GIVEN** request T-2026-0871 of `org-1` reported by Fatima el Idrissi of Gemeente Zuiddrecht and handled by Jules, with an answer and no `portalSender`
- **WHEN** a contact of `org-1` opens that request
- **THEN** the opening message carries `senderName` "Fatima el Idrissi" and `senderOrganisation` "Gemeente Zuiddrecht"
- **AND** the answer carries `senderName` "Jules" (the handler's first name, never a user id); a `portalSender` the handler chose wins over it

#### Scenario: A post names the files it came with
@e2e exclude covered by RequestConversationTest::testAPostNamesTheFilesItCameWith (phpunit): the opening post of req-1 names schermafbeelding-indexeren.png and log.zip, a reply names indexer.log, and a reply that lists a file of the request names nothing.

- **GIVEN** request T-2026-0871 of `org-1` opened with the file "schermafbeelding-indexeren.png" and a reply that came with "indexer.log"
- **WHEN** a contact of `org-1` opens that request
- **THEN** the opening message carries `files` ["schermafbeelding-indexeren.png"] and the reply carries `files` ["indexer.log"]
- **AND** a post names only files stored on its own ticket, and never a file id or path

