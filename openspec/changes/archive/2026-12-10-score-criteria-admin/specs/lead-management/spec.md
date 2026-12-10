# lead-management Delta: score-criteria-admin

**Scope**: the qualification score counts the board's seven criteria (PqAdmin, Leadbeheer > Scorecriteria) and an admin sets them.

## MODIFIED Requirements

### Requirement: A person can see why a lead has its score (REQ-LSCORE-003)

The score badge MUST open an explanation listing each criterion in force that added points and how many, MUST say when the listed total differs from the stored score, and MUST say when the stored score reaches the qualified-from score. The criteria in force are the ones an admin set (REQ-LSCORE-004), or the defaults.

#### Scenario: Explain 35

- **GIVEN** the default criteria and a lead with a value of 5000, a linked client and a close date ten days ahead has score 35
- **WHEN** Sanne opens the explanation
- **THEN** it lists "Value present +10", "Client linked +15", "Expected close date within 30 days +10" and totals 35

#### Scenario: A qualified lead

- **GIVEN** the admin set qualified from 50 and a lead has score 70
- **WHEN** Sanne opens the explanation
- **THEN** it says "Qualified: 50 points or more"

## ADDED Requirements

### Requirement: An admin sets the lead score criteria (REQ-LSCORE-004)

The admin page's Algemeen tab SHALL carry a **Scorecriteria** section after Leadbeheer (board PqAdmin) with the seven criteria in this order, each with an on/off switch and its points: value present (default on, 10), value above the threshold (on, 20), client linked (on, 15), source is a referral or partner (on, 15), expected close date within 30 days from today (on, 10), priority high or urgent (on, 10), description longer than 100 characters (off, 5); a value threshold in euro (default 25000); and the score from which a lead is qualified (default 60). It SHALL show how many criteria are on. The set SHALL be stored as app config `lead_score_criteria`.

Saving SHALL write the set as the lead schema's `x-openregister-calculations.qualificationScore` expression, so OpenRegister computes the score on every save of a lead, and SHALL queue OpenRegister's recalculation of the open leads. A re-import of the register SHALL keep the stored set. Points that are not a whole number from 0 to 100, criteria that are on adding more than 100 points together, a negative or non-numeric threshold and a qualified-from score outside 0 to 100 SHALL be refused (400) with nothing stored; the page SHALL name the problem and not save. Turning on the description criterion SHALL be refused (409) while OpenRegister's calculation engine has no `length` operator. When the lead schema cannot be updated, nothing SHALL be stored (503). A broken stored value SHALL read as the defaults.

#### Scenario: The defaults are the board

- **GIVEN** no score criteria are stored
- **WHEN** the admin opens Algemeen
- **THEN** Scorecriteria reads "6 of 7 on", the description criterion is off, the threshold is 25000 and qualified from is 60

#### Scenario: The admin raises the large value

- **GIVEN** an open lead with a value of 12000 and nothing else, score 10
- **WHEN** the admin sets the threshold to 10000 and the points of "value above the threshold" to 30 and saves
- **THEN** the lead schema's score expression counts 30 points above 10000, the open leads are queued for recalculation and the lead's score becomes 40

#### Scenario: Too many points are refused

- **WHEN** the admin raises "value present" to 31 with the defaults on
- **THEN** the page names "The criteria that are on add more than 100 points together." and does not save, and the server answers 400 with the same reason when the set reaches it
