## ADDED Requirements

### Requirement: A contract carries its terms and signers

`salesContract` SHALL declare `responseTimeHours`, `availability` (0 to 100), `paymentTermDays`, `pageCount`, a `signers` list of `{name, state (waiting|signed), signedAt}`, and `preparedBy`, `preparedByName` and `preparedAt`. The portal's `clientContracts` collection SHALL project all of them except `preparedBy`. The contract's Terms widget SHALL show them.

#### Scenario: The contract holds its terms
- **GIVEN** a `salesContract` in pipelinq
- **WHEN** it is read through the portal
- **THEN** it has a response time, an availability, a payment term in days and a page count, next to its dates and price

#### Scenario: The contract names who signs
- **GIVEN** a contract that waits for signatures
- **WHEN** it is read through the portal
- **THEN** it lists each signer with a name and a state (signed with date, or waiting)

#### Scenario: Who prepared it
- **GIVEN** a contract made ready by an employee
- **WHEN** it is read through the portal
- **THEN** it shows that employee's display name and the date it was made ready, and not their user id
