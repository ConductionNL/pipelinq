# Tasks: leaf-integration-broadening

## 1. Register (linkedTypes)

- [x] 1.1 Add `"talk"` to `client.linkedTypes` and `lead.linkedTypes`
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-talk-rooms-on-client-and-lead-detail`
  - **files**: `lib/Settings/pipelinq_register.json`
  - **acceptance_criteria**:
    - `"talk"` appended to the `client` `linkedTypes` array (currently L89–96) and the `lead` `linkedTypes` array (currently L358–366)
    - `client` and `lead` schema `version` patch-bumped so the register import applies the change (version unchanged ⇒ import no-ops)
    - `contact` `linkedTypes` untouched (`email`, `calendar` only); no property, slug, or enum changes anywhere

## 2. Manifest widgets

- [x] 2.1 Mount `lead-deck`, `lead-talk`, `lead-forms` on LeadDetail
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-deck-leaf-widget-on-leaddetail`, `specs/collaboration-leaves/spec.md#requirement-talk-rooms-on-client-and-lead-detail`, `specs/collaboration-leaves/spec.md#requirement-forms-leaf-widget-on-leaddetail`
  - **files**: `src/manifest.json`
  - **acceptance_criteria**:
    - Three new `config.widgets` entries on the LeadDetail page: `lead-deck` (integrationId `deck`, title "Board", icon `BulletinBoard`), `lead-talk` (integrationId `talk`, title "Deal room", icon `Forum`), `lead-forms` (integrationId `forms`, title "Intake forms", icon `FormSelect`)
    - Layout rows appended below `lead-decisions` (gridY 19 + 4): `lead-talk` (0, 23, 8×4), `lead-deck` (8, 23, 4×4), `lead-forms` (0, 27, 12×4)
    - Body widgets only — `sidebar.tabs` stays audit-only
    - `npm run check:manifest` passes
  - **built 2026-11-13**: LeadDetail's body is one tab strip (`lead-panels`, board PqLead) since this change was written, and its `layout` holds only that strip. So the three widgets are tabs of the strip (Deal room, Board, Intake forms, before History) rather than grid rows; a grid row under the strip would render a second copy outside the board's anatomy. Still body widgets, and the sidebar stays audit-only.

- [x] 2.2 Mount `client-talk` on ClientDetail
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-talk-rooms-on-client-and-lead-detail`
  - **files**: `src/manifest.json`
  - **acceptance_criteria**:
    - `client-talk` widget (integrationId `talk`, title "Client room", icon `Forum`) + layout row appended below `client-notes` (currently gridY 23 + 4 ⇒ row at 0, 27, 12×4)
    - If `calendar-deepening` has landed first, the row is rebased below its `client-calendar` row instead (design R1)
  - **built 2026-11-13**: as on LeadDetail, ClientDetail's body is the `client-panels` tab strip (boards PqCustomer/PqOrganisation), so `client-talk` is a "Client room" tab before History instead of a grid row. `calendar-deepening` has not landed, so there is no row to rebase under.

- [x] 2.3 Record the remaining deliberate exclusions in page `_note`s
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-declared-linkedtypes-are-mounted-or-recorded-as-deliberate-exclusions`
  - **files**: `src/manifest.json`
  - **acceptance_criteria**:
    - LeadDetail/ClientDetail `_note`s name `flow` and `time-tracker` as excluded and `xwiki` as mounted app-level on `xwiki-knowledge`
    - TicketDetail `_note` names `deck` and `forms` as deferred exclusions
    - The stale "Generic Deck/Flow/Time/Knowledge/Forms leaves dropped" sentence in the LeadDetail `_note` is updated — deck and forms are now mounted as body widgets
  - **built 2026-11-13**: the exclusions are a dedicated `config._linkedTypesNote` on each page, each leaf type in backticks, which the conformance test reads. Measured against today's register, the list is longer than the spec's: `client` also declares `calendar` (owned by `calendar-deepening`), `forms` (mounted on the lead only) and `planninq-projects` (the client-projects list), and has `xwiki` as its Knowledge base sidebar tab; `ticket` also declares `email` and `calendar`, which TicketDetail does not mount. Each is recorded with its reason rather than mounted here.

## 3. Conformance test

