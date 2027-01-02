## MODIFIED Requirements

### Requirement: The panel shows the caller and their open items
The call panel MUST be a manifest page over the shared widgets, not a hand-written view, and MUST show the caller and the open items of the focused call from `GET /api/kcc/agent-panel` with the same rights check as before. The answer MUST carry the caller and the items as rows (`panel.caller`, `panel.items`).

#### Scenario: The answer carries the caller and the open items as rows
- **GIVEN** a focused call whose number matches one client with two open tickets, and a case reference from the telephony source
- **WHEN** the agent panel is read
- **THEN** `panel.caller` names the client with the address of the client page, and `panel.items` lists the two tickets, then the case reference, each with the address it opens or none

@e2e exclude covered by tests/Unit/Service/Calls/AgentPanelRowsTest.php::testItemsComeInTheBoardsOrder (phpunit)

#### Scenario: The panel is declared as a dashboard page
- **GIVEN** the page `KccAgentPanel` on `/kcc/agent-panel`
- **WHEN** the manifest is read
- **THEN** it is a dashboard page bound to `GET /api/kcc/agent-panel` with refresh, and no `type: "custom"` entry or `KccAgentPanelView` remains
@e2e exclude covered by tests/vitest/kccAgentPanelManifest.spec.js (vitest); a Playwright check needs a running stack and is still to do (tasks.md).

#### Scenario: The states of the panel are kept
- **GIVEN** a call whose number matches nobody, several records, or no call at all, or an instance that does not mirror calls
- **WHEN** the panel is read
- **THEN** the caller row names the state ("Unknown caller", the several-matches sentence, "No active call", "Calls are not mirrored"), translated, and the items are empty
@e2e exclude covered by tests/Unit/Service/Calls/AgentPanelRowsTest.php::testNoNameAndNoMatchGivesNoCaller, testSeveralMatchesWithoutANameAreReportedAsSuch, testNoCallGivesNothing and AgentPanelReaderTest::testNoCallAndNoMirrorAnswerWithoutACall (phpunit). A failed load shows the shared widget error state.
