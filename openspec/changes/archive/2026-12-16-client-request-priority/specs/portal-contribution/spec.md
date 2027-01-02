## ADDED Requirements

### Requirement: An organisation reads the priority of its own requests

The `clientRequests` collection SHALL project `priority` and SHALL show it as a
column and in the ticket card, labelled Laag, Normaal, Hoog or Urgent. No
other client or customer collection SHALL project `priority`, and no client
action SHALL accept it as a field.

#### Scenario: A contact opens the organisation's tickets

- **GIVEN** a request ticket of organisation `org-1` with priority `high`
- **WHEN** a contact of `org-1` lists the organisation's tickets
- **THEN** the row carries priority `high`, shown as "Hoog"
- **AND** the row carries no `assignee`, `pipeline`, `stage`, `contact` or `notes`

#### Scenario: A complaint keeps its priority back

- **GIVEN** a complaint ticket of organisation `org-1` with priority `urgent`
- **WHEN** a contact of `org-1` lists the organisation's complaints
- **THEN** the row carries no `priority`
