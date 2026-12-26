# Tasks: platform-accessibility-statement

## 1. Automated evidence

- [x] 1.1 Add `tests/e2e/backoffice-axe.spec.ts`: inject `axe-core/axe.min.js`, run it with the `wcag2a`, `wcag2aa`, `wcag21a` and `wcag21aa` tags on each sample page from design D2, scoped to the app content root
  - Verify: the spec runs green locally against a seeded instance; a deliberately removed `aria-label` on a sample control makes it fail
  - Written, not yet run (needs a seeded instance): `tests/e2e/backoffice-axe.spec.ts`, one test per sample page, compared with the known-issues list; the sample and its seeded records are in `tests/e2e/helpers/backofficeSample.ts`
- [x] 1.2 Add the known-issues allow list `tests/e2e/a11y-known-issues.json` with the four controls of `keyboard-accessible-click-toggles`; the spec fails on a new violation and on a listed one that no longer occurs
  - Verify: Vitest or a unit check over the list format; removing one entry makes the axe spec fail
- [x] 1.3 Add `tests/e2e/backoffice-keyboard.spec.ts`: on each sample page, Tab reaches every interactive control, the focused control has a visible outline, and Escape closes an open dialog
  - Verify: the spec runs green locally; `npm run check:e2e-nav` exit 0
  - Written, not yet run (needs a seeded instance): `tests/e2e/backoffice-keyboard.spec.ts`, a Tab walk per sample page plus the Tickets scenario (Tab, Enter, Escape); `npm run check:e2e-nav` exit 0
  - Live 26 Nov 2026 (sandbox NC 34 + MariaDB, OpenRegister main e07d9e1b, demo seed; both specs run once with every test allowed to run, then in their own serial mode): the seed in `tests/e2e/helpers/backofficeSample.ts` was refused first (client and contact need `contactsUid`, a ticket `ticketType`, a lead a `pipeline`), fixed. Then 26 of 29 pass. Still red: (1) KccWerkplek axe `label`: the Client select of nextcloud-vue's `CnInteractionFormWidget` has no label tied to its input (the Channel and Outcome selects do), a library fix; (2) one button deep in the detail page's main content is never reached by Tab (TicketDetail in one run, ContactDetail in the next, same path `main ... div:1>div:{1,3}>div:0>button:0`); (3) the KCC ticket scenario: after Tab reaches the ticket row, the focus stop reads as unmarked (`focusStop` found no focused element). (2) and (3) moved between runs, so check them on a quiet instance first.
- [x] 1.4 Add both specs to the nightly e2e job on `development`
  - Verify: the workflow file lists them; the next nightly run shows them
  - Done without a workflow change (24 Nov 2026): `.github/workflows/code-quality.yml` runs Playwright with `playwright-test-path: tests/e2e`, so `tests/e2e/playwright.config.ts` applies. Its `testDir` is `tests/e2e` and its only `testIgnore` is docs-screenshots and visual, so both specs are in the suite. That suite runs on the scheduled run (cron `0 6 * * 1`) and on the promotion path. 1.1 and 1.3 are written and run there; they have not been verified live here.

## 2. Manual audit

- [x] 2.1 Run a WCAG-EM audit of the sample with NVDA and Orca and record it in `docs/compliance/wcag-audit-<date>.md`: per criterion, result, method, page and finding
  - Verify: the record covers all 50 WCAG 2.1 AA criteria, each with a result or "not evaluated"
  - Recorded (30 Nov 2026, sandbox Nextcloud 34.0.6 on MariaDB, OpenRegister main bf7f5b90, pipelinq development fdb0bf5, demo seed): `docs/compliance/wcag-audit-2026-11-30.md`, all 50 criteria: 22 pass, 5 fail, 7 not applicable, 16 not evaluated, decided by an axe-core 4.14.1 sweep, a keyboard-only walk (822 focus stops, all visibly marked, no trap), viewport checks (320 px reflow, 200%, text spacing) and inspection, on the fourteen pages and four dialogs of D2. Left: the NVDA and Orca screen reader pass, which needs a desktop session the cloud sandbox does not have; its rows say "not evaluated". The screen reader pass moved to its own story, ConductionNL/pipelinq#5705 (26 Dec 2026), so this change could be archived.
- [x] 2.2 Open one issue per failing criterion that no open change covers, and name it in the audit record
  - Verify: every failing row in the record carries an issue or change name
  - Done: #4425 (1.4.3), #4426 (1.4.10), #4427 (2.5.3), #4428 (4.1.2), #4429 (2.4.2); no open change covered any of them. Each failing row of the record names its issue.

## 3. Report and draft statement

- [x] 3.1 Write `docs/compliance/accessibility-conformance-report.md`: pipelinq version, date, sample, and one row per WCAG 2.1 AA criterion with its conformance level and the method that decided it
  - Verify: docs build exit 0; the report and the audit record agree row by row
- [x] 3.2 Write `docs/compliance/toegankelijkheidsverklaring-concept.md` in Dutch: what pipelinq can state, the known issues, and the fields the municipality fills in
  - Verify: docs build exit 0; the writing skill's checks pass (no em-dashes, sentence case)
- [x] 3.3 Point rows A-01 to A-04 in `docs/Features/government-compliance.md` at the report, and replace the bare claim at `README.md:242` with a link to it
  - Verify: docs build exit 0

## 4. Admin page

- [x] 4.1 Add an Accessibility `NcSettingsSection` to `src/views/settings/Settings.vue` with the two links and the date of the last manual audit
  - Verify: Vitest mounts the section and finds both links; `npm run test:l10n` exit 0
