# The KCC call panel is manifest config

## Why
`KccAgentPanel` (`/kcc/agent-panel`) is a hand-written `type: "custom"` page (`KccAgentPanelView`) with no shared chrome. Its data is the signed-in agent's own call from the call mirror (`GET /api/kcc/agent-panel`), which no user reads as register objects, so it needs an endpoint-bound dashboard page rather than register-bound widgets. Story: ConductionNL/pipelinq#6881.

## What changes
- The endpoint answers `panel.caller` and `panel.items` next to its existing fields: who is on the line, and the open tickets, case references and records elsewhere, in the board's order, each with the address it opens (`AgentPanelRows`). This is done.
- `KccAgentPanel` becomes a dashboard page with endpoint-bound widgets over `panel`, with refresh, and `KccAgentPanelView`, its registry entry and the browser-side row code are removed.

## Open point
The page is opened by telephony systems with the documented link `/apps/pipelinq/kcc/agent-panel?callId=...` (docs/Integrations/kcc-agent-panel-link.md). `@route.<param>` reads only path params, so keeping that link needs a query sentinel: ConductionNL/nextcloud-vue#3995. Until it lands the page shows the newest call. The page polls every 5 seconds through the dashboard's `autoRefresh`, as the view did.

## Out of scope
The call mirror, the caller lookup and the rights check (`CrmPrivilegeCheck`) are unchanged.
