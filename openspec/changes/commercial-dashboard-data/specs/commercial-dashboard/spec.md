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

#### Scenario: a lead closed before the stamps existed

- **GIVEN** a won or lost lead without `closedAt` (or a won lead without `wonAt`)
- **WHEN** the app's repair steps run
- **THEN** the missing date holds the moment the lead entered its stage, or its last update when that is unknown
- **AND** a date that is already set is left as it is

### Requirement: A lost lead records why it was lost

A lead MUST carry `lostReason`, one of `price`, `competitor`, `timing`, `no_budget`,
`no_decision`, `requirements` or `other`, and `lostReasonNote`, free text. The app MUST
ask for both when a lead is marked lost, as inputs of the `lose` transition, and MUST
NOT require them, so a lead closed by a tool or a stage move without a reason still
closes. `win` and `reopen` MUST clear both.

#### Scenario: a lead is lost to a competitor

- **GIVEN** an open lead
- **WHEN** it is marked lost with reason `competitor` and the note "Koos voor een SaaS-pakket"
- **THEN** the lead holds `lostReason` `competitor` and that note, and `closedAt` the moment it was lost

#### Scenario: a lost lead is reopened

- **GIVEN** a lost lead with a lost reason
- **WHEN** it is reopened
- **THEN** `lostReason` and `lostReasonNote` are empty

#### Scenario: a lead is lost without a reason

- **GIVEN** an open lead
- **WHEN** it is marked lost and the reason is left empty
- **THEN** the lead is lost with `closedAt` set and no `lostReason`
