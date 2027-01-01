# Tasks

- [ ] Check that `@conduction/nextcloud-vue` is a release carrying nextcloud-vue#3766 and #3767; bump it if not
- [x] The endpoint answers the caller and the open items as rows (`AgentPanelRows`, with unit tests)
- [ ] `KccAgentPanel`: declare as a dashboard page bound to GET /api/kcc/agent-panel with refresh (the `callId` link waits for nextcloud-vue#3995)
- [ ] Delete `KccAgentPanelView`, its registry entry and the browser-side row code, and update or remove its specs
- [ ] Manifest assertion and a Playwright check
