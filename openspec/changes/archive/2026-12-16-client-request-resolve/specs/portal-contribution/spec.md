## ADDED Requirements

### Requirement: An organisation marks its own request as resolved

The client manifest SHALL declare an action `resolveRequest` on rows of
`clientRequests` whose status is `in_progress` or `awaiting_customer`. Its
endpoint SHALL resolve the request through the ticket lifecycle only when the
request is a `request` ticket of the caller's `clientId` and is in one of those
statuses. It SHALL answer 404 for a request of another organisation, or one
that does not exist, and 409 for a request in any other status, and SHALL
write no ticket field the client sends.

#### Scenario: A contact resolves a ticket that is being handled

- **GIVEN** a request ticket of organisation `org-1` with status `in_progress`
- **WHEN** a contact of `org-1` presses "Zet op opgelost"
- **THEN** the ticket moves through the `resolve` transition to `resolved`

#### Scenario: A ticket waiting for the customer

- **GIVEN** a request ticket of organisation `org-1` with status `awaiting_customer`
- **WHEN** a contact of `org-1` resolves it
- **THEN** the ticket moves through `resume` and then `resolve`

#### Scenario: Another organisation's ticket

- **GIVEN** a request ticket of organisation `org-2`
- **WHEN** a contact of `org-1` resolves it
- **THEN** the answer is 404 and no transition runs
