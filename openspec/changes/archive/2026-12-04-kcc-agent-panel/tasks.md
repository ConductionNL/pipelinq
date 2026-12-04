# Tasks: kcc-agent-panel

> A shared contact-centre panel fed by integriq's `kcc-cti-adapter`
> (ADR-032 `kind: code`). The proposal left implementation out of scope.
> Decision 231 (Ruben, 12 October 2026) started it: the call mirror is generic
> and lives here, the telephony adapter lives in integriq. Task 1 is built;
> the page follows the Gesprekspaneel section board PqIncomingCall now draws.

## Implementation tasks

### Task 1: Mirror a call event, resolve the caller once, keep it 30 days
- **spec_ref**: `openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once`
- [x] The mirror: `lib/Service/Calls/CallMirror.php`, schema `mirroredCall` in `lib/Settings/register.d/71-mirrored-call.json` (register `pipelinq`; only the background service group may create, read and delete, nobody may update), slug in `SettingsLoadService`, `appinfo/info.xml` bumped so the import runs
  - One row per `callId` + `kind` + `sourceId`; a repeated delivery writes nothing. The mirror names no telephony platform: whatever delivers a call hands it plain fields.
  - The resolved party of the adapter is NOT stored, only its name: a party can carry a citizen service number.
- [x] The resolver: `lib/Service/Calls/CallerResolver.php` finds the clients and contacts with exactly that E.164 number and their open tickets, once, when the row is written
- [x] Delivery: `lib/Listener/CallEventListener.php`, registered in `Application::register()` for integriq's `OCA\Integriq\Event\CallEvent` (dispatched by `CtiEventIntake::dispatchFor()` on integriq development). In process, so there is no `POST /api/kcc/call-events`, no secret and no subscription (design D3, amended)
- [x] Retention: `lib/BackgroundJob/CallMirrorRetentionJob.php`, listed in `appinfo/info.xml`, removes rows 30 days after they were written
- [x] Tests: `tests/Unit/Service/Calls/CallMirrorTest.php` (the payload against the composed schema with two controls, a repeat, a store that ignores filters, another country's number with the same last nine digits, retention), `tests/Unit/Listener/CallEventListenerTest.php` (from `Application::register()` to the mirror, with integriq's constructor), `tests/Unit/BackgroundJob/CallMirrorRetentionJobTest.php` (from `info.xml` to the purge)
- [x] Identity (12 October, review of #2458): every write and delete of the mirror runs as the background service account with access checks on, never with `_rbac: false`
  - `lib/Service/BackgroundServiceAccount.php` on the existing `ServiceAccount` base (the same model as the portal and messaging accounts), group `pipelinq-background-service`, granted on `mirroredCall` only
  - An admin picks it: `lib/Controller/BackgroundServiceAccountController.php` (`GET`/`PUT /api/background/service-account`), `src/views/settings/BackgroundServiceAccountSettings.vue` in the admin settings, `lib/SetupCheck/BackgroundServiceAccountCheck.php`, `lib/Repair/CreateBackgroundServiceGroup.php` on upgrade and install
  - Without a usable account the mirror reads, writes and removes nothing and logs a warning
  - Tests: `BackgroundServiceAccountTest`, `BackgroundServiceAccountControllerTest`, `BackgroundServiceAccountCheckTest`, `CreateBackgroundServiceGroupTest`, and in `CallMirrorTest` who acts with which access flags on every call to OpenRegister
- [x] The event is not trusted (12 October): `lib/Service/Calls/MirroredCallRow.php` refuses a key that cannot be a key and brings every other field inside the schema's bounds; the schema bounds `openCases` and `inPipelinq`. `CallMirrorTest` runs twelve hostile events against the composed schema and pins the class's bounds to the schema's
- [x] The stand-in for integriq's event: `tests/Stubs/Integriq/Event/CallEvent.php`, declared only when the real class is absent, with `tests/Unit/Support/IntegriqCallEventStubDriftTest.php` comparing it with integriq's own file
- [x] 1a "Elsewhere" matches: a row of another app's schema that implements `ns#Requester` or `ns#Customer` and carries the caller's identifying number (decision 29 Nov 2026, option (a): the owning schema annotates the property with `x-openregister-identifier: bsn|kvk|phone`, and OpenRegister matches on it through `IdentifierMatchInterface`, openregister#11450, which answers only display name, app and id)
  - `lib/Service/Calls/ElsewhereResolver.php`: asks the seam for the caller's E.164 number and the BSN/KVK numbers of the party integriq resolved (`partijIdentificatoren`, nested or flat), across `ns#Requester` and `ns#Customer`; keeps app, register, schema, id and name inside the schema's bounds, leaves pipelinq's own rows out (they are "In pipelinq"), at most ten. Without the seam (an older OpenRegister) there are no matches
  - `CallEventListener` hands the identifiers on as `callerIdentifiers`; `CallMirror::payload()` uses them for the match and does not store them; `mirroredCall` 1.1.0 gains `elsewhere` (no number on an item)
  - Tests: `tests/Unit/Service/Calls/ElsewhereResolverTest.php`, `CallMirrorTest` (+1: the BSN is not stored, an Elsewhere match fits the real schema and a number on it does not), `CallEventListenerTest` (identifiers handed on only for the match)
  - Live check (a requester row whose annotated BSN equals the caller's shows up under `elsewhere`) follows when openregister#11450 is on main (its tasks.md 3.1, live lane)
- [x] 1b The incoming-call card also shows a mirrored call: `lib/Service/Calls/MirroredCallReader.php` (the agent's newest open call, read as the background service account, only rows that name the agent, number and times only), `IncomingCallFinder` picks the newer of pipelinq's own call and the mirrored one and works without a platform in pipelinq, `IncomingCallCard.vue` writes no ticket for a mirrored call. Tests: `tests/Unit/Service/Calls/MirroredCallReaderTest.php`, `IncomingCallFinderTest` (+2), `tests/vitest/incomingCallCard.spec.js` (+1)
- [x] 1c (live pass, decision 139) With integriq installed and a CTI source of the log binding: post a `ringing` event, see one `mirroredCall` row with `occ` or the admin object API; post it again, still one row
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main, integriq and pipelinq development): background service account `pqbg` assigned through `PUT /api/background/service-account` (usable, group `pipelinq-background-service`); integriq source `type: cti`, `configuration.provider: log` with a shared secret. `POST /apps/integriq/api/cti/{source}/events` with `X-Api-Key` and `{kind: ringing, callId: kcc-1, callerNumber: 0612345678, agentId: agent1}` answers `{"received":1}`, and the admin object API lists one `mirroredCall` row (`kcc-1`, `ringing`) with `inPipelinq` resolved once to client Anna de Vries and her open tickets. The same event again: still one row.

### Task 2: The agent panel page (board PqIncomingCall, section Gesprekspaneel)
- **spec_ref**: `openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items`
- **files**: `src/manifest.json` (page `KccAgentPanel`), a component for the
  live call/identity/items view, `tests/vitest/kccAgentPanel.spec.js`
- **acceptance_criteria**:
  - The panel subscribes to the `pipelinq-mirroredCall` collection and reflects
    a new call without a manual refresh
  - An unmatched caller renders "Unknown caller" and no items, not a hidden
    or errored section
  - Each "Elsewhere" match links to its source app's own page; no shared
    component or iframe is introduced
  - `?callId=` focuses one call; its absence shows the newest active one
- [x] Implement
  - Board: the backlog board PqGesprekspaneel (decision 157) was drawn as the section "Gesprekspaneel" on board PqIncomingCall (caller name, a line under it, Open items: type badge, linked title, owning app; "Unknown caller" with an empty items area). The page follows that section.
  - Data: `GET /api/kcc/agent-panel[?callId=]` (`KccAgentPanelController`, `AgentPanelReader` behind `AgentPanelReaderInterface`): the signed-in agent's open calls from `MirroredCallReader::openCallsFor()` (read as the background service account, only rows naming the agent, newest first, ended/transferred and older than two hours left out), the focused one in full. The focused number's clients, contacts and open tickets are looked up AGAIN as the agent (`CallerResolver::inPipelinqForSignedInUser()`, access checks and organisation scoping on): the mirror's own `inPipelinq` was read without access checks and is never handed on, the rule task 1b set for the card. The telephony source's `callerName`, `openCases` and the `elsewhere` matches (app, row, display name only) are handed on as the spec says. In `openapi.json`.
  - Page: manifest fragment `src/manifest.d/85-kcc-agent-panel.json` (page `KccAgentPanel`, route `/kcc/agent-panel`, custom component `KccAgentPanelView`, no menu entry: reached by link), `src/views/kcc/KccAgentPanel.vue`, helpers in `src/services/agentPanelApi.js`. Items in the board's order: open tickets (link to the ticket, as the board draws; the caller's name links to the one matched client or contact), case references (text: a reference carries no id to open), matches elsewhere.
  - Decision (lane, 4 Dec 2026): "subscribes to the pipelinq-mirroredCall collection" cannot hold, since no user may read that schema (task 1); the panel polls its endpoint every 5 seconds, which meets the requirement "updates without a manual refresh".
  - Decision (lane, 4 Dec 2026): a match elsewhere links to the row's OpenRegister object page `/apps/openregister/objects/{register}/{schema}/{id}`: the identifier match answers only app, register, schema and id, and no fleet convention maps those to an app's own detail route. The row opens under its owner's access checks; no shared component or iframe.
- [x] Test
  - PHPUnit: `MirroredCallReaderTest` (+1: all open calls, newest first, no `inPipelinq`), `AgentPanelReaderTest` (focus by `callId`, unknown id focuses the newest, looked up as the agent, no mirror/no call), `CallerResolverTest` (system context for the mirror, access checks on for the panel), `KccAgentPanelControllerTest` (route, session uid, 401/403).
  - Vitest: `tests/vitest/kccAgentPanelPage.spec.js` (known client with ticket/case/elsewhere and their links, unknown caller empty state, several records on one number, `?callId=` focus, a new call appears on the next poll, mirror off, first load failed).
  - Playwright: `tests/e2e/kcc-agent-panel.spec.ts` (the spec's @e2e include: a run-scoped service account seeds two mirrored calls for the signed-in agent, a client with a run-unique number and an open ticket; `?callId=` focuses the first with the client and the ticket link, no `callId` shows the newest, unknown caller with an empty items area; everything removed and the previous service account put back afterwards).
  - Live 4 Dec 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main 246a8e23, this branch on pipelinq development 92a0e4db, `tests/e2e/ci-seed.sh` run): e2e 2/2 three runs in a row. By hand as agent `noor` (group sales) with three mirrored calls (42 for noor from a client's number, whose mirror row carried a planted `inPipelinq` entry; 43 for noor, newer, unknown number; 44 for henk): the endpoint lists 43 and 42 only, `?callId=44` still focuses noor's own newest, `?callId=42` shows the client and open ticket looked up as noor and NOT the planted mirror entry, the case reference and the match elsewhere; admin gets no calls; anonymous 401. In the browser the panel draws the board's section (name linked to the client, Ticket/Case/Elsewhere badges, owning app), the ticket opens its page, and writing an `ended` event for 43 moves the open panel to 42 without a reload; 0 page errors.
  - Several matches and no name from the source: the panel says "Several clients or contacts have this number" and lists all their tickets, rather than picking one or calling a known number unknown (found live: two clients shared the test number).

### Task 3: Cross-app link convention documented
- **spec_ref**: `openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-another-app-links-in-with-a-plain-url`
- **files**: `docs/` (pipelinq's own integration doc for this panel),
  `tests/vitest/kccAgentPanel.spec.js`
- **acceptance_criteria**:
  - The documented URL and its `?callId=` parameter are covered by a test
    that constructs the link the way a consuming app would
  - `npm test` and `composer check:strict` pass
- [x] Implement
  - `docs/Integrations/kcc-agent-panel-link.md`: the route, the `?callId=` parameter and how a consuming app builds it with `@nextcloud/router` (`?callId={callId}` as a placeholder, since `generateUrl()` appends no query); the spec scenario now names that form
  - `src/services/agentPanelLink.js`: `agentPanelUrl()` builds the same link for pipelinq's own pages, `focusedCallId()` reads it back for the panel (Task 2); a blank or over-long id is ignored
- [x] Test
  - `tests/vitest/kccAgentPanel.spec.js`: builds the link with the real router the way the doc says, opens it and reads the focused call back; no `callId` means the newest active call; reserved characters survive; the doc names the link
