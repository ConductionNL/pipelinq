## ADDED Requirements

### Requirement: Log contact is the client page's primary button

The client page's header SHALL draw Log contact as its primary button, last among the quick actions, as board PqCustomer draws the contact-moment button.

#### Scenario: The header ends on the primary Log contact button
@e2e exclude a manifest setting with no logic of its own; covered by clientPageBoard.spec.js (vitest), 'ClientDetail header'.

- **GIVEN** the page of client Gemeente Zuiddrecht
- **THEN** the header's last button is Log contact, drawn as the primary button

### Requirement: An organisation shows its running contract

The side column of an organisation SHALL show, under Open tickets, a Contract card with the client's active or expiring sales contract that ends first: its title, its contract number and its end date, linked to the contract page. Without such a contract the card says there is no running contract.

#### Scenario: Gemeente Zuiddrecht's contract
@e2e exclude a manifest card over the shared record-list widget; covered by clientPageBoard.spec.js (vitest), 'ClientDetail contract card'.

- **GIVEN** Gemeente Zuiddrecht with an active sales contract ending on 1 November 2030
- **THEN** the Contract card shows its title, its contract number and "Ends" with that date
- **WHEN** the user opens it
- **THEN** the contract page opens

#### Scenario: No running contract
@e2e exclude covered by clientPageBoard.spec.js (vitest), 'reads in Dutch'.

- **GIVEN** an organisation without an active or expiring sales contract
- **THEN** the Contract card says "Geen lopend contract" in Dutch
