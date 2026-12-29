## MODIFIED Requirements

### Requirement: A cycle SHALL snapshot its progress when it closes (REQ-PRJ-006)

A programme's cycle SHALL be a planninq `iteration` whose `programme` is the programme's uuid: a named time box with a period and a status. pipelinq SHALL NOT declare a cycle schema of its own. Closing a cycle is planninq's close action, which SHALL write a progress snapshot carrying the figures as they stood and a version. A chart of a closed cycle SHALL read the snapshot, so a later edit to the work beneath it cannot rewrite what the chart showed. The live figures of the programme tasks in the cycle SHALL stay readable beside the snapshot. Without planninq, the programme page SHALL show its Cycles widgets in their set-up state and make no request for them.

Candidate C-reporting-11 (`reporting.tsv:14`), relevance `could`, driven passer
plane: `cycle.py:74 progress_snapshot` and `:80 version`.

#### Scenario: March's burndown still exists in April
@e2e exclude covered by ProgrammePortfolioServiceTest::testAClosedCyclesChartStillReadsSixOfTen (phpunit): a closed iteration with a six-of-ten snapshot charts six of ten after the tasks change, with the live figures beside it
- **GIVEN** a cycle closed with six of ten items done
- **WHEN** an item in it is edited afterwards
- **THEN** the closed cycle's chart still reads six of ten, and the live figures
  report the new state separately

#### Scenario: Each close gets its own version
@e2e exclude covered by ProgrammePortfolioServiceTest::testEachCloseGetsItsOwnVersion (phpunit) and planninq's IterationServiceTest::testClosingAgainAppendsTheNextVersion: two closes leave versions 1 and 2, and the chart reads version 2
- **GIVEN** a cycle closed, reopened and closed again
- **WHEN** the snapshots are read
- **THEN** two snapshots exist, each with its own version

#### Scenario: A programme's cycles are its planninq iterations
@e2e exclude the programme page's Cycles widgets are manifest config over nc-vue's object-list; the e2e suite runs without planninq. Covered by the manifest itself (register planninq, schema iteration, filter programme, requiredApp planninq)
- **GIVEN** a programme and two planninq iterations whose `programme` is that programme
- **WHEN** a user opens the programme
- **THEN** the Cycles list shows both iterations with their dates and status

#### Scenario: Without planninq the programme page still works
@e2e exclude covered by ProgrammeControllerCycleTest::testAnUnreadableCycleIsRefused (phpunit) for the chart; the widgets carry requiredApp planninq
- **GIVEN** an install without planninq
- **WHEN** a user opens a programme
- **THEN** the Cycles widgets show their set-up state, and a cycle chart request answers 403
