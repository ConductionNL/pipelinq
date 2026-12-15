## ADDED Requirements

### Requirement: A lead without a score weighs by its stage's win chance

The weighted forecast MUST weigh an open lead by its `qualificationScore` (0-100,
clamped) when it has one, else by the `probability` (0-100, clamped) of its stage
in its pipeline's `stages`, else by 0.

#### Scenario: an unscored lead in a stage with a chance

- **GIVEN** an open lead of 10000 without a qualification score, in stage "Voorstel" of a pipeline whose stage "Voorstel" has probability 50
- **WHEN** the commercial overview computes the weighted forecast
- **THEN** the lead adds 5000

#### Scenario: a scored lead

- **GIVEN** the same lead with qualification score 20
- **WHEN** the forecast is computed
- **THEN** the lead adds 2000, the stage's chance is not used

### Requirement: A lead records when it was won and when it closed

The lead's `win` transition MUST stamp `wonAt` and `closedAt` with the moment of the
transition, `lose` MUST stamp `closedAt` (and leave `wonAt` empty), and `reopen` MUST
clear both. The stamps are declared on the lifecycle (`set-fields`, `@now`), so they
run for every way the status changes.

#### Scenario: a lead is won

- **GIVEN** an open lead
- **WHEN** it is closed as won
- **THEN** `wonAt` and `closedAt` hold the moment it was won

#### Scenario: a won lead is reopened

- **GIVEN** a won lead with `wonAt` and `closedAt`
- **WHEN** it is reopened
- **THEN** `wonAt` and `closedAt` are empty
