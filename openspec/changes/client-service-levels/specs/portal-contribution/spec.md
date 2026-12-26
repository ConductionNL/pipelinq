## ADDED Requirements

### Requirement: An organisation reads this month's service levels against its targets

The client audience contribution SHALL declare a `clientServiceLevels` collection scoped on the `clientId` claim. For the current calendar month it SHALL return, per target kind (`firstResponse`, `resolution`), the agreed duration from the organisation's SLA policy, the average measured duration over the organisation's request tickets whose first answer (for `firstResponse`) or resolution (for `resolution`) fell in that month, the number of tickets measured, and the margin (target minus average). Only tickets whose `client` is the caller's `clientId` SHALL be read or counted. A kind with no measured ticket SHALL carry its target and no average.

#### Scenario: The month against the targets
- **GIVEN** Gemeente Zuiddrecht's first-response target is 4 hours, and its request tickets first answered this month took 1 hour, 2 hours and 2 hours on average 1 hour 40
- **WHEN** Fatima's portal reads `clientServiceLevels`
- **THEN** the firstResponse row reads target PT4H, average PT1H40M, 3 tickets measured, margin PT2H20M

#### Scenario: Another organisation's tickets are not counted
- **GIVEN** Gemeente Noorderwaard has request tickets answered this month
- **WHEN** Fatima's portal reads `clientServiceLevels`
- **THEN** none of Noorderwaard's tickets is measured or counted

#### Scenario: Nothing measured yet this month
- **GIVEN** no request ticket of Gemeente Zuiddrecht was resolved this month
- **WHEN** Fatima's portal reads `clientServiceLevels`
- **THEN** the resolution row carries its target, no average and 0 tickets measured
