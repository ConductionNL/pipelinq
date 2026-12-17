## ADDED Requirements

### Requirement: An organisation reads its request's ticket number

The `clientRequests` collection SHALL project the ticket's `reference` and
SHALL show it as the first field of the ticket card, labelled "Nummer".

#### Scenario: A contact opens a ticket

- **GIVEN** a request ticket of organisation `org-1` with reference `T-2026-0871`
- **WHEN** a contact of `org-1` opens the ticket in the portal
- **THEN** the card's first field reads "Nummer" with `T-2026-0871`
