# pipeline-stage-limits Specification

## Purpose

A pipeline stage can hold at most a set number of items, and every screen
respects it. From pipelinq matrix row `pipeline-stage-limit`.

## Requirements

### Requirement: A stage can carry a limit (REQ-PSL-001)

The pipeline editor SHALL let an administrator set an optional limit on an open
stage. The board SHALL show each limited stage's count against its limit and
SHALL mark a stage that is full.

#### Scenario: A sales manager caps Proposal at eight
@e2e exclude covered by tests/vitest/pipelineStageLimit.spec.js 'sends a limit on an open stage and drops it on a closed one' and 'shows the count against the limit and a full state' (vitest): the editor saves Limit 8 as maxItems 8 on the open stage, and the Proposal column header reads '3 / 8' (full at 8 and above); dropping the ' / ' format fails it.

- GIVEN a sales manager editing the Sales pipeline
- WHEN they set Limit 8 on the Proposal stage and save
- THEN the board's Proposal column header shows the number of deals in it out of 8

#### Scenario: A stage above its limit stays marked full
@e2e exclude covered by StageLimitGuardTest::testAStageAboveItsLimitStaysFull (phpunit): a stage holding 11 against a limit of 8 still refuses a move in, with 'Stage Proposal is full (11 of 8)'; the refusal changes nothing already in the stage, and the board puts the card back as in tests/vitest/pipelineBoardDrop.spec.js 'shows the server refusal of a full stage and puts the card back' (vitest).

- GIVEN Voorstel holds four leads and an administrator lowers its limit to 3
- WHEN a user drags Bouwbedrijf Van Dijk into Voorstel
- THEN the board says "Fase Voorstel is vol, 4 van 3. Bouwbedrijf Van Dijk staat terug in Gekwalificeerd."
- AND the leads already in Voorstel stay there

### Requirement: No write puts an item into a full stage (REQ-PSL-002)

The system SHALL refuse any create or update, from any screen or API, that would
put an item into a stage already at its limit, and SHALL say which stage is full.
Moving an item out of a stage, or editing it without changing its stage, SHALL
never be refused.

#### Scenario: A drop into a full column is refused and explained
@e2e exclude covered by StageLimitGuardTest::testRefusesTheNinthItem (phpunit) and tests/vitest/pipelineBoardDrop.spec.js 'shows the server refusal of a full stage and puts the card back' (vitest): a ninth lead moved into a stage of 8 is refused with 'Stage Proposal is full (8 of 8)', and the board shows that message and sets the card back to its old stage.

- GIVEN the Proposal stage holds 8 of 8 deals
- WHEN a sales rep drags a ninth deal onto Proposal on the board
- THEN a message says stage Proposal is full, 8 of 8
- AND the deal stays in its previous column

#### Scenario: The edit form is held to the same limit
@e2e exclude covered by StageLimitGuardTest::testRefusesTheNinthItem (phpunit) and tests/vitest/leadEditStageLimit.spec.js 'shows the refusal under the stage field and keeps the form open' (vitest): the same server guard refuses the save, and the edit form shows the refusal under the stage field and does not close; the stored stage is untouched because the save was refused.

- GIVEN the Proposal stage is full
- WHEN a sales rep sets a deal's stage to Proposal in its edit form and saves
- THEN the form shows that stage Proposal is full and the deal keeps its old stage

#### Scenario: Moving out of a full stage works
@e2e exclude covered by StageLimitGuardTest::testAllowsAMoveOutAndAnEditThatKeepsTheStage (phpunit): a lead leaving a stage, or an edit that keeps its stage, passes without a count and without a refusal. The column header's 7 of 8 is covered by tests/vitest/pipelineStageLimit.spec.js 'shows the count against the limit and a full state' (vitest).

- GIVEN the Proposal stage is full
- WHEN a sales rep drags a deal from Proposal to Negotiation
- THEN the deal moves and Proposal shows 7 of 8
