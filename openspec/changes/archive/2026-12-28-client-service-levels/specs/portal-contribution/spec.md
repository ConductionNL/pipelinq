## ADDED Requirements

### Requirement: An organisation reads this month's service levels against its targets

The client audience contribution SHALL declare a `serviceLevels` block on the `clientOrganisation` collection (the organisation's own record, scoped `id` = `clientId`), backed by the provider method `clientServiceLevels`, which portaliq calls with the organisation id it has proven to be the caller's. For the current calendar month it SHALL return, per target kind (`firstResponse`, `resolution`), the agreed duration from the organisation's SLA policy, the average measured duration over the organisation's request tickets whose first answer (for `firstResponse`) or resolution (for `resolution`) fell in that month, the number of tickets measured, and the margin (target minus average). Only tickets whose `client` is the caller's `clientId` SHALL be read or counted. A kind with no measured ticket SHALL carry its target and no average.

#### Scenario: The month against the targets
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testTheMonthAgainstTheTargets (phpunit): three tickets answered this month in 1, 2 and 2 hours against a 4-hour target read PT1H40M average, 3 measured, PT2H20M margin; a ticket answered last month is left out.
- **GIVEN** Gemeente Zuiddrecht's first-response target is 4 hours, and its request tickets first answered this month took 1 hour, 2 hours and 2 hours on average 1 hour 40
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** the firstResponse row reads target PT4H, average PT1H40M, 3 tickets measured, margin PT2H20M

#### Scenario: Another organisation's tickets are not counted
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testAnotherOrganisationsTicketsAreNotCounted (phpunit): another organisation's ticket is not counted, even when the register read returns it.
- **GIVEN** Gemeente Noorderwaard has request tickets answered this month
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** none of Noorderwaard's tickets is measured or counted

#### Scenario: Nothing measured yet this month
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testNothingMeasuredYetThisMonth (phpunit): with no ticket resolved this month the resolution row carries its target, no average, 0 measured and no margin.
- **GIVEN** no request ticket of Gemeente Zuiddrecht was resolved this month
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** the resolution row carries its target, no average and 0 tickets measured
