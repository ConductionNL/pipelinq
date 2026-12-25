## ADDED Requirements

### Requirement: A client reads and answers the conversation on one organisation ticket

The `clientRequests` collection SHALL declare a `messages` provider that
returns the opened request's portal interactions from the request's own
`client` only. A `replyToRequest` create action SHALL preset `parentTicket` to
the opened request, stamp kind, channel and direction server-side and stamp
`client` from the `clientId` claim. `organisationRequests` SHALL end with a
`messages` block that asks with `replyToRequest`.

#### Scenario: A client answers their organisation's ticket

- **GIVEN** a request ticket of organisation `org-1` with a message from the handler
- **WHEN** a contact of `org-1` opens the ticket and sends "Het werkt nog niet."
- **THEN** an interaction with `parentTicket` the request and `client` `org-1` is stored
- **AND** the conversation lists the handler's message and the reply

#### Scenario: A reply aimed at another organisation's ticket

- **GIVEN** a contact of `org-2` files a reply naming `org-1`'s request as `parentTicket`
- **WHEN** a contact of `org-1` opens that request
- **THEN** the reply of `org-2` is not in its conversation
