## ADDED Requirements

### Requirement: A ticket keeps what it belongs to without uuids

A ticket SHALL keep `relations`, at most two entries `{kind, title, detail}`
updated on every save: kind `environment` from the stackiq environment in
`environment` (title the app and its version, detail the host), only an
environment of the ticket's own `client`. `relations` SHALL hold no uuid.

#### Scenario: A ticket about an app in the client's environment

- **GIVEN** a request ticket of organisation `org-1` in category "OpenCatalogi"
- **AND** its environment is `org-1`'s environment on host "zuiddrecht.conduction.cloud" with OpenCatalogi 2.4.0 installed
- **WHEN** the ticket is saved
- **THEN** its `relations` hold kind `environment`, title "OpenCatalogi 2.4.0", detail "zuiddrecht.conduction.cloud"

#### Scenario: An environment of another organisation is never named

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** its environment is set to an environment of `org-2`
- **THEN** its `relations` hold no entry of kind `environment`

### Requirement: A ticket names the customer contract that governs it

Kind `agreement` SHALL come from the shillinq contract in `contract` (title
the contract's title, detail its number), only on a ticket with a client and
only for a customer contract (`direction` outbound) that is neither a draft
nor terminated, and only when the contract's counterparty is the ticket's own
client: its `counterpartyReference` is the client's `contactsUid` or an
address book URI ending in it.

#### Scenario: The ticket's agreement

- **GIVEN** a request ticket of organisation `org-1` governed by the active customer contract "SLA Plus 2026", number C-2026-007
- **WHEN** the ticket is saved
- **THEN** its `relations` hold kind `agreement`, title "SLA Plus 2026", detail "C-2026-007"

#### Scenario: A supplier's contract is never named

- **GIVEN** a request ticket whose `contract` is an inbound contract
- **WHEN** the ticket is saved
- **THEN** its `relations` hold no entry of kind `agreement`

#### Scenario: Another organisation's contract is never named

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** its `contract` is a customer contract whose counterparty is `org-2`'s address book contact
- **THEN** its `relations` hold no entry of kind `agreement`

### Requirement: An organisation reads what its request belongs to

The `clientRequests` collection SHALL project `relations` with the label
"Hoort bij", and SHALL NOT project `environment` or `contract`.

#### Scenario: The client opens the ticket

- **GIVEN** a request ticket of `org-1` with relations
- **WHEN** a contact of `org-1` opens it in the portal
- **THEN** they read the relations under "Hoort bij" and no uuid
