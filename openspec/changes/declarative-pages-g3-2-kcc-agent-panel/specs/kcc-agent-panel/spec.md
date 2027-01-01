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
