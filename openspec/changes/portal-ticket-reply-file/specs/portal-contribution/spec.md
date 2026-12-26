## ADDED Requirements

### Requirement: A ticket reply may carry a file

The `replyToRequest` action SHALL declare an optional `attachmentIds` file field next to `parentTicket` and `description`. The field SHALL NOT be required.

#### Scenario: A reply carries a file
- **GIVEN** the `replyToRequest` action on an opened ticket
- **WHEN** a signed-in client submits a reply with one file
- **THEN** the ticket interaction is created with the reply text and the file stored on it

#### Scenario: A reply without a file
- **GIVEN** the same action
- **WHEN** a client submits a reply with no file
- **THEN** the interaction is created as today
