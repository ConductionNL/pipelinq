<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.
-->

# WCAG-EM audit of the back office, 30 November 2026

This is the audit record behind the [accessibility conformance report](accessibility-conformance-report.md).
It follows the five WCAG-EM steps: scope, explore, sample, evaluate, report.
Every WCAG 2.1 level A and AA success criterion has one row below, with its result, the method that decided it, the pages it was checked on and what was found.
A criterion nobody could decide says "not evaluated". It does not say "pass".

## 1. Scope

| Item | Value |
|------|-------|
| Product | pipelinq back office (the Nextcloud app at `/apps/pipelinq`), not the resident portal |
| Version | pipelinq development at commit `fdb0bf5` (0.5.55), with nextcloud-vue as locked in `package-lock.json` |
| Platform | Nextcloud 34.0.6 on MariaDB, OpenRegister main at `bf7f5b90` |
| Target | WCAG 2.1 level AA, which is EN 301 549 clause 9 |
| Data | the pipelinq demo seed, plus one client, contact, ticket and lead seeded by the audit (`tests/e2e/helpers/backofficeSample.ts`) |
| Browser | Chromium (Playwright), 1280 x 720, English user interface |
| Date | 30 November 2026 |

Out of scope: Nextcloud's own header, app menu, unified search and skip links.
They are third party (Nextcloud 34.0.6) and are reported as such where they decide a criterion.

## 2. Sample

The fourteen pages a KCC employee or account manager uses every day (design D2), plus four dialogs:

Dashboard (`/`), KccWerkplek (`/werkplek`), MyWork, Queue, Tickets, TicketDetail, Clients, ClientDetail, Contacts, ContactDetail, Leads, LeadDetail, Pipeline, Tasks; the create and edit dialogs of a client and of a ticket.

## 3. Methods

| Code | Method | What it decides |
|------|--------|-----------------|
| A | axe-core 4.14.1, tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, scoped to `#content-vue` and once on the whole document | the rules axe can decide; "needs review" results are listed, not counted as a pass |
| K | keyboard-only walk: Tab from the top of the document until focus returns to the first stop, on every sample page; every stop recorded with whether its focus is visibly marked (outline, box shadow or `:focus-visible`); in each dialog, 40 Tab presses and Escape | 2.1.1, 2.1.2, 2.4.3, 2.4.7, 3.2.1 |
| V | viewport checks: 320 x 640 CSS px (reflow), 640 x 360 (the 1280 x 720 page at 200%), and the WCAG 1.4.12 text spacing injected as a style sheet | 1.3.4, 1.4.4, 1.4.10, 1.4.12 |
| I | inspection of the rendered pages, their screenshots and the source | criteria about content and consistency |
| SR | screen reader pass with NVDA (Windows) and Orca (Linux) | **not done in this audit**, see section 6 |

## 4. Summary

| Result | Criteria |
|--------|----------|
| Pass | 22 |
| Fail | 5 |
| Not applicable | 7 |
| Not evaluated | 16 |
| Total | 50 |

