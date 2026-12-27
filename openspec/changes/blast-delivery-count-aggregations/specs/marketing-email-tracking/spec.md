## MODIFIED Requirements

### Requirement: A blast's delivery counts are declared aggregations

A Blast's counts per delivery status (queued, sent, delivered, bounced, opened, clicked, unsubscribed, complained) SHALL come from `x-openregister-aggregations` on the Blast schema, each a `count` of BlastDelivery filtered on `blastId` equal to the blast's own id and that status. No code SHALL recount deliveries into a stored `totals` map.

#### Scenario: The counts come from declared aggregations

- **GIVEN** a Blast with BlastDeliveries in several statuses
- **WHEN** the Blast is read
- **THEN** its counts per status come from the eight declared aggregations

#### Scenario: The screens show the same numbers

- **GIVEN** the blast detail, the A/B test view and the blast note
- **WHEN** they show delivery counts
- **THEN** they read the declared aggregations and show the same numbers as before

#### Scenario: A finished blast still leaves sending

- **GIVEN** a Blast in status `sending`
- **WHEN** no delivery is queued any more
- **THEN** the Blast moves to `sent`, or to `failed` when every delivery failed

#### Scenario: No code writes the totals map

- **GIVEN** the change is done
- **WHEN** `BlastService` handles a send, a batch or a webhook
- **THEN** it no longer recounts deliveries into a stored `totals` map
