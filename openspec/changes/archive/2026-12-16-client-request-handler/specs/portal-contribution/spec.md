## ADDED Requirements

### Requirement: An organisation reads who handles its request, by first name

A ticket SHALL keep `handlerName`, the first word of its assignee's display
name, updated on every save. It SHALL be empty without an assignee, for an
assignee that is not a Nextcloud user, and when the display name equals the
user id. The `clientRequests` collection SHALL project `handlerName` and show
it in the ticket card, and SHALL NOT project `assignee`.

#### Scenario: A handler picks up the ticket

- **GIVEN** a request ticket of organisation `org-1` without an assignee
- **WHEN** it is assigned to user `noor` with display name "Noor de Vries"
- **THEN** its `handlerName` is "Noor"
- **AND** a contact of `org-1` who opens the ticket reads "Noor" and never `noor`

#### Scenario: A display name that is only the user id

- **GIVEN** user `bram` whose display name is `bram`
- **WHEN** a ticket is assigned to `bram`
- **THEN** its `handlerName` is empty