The five failures each have an issue: [#4425](https://github.com/ConductionNL/pipelinq/issues/4425) (1.4.3), [#4426](https://github.com/ConductionNL/pipelinq/issues/4426) (1.4.10), [#4427](https://github.com/ConductionNL/pipelinq/issues/4427) (2.5.3), [#4428](https://github.com/ConductionNL/pipelinq/issues/4428) (4.1.2) and [#4429](https://github.com/ConductionNL/pipelinq/issues/4429) (2.4.2).
No open change covered any of them on the audit date.

## 5. Results per criterion

| Criterion | Level | Result | Method | Pages | Finding |
|-----------|-------|--------|--------|-------|---------|
| 1.1.1 Non-text content | A | Pass | A, I | all 14, 4 dialogs | axe `image-alt`, `svg-img-alt` and `button-name` pass; icon-only buttons carry a name. Whether each name is meaningful when read aloud is part of the open screen reader pass. |
| 1.2.1 Audio-only and video-only (prerecorded) | A | Not applicable | I | all | No audio or video in the sample. |
| 1.2.2 Captions (prerecorded) | A | Not applicable | I | all | No video in the sample. |
| 1.2.3 Audio description or media alternative (prerecorded) | A | Not applicable | I | all | No video in the sample. |
| 1.2.4 Captions (live) | AA | Not applicable | I | all | No live media in the sample. |
| 1.2.5 Audio description (prerecorded) | AA | Not applicable | I | all | No video in the sample. |
| 1.3.1 Info and relationships | A | Pass | A, I | all 14, 4 dialogs | One `h1` per page, sections under `h2`; tables use header cells; form fields in the four dialogs have labels (axe `label` passes there). The unlabeled Werkplek select is counted under 4.1.2. |
| 1.3.2 Meaningful sequence | A | Pass | K, I | all 14 | The Tab order follows the visual order: navigation, page header, then the widgets left to right, top to bottom. The reading order of a screen reader is part of the open pass. |
| 1.3.3 Sensory characteristics | A | Not evaluated | I | KccWerkplek | The Werkplek panels say "Choose a client next to the panel". Whether that instruction also names the control by its label was not checked. |
| 1.3.4 Orientation | AA | Pass | V | all 14 | Pages render in portrait (320 x 640) and landscape (640 x 360); no orientation lock. |
| 1.3.5 Identify input purpose | AA | Not evaluated | I | ClientCreate, ClientEdit | The `autocomplete` tokens on personal data fields (name, email, phone, address) were not checked. |
| 1.4.1 Use of color | A | Not evaluated | I | Leads, Pipeline, Queue | Score bands and status chips use colour next to text; not checked chip by chip. |
| 1.4.2 Audio control | A | Not applicable | I | all | No audio plays. |
| 1.4.3 Contrast (minimum) | AA | **Fail** | A | ContactDetail; review needed on MyWork, Queue, Tickets, Clients, Contacts, Pipeline, Tasks, ClientEdit, TicketEdit | The related-objects link (`.cn-related-objects-widget__link`) on ContactDetail is #ededed on white, 1.17:1. axe could not decide 1 to 12 nodes per listed page. Issue [#4425](https://github.com/ConductionNL/pipelinq/issues/4425). |
| 1.4.4 Resize text | AA | Pass | V | all 14 | At 200% (a 640 x 360 viewport) no page scrolls sideways and no content is lost. |
| 1.4.5 Images of text | AA | Pass | I | all 14 | No images of text; the logo is exempt. |
| 1.4.10 Reflow | AA | **Fail** | V | TicketDetail, ClientDetail, Contacts, ContactDetail, Leads | At 320 CSS px the app's `main` scrolls sideways on these five pages; on ContactDetail the title and breadcrumb are cut off. Data tables are exempt, the detail page header is not. Issue [#4426](https://github.com/ConductionNL/pipelinq/issues/4426). |
| 1.4.11 Non-text contrast | AA | Not evaluated | I | all 14 | The focus outline is present on every stop (2.4.7); its contrast and the contrast of input borders were not measured. |
| 1.4.12 Text spacing | AA | Not evaluated | V | all 14 | With the WCAG spacing applied, 0 to 11 elements per page have hidden overflow and wider text than box (most on ContactDetail and LeadDetail). Most are visually hidden labels of icon buttons and table header cells, which do not lose visible text. The check could not tell those from a real clip, so it decides nothing. |
| 1.4.13 Content on hover or focus | AA | Not evaluated | I | Pipeline, Leads | Tooltips were not checked for dismissal and hover persistence. |
| 2.1.1 Keyboard | A | Pass | K, I | all 14, 4 dialogs | Tab reaches every control in the content root (37 to 114 stops per page) and every dialog control. A Pipeline card moves to another stage with its "Move to stage" action instead of dragging. |
| 2.1.2 No keyboard trap | A | Pass | K | all 14, 4 dialogs | On every page Tab cycles back to the first stop. Focus stays inside an open dialog (0 of 40 Tab presses left it) and the dialog closes with its close button. Escape closed both create dialogs; in both edit dialogs, after 40 Tab presses, it did not. That is not a trap, but see section 7. |
| 2.1.4 Character key shortcuts | A | Not evaluated | I | all | Nextcloud and nextcloud-vue register keyboard shortcuts; which single-key ones are active in pipelinq was not checked. |
| 2.2.1 Timing adjustable | A | Not evaluated | I | Queue, KccWerkplek | No time limit seen in the sample; the Nextcloud session timeout is third party. Not checked deliberately. |
| 2.2.2 Pause, stop, hide | A | Not evaluated | I | Queue, KccWerkplek | Whether auto-refreshing widgets can be paused was not checked. |
| 2.3.1 Three flashes or below threshold | A | Pass | I | all 14 | Nothing flashes. |
| 2.4.1 Bypass blocks | A | Pass | K | all 14 | "Skip to main content" and "Skip to app navigation" are the first two stops (Nextcloud, third party). |
| 2.4.2 Page titled | A | **Fail** | I | all 14 | Every page is titled "Pipelinq - Nextcloud"; no page names itself or its record. Issue [#4429](https://github.com/ConductionNL/pipelinq/issues/4429). |
| 2.4.3 Focus order | A | Pass | K | all 14, 4 dialogs | Focus order follows the layout; opening a dialog moves focus into it. |
| 2.4.4 Link purpose (in context) | A | Pass | A, I | all 14 | axe `link-name` passes; short links such as "Answer it" and "All 26" sit in a titled widget that gives their purpose. |
| 2.4.5 Multiple ways | AA | Pass | I | all | App navigation, the index search on every list page and Nextcloud's unified search. |
| 2.4.6 Headings and labels | AA | Pass | I | all 14 | Headings name their section; list pages repeat the page name as the table heading. |
| 2.4.7 Focus visible | AA | Pass | K | all 14 | Every one of the 822 focus stops in the content root was visibly marked. |
| 2.5.1 Pointer gestures | A | Pass | I | Pipeline | Dragging a card has the single-pointer "Move to stage" action as an alternative. |
| 2.5.2 Pointer cancellation | A | Not evaluated | I | all | Not checked. |
| 2.5.3 Label in name | A | **Fail** | A | Leads, Pipeline | The lead score badge and the four column total buttons ("Show product breakdown for …") do not contain their visible text in their accessible name. Issue [#4427](https://github.com/ConductionNL/pipelinq/issues/4427). |
| 2.5.4 Motion actuation | A | Not applicable | I | all | No motion input. |
| 3.1.1 Language of page | A | Pass | A, I | all 14 | `lang` matches the user's language (`en` in this run). |
| 3.1.2 Language of parts | AA | Not evaluated | I | all | Records hold user-entered Dutch text in an English interface; whether that needs marking was not decided. |
| 3.2.1 On focus | A | Pass | K | all 14 | No stop of the Tab walk changed the page or opened anything. |
| 3.2.2 On input | A | Not evaluated | I | 4 dialogs | Selecting values was not tested for unexpected context changes. |
| 3.2.3 Consistent navigation | AA | Pass | I | all 14 | The same app navigation in the same order on every page. |
| 3.2.4 Consistent identification | AA | Pass | I | all 14 | Edit, Actions and the record links have the same name and icon on every page. |
| 3.3.1 Error identification | A | Not evaluated | I | 4 dialogs | No invalid form was submitted. |
| 3.3.2 Labels or instructions | A | Pass | A, I | 4 dialogs, KccWerkplek | Every field shows a visible label; the Werkplek client select's missing programmatic label is counted under 4.1.2. |
| 3.3.3 Error suggestion | AA | Not evaluated | I | 4 dialogs | No invalid form was submitted. |
| 3.3.4 Error prevention (legal, financial, data) | AA | Not evaluated | I | Leads | Quotes and payments are outside the sample. |
| 4.1.1 Parsing | A | Pass | I | all | Satisfied for HTML content by the WCAG 2.1 errata of 2023. |
| 4.1.2 Name, role, value | A | **Fail** | A | Dashboard, KccWerkplek, ClientDetail, Pipeline | The Client select of nextcloud-vue's `CnInteractionFormWidget` has no label; a ClientDetail header control has `aria-expanded` on a role that does not allow it; Pipeline cards are focusable and hold focusable controls. Issue [#4428](https://github.com/ConductionNL/pipelinq/issues/4428). |
| 4.1.3 Status messages | AA | Not evaluated | A, I | all 14 | Every page has live regions (2 to 13); whether saves and errors are announced needs the screen reader pass. |

## 6. Not done: the screen reader pass

Design D2 asks for a manual pass with NVDA on Windows and Orca on Linux.
This audit ran in a cloud sandbox with no desktop session, so neither screen reader could run.
The rows that depend on it say so; the criteria it would decide are 1.3.3, 4.1.3 and parts of 1.1.1, 1.3.1 and 1.3.2.
Until that pass is recorded, the conformance report marks those rows "not evaluated".

## 7. Notes for the automated suite

- The back office sweeps need the first-time setup done. Without a reporting currency the required setup wizard covers the app and `#content-vue` is empty, so `backoffice-axe.spec.ts` passed 14 of 14 on an empty page. With the setup done, it finds the violations above. Later the same day the sweep was made to wait for each page's widgets to finish loading (it had run on half-rendered pages, so the ClientDetail finding came and went between runs), the score badge, stage totals and board cards were fixed (#4465, #4467), and the two findings that remain, both in shared components, were put on `tests/e2e/a11y-known-issues.json` with their issues (#4472): the note composer on ClientDetail (#4428) and the related-objects link on ContactDetail (#4425).
- `backoffice-keyboard.spec.ts` reported controls "Tab never reaches" on Dashboard and ContactDetail in single runs. The Tab walk of this audit reached them; the widget panels re-render while the walk runs, which changes the paths the spec compares.
- In both edit dialogs, Escape after 40 Tab presses did not close the dialog. The focus was then inside a field (for example an open select) that handles Escape itself. A repeat from the dialog's first field is needed before this counts as a finding.
