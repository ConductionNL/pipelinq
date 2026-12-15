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
