## ADDED Requirements

### Requirement: An organisation reads who follows its request

A ticket SHALL keep `followerNames`, the full names of its reporting `contact`
and of the contacts in `followers`, reporter first and each name once, updated
on every save. A contact SHALL count only when its `client` is the ticket's own
`client`; a ticket without a client SHALL name nobody. The `clientRequests`
collection SHALL project `followerNames` and show it in the ticket card with
the label "Volgers", and SHALL NOT project `followers` or `contact`.

#### Scenario: Two people of the organisation follow a ticket

- **GIVEN** a request ticket of organisation `org-1` reported by contact "Fatima el Idrissi" of `org-1`
- **WHEN** staff add contact "Bram Kok" of `org-1` to its followers
- **THEN** its `followerNames` are "Fatima el Idrissi", "Bram Kok"
- **AND** a contact of `org-1` who opens the ticket reads both names and no contact id

#### Scenario: A contact of another organisation is never named

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** a contact of `org-2` is added to its followers
- **THEN** its `followerNames` do not hold that contact's name
