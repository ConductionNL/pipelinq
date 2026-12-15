## ADDED Requirements

### Requirement: A client reads the status timeline of one organisation ticket

A ticket SHALL record each status it takes, with the moment and without who
changed it, in `statusChanges`, on every save that changes the status. The
`clientRequests` collection SHALL declare a `timeline` provider that returns
the opened request's `statusChanges` as timeline entries, and SHALL NOT
project `statusChanges`, `assignee` or `notes` (`priority` is projected on purpose: change client-request-priority).

#### Scenario: A handler picks up an organisation's ticket

- **GIVEN** a request ticket of organisation `org-1` stored with status `new`
- **WHEN** a handler sets its status to `in_progress`
- **THEN** its `statusChanges` hold `new` and `in_progress`, each with its moment and no actor
- **AND** a contact of `org-1` who opens the ticket reads "Ontvangen" and "In behandeling" in its timeline

#### Scenario: A save that keeps the status

- **GIVEN** a request ticket with status `in_progress` as its last recorded status
- **WHEN** the ticket is saved with another title
- **THEN** no entry is added to `statusChanges`