- [x] 3.1 Declared-vs-mounted conformance unit test
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-declared-linkedtypes-are-mounted-or-recorded-as-deliberate-exclusions`
  - **files**: `tests/Unit/LinkedTypesConformanceTest.php`
  - **acceptance_criteria**:
    - Parses `lib/Settings/pipelinq_register.json` + `lib/Settings/register.d/*.json` for `client`/`contact`/`lead`/`ticket` `linkedTypes` and `src/manifest.json` for `integrationId` widgets and `_note` exclusion markers
    - Fails naming schema + leaf type + page on an unmounted, unrecorded declaration; passes on the post-change state
    - Prove it can fail: temporarily remove a `_note` marker locally and confirm a red run before finalising

## 4. Verification

- [x] 4.1 e2e coverage for the mounted widgets
  - **spec_ref**: `specs/collaboration-leaves/spec.md#requirement-deck-leaf-widget-on-leaddetail`, `specs/collaboration-leaves/spec.md#requirement-talk-rooms-on-client-and-lead-detail`, `specs/collaboration-leaves/spec.md#requirement-forms-leaf-widget-on-leaddetail`
  - **files**: `tests/e2e/`
  - **acceptance_criteria**:
    - Playwright asserts the "Board", "Deal room", "Intake forms" widgets render on LeadDetail and "Client room" on ClientDetail (widget presence + unavailable-state fallback when the NC app is absent on the CI instance)
    - Existing LeadDetail/ClientDetail e2e specs still pass (layout rows are appended, nothing moved)
  - Written, not yet run (needs a seeded instance): `tests/e2e/collaboration-leaves.spec.ts` seeds a client and a lead, opens the Deal room, Board and Intake forms tabs on LeadDetail and the Client room on ClientDetail, and expects each to render its widget or the unavailable state without a hard error.
  - Live pass 25 Nov 2026 (sandbox NC 34 + MariaDB + OpenRegister main, seeded with `tests/e2e/ci-seed.sh`): `collaboration-leaves.spec.ts` 2/2 passed, no retries (LeadDetail: Deal room, Board, Intake forms; ClientDetail: Client room). Deck and Forms were not installed, so their tabs rendered the unavailable state.

- [x] 4.2 Gates + live verification
  - **spec_ref**: all
  - **files**: —
  - **acceptance_criteria**:
    - `composer check:strict` green; hydra gates pass; `openspec validate leaf-integration-broadening --strict` clean
    - Live-verify on :8080 after register re-import: talk linkedTypes visible on the leaf's link surface for client + lead; all four widgets render
  - Live pass 25 Nov 2026 (same sandbox, after `api/settings/reimport`): all four widgets render (4.1); OpenRegister's link surface answers 200 for `talk`, `deck` and `forms` on a client and a lead (`GET /api/objects/pipelinq/{client|lead}/{id}/integrations/{id}`). Still open: OpenRegister reads `linkedTypes` only from a schema's `configuration.linkedTypes`, so the top-level `linkedTypes` lists on `client`, `lead` and `ticket` are not imported (stored schema: client none, lead `['mail']` from its `configuration`). Moving the lists into `configuration` is not a drop-in fix: OpenRegister validates every entry against the integration registry on each hydrate, and `planninq-projects` is only registered when planninq is installed. Gates part not run here.
  - Done 29 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main dc43417a): OpenRegister main now keeps the known ids of a `linkedTypes` list when one id's app is absent (`ConfigurationValidator::afterRefusal`), so the lists moved into `configuration.linkedTypes` on client, contact, lead (after its `mail`), ticket and billingTimeEntry; `LinkedTypesConformanceTest` reads them there and refuses a top-level list; LeadDetail's note records `mail` (the Mail app's own link). After `POST /api/settings/reimport` the stored schemas carry them (client: flow, time-tracker, xwiki, email, calendar, forms, talk; `planninq-projects` dropped with a warning because planninq is not installed), and OpenRegister built the link columns: client `_talk`, `_calendar`; lead `_talk`, `_deck`, `_mail`, `_calendar`; ticket `_deck`, `_calendar`; contact `_calendar`. Gates: `composer check:strict` same failing set as development (7 `DashboardWidgetLoadTest`, phpstan `CompanyRegistryHttp::$logger`; psalm needs PHP >= 8.3.16), hydra diff-check no new findings on touched lines (gates 23, 66, 96, 102, 119 fail the same on development); `openspec validate` is not installed in the sandbox.
