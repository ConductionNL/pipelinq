# Tasks

- [x] Check that `@conduction/nextcloud-vue` is a release carrying nextcloud-vue#3766 and #3767 (both closed before 2.313.0-dev.86, the pinned version, no bump)
- [x] The endpoint answers the caller and the open items as rows (`AgentPanelRows`, with unit tests)
- [x] `KccAgentPanel`: declare as a dashboard page bound to GET /api/kcc/agent-panel with refresh (the `callId` link waits for nextcloud-vue#3995)
- [x] Delete `KccAgentPanelView`, its registry entry and the browser-side row code, and update or remove its specs
- [x] Manifest assertion (tests/vitest/kccAgentPanelManifest.spec.js)
- [ ] A Playwright check of the declared page (needs a running stack; not run)
