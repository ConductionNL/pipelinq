## ADDED Requirements

### Requirement: An organisation reads how far the agreed term of its request has run

A ticket SHALL keep `agreement`, a summary of the SLA target that answers the
customer (resolution first, then first response, then acknowledgement, else the
first target with a due date): `kind`, `duration`, `progress` (whole percent,
0 to 100), `paused` and `state`, updated on every save. It SHALL be empty
without an SLA policy or a dated target. The `clientRequests` collection SHALL
project `agreement` and SHALL NOT project `slaStatus`.

#### Scenario: The ticket waits on the customer

- **GIVEN** a request ticket of organisation `org-1` under a policy with a resolution target of `P2D`, 55% consumed
- **WHEN** it is paused because it waits on the customer and is saved
- **THEN** its `agreement` is {kind resolution, duration P2D, progress 55, paused true, state on-track}
- **AND** a contact of `org-1` reads that summary and never the policy id or breach events

#### Scenario: No policy applies

- **GIVEN** a request ticket without an SLA policy
- **WHEN** it is saved
- **THEN** its `agreement` is empty
