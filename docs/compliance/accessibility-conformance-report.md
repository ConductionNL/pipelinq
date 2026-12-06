<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.
-->

# Accessibility conformance report

This report says, per WCAG 2.1 level A and AA success criterion, how far the pipelinq back office meets it and how that was decided.
WCAG 2.1 AA is what EN 301 549 clause 9 requires for web content, so a procurement officer can check a tender requirement against it row by row.
The evidence for every row is in the [audit record of 30 November 2026](wcag-audit-2026-11-30.md).

## Product and audit

| Item | Value |
|------|-------|
| Product | pipelinq back office, the Nextcloud app at `/apps/pipelinq` |
| Version | 0.5.55 (development at commit `fdb0bf5`) |
| Platform | Nextcloud 34.0.6, OpenRegister |
| Standard | WCAG 2.1 level AA (EN 301 549 clause 9) |
| Audit date | 30 November 2026 |
| Method | WCAG-EM: an axe-core sweep, a keyboard-only walk, viewport checks and inspection. The screen reader pass (NVDA and Orca) is still open |
| Sample | Dashboard, KccWerkplek, MyWork, Queue, Tickets, TicketDetail, Clients, ClientDetail, Contacts, ContactDetail, Leads, LeadDetail, Pipeline, Tasks, and the create and edit dialogs of a client and a ticket |

The resident portal is not part of this report.
Nextcloud's own header, app menu and skip links are third party (Nextcloud 34.0.6); where they decide a criterion, the row says so.

## Conformance levels

- **Supports**: the criterion is met on every sampled page.
- **Partially supports**: it is met on some sampled pages and not on others.
- **Does not support**: it is not met on the sampled pages.
- **Not applicable**: nothing in the back office is covered by it.
- **Not evaluated**: nobody checked it yet. This report never writes "Supports" for a criterion nobody checked.

Methods: A = axe-core sweep, K = keyboard-only walk, V = viewport checks (reflow, zoom, text spacing), I = inspection.

## Summary

| Level | Criteria |
|-------|----------|
| Supports | 22 |
| Partially supports | 4 |
| Does not support | 1 |
| Not applicable | 7 |
| Not evaluated | 16 |
| Total | 50 |

pipelinq does not yet fully meet WCAG 2.1 AA.

## Known issues

| Criterion | What fails | Fixed by |
|-----------|------------|----------|
| 1.4.3 Contrast (minimum) | A related-objects link on the contact page has too little contrast | [#4425](https://github.com/ConductionNL/pipelinq/issues/4425) |
| 1.4.10 Reflow | Five pages scroll sideways on a narrow screen, and the contact page cuts off its title | [#4426](https://github.com/ConductionNL/pipelinq/issues/4426) |
| 2.4.2 Page titled | Every page has the same browser title | [#4429](https://github.com/ConductionNL/pipelinq/issues/4429) |
| 2.5.3 Label in name | The lead score badge and the pipeline column totals do not say their visible text | [#4427](https://github.com/ConductionNL/pipelinq/issues/4427) |
| 4.1.2 Name, role, value | A client field on the Werkplek has no label, a menu on the client page and the pipeline cards are announced wrongly | [#4428](https://github.com/ConductionNL/pipelinq/issues/4428) |

## Per criterion

| Criterion | Level | Conformance | Method | Remarks |
|-----------|-------|-------------|--------|---------|
| 1.1.1 Non-text content | A | Supports | A, I | The screen reader pass is still open. |
| 1.2.1 Audio-only and video-only (prerecorded) | A | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.2.2 Captions (prerecorded) | A | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.2.3 Audio description or media alternative (prerecorded) | A | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.2.4 Captions (live) | AA | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.2.5 Audio description (prerecorded) | AA | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.3.1 Info and relationships | A | Supports | A, I |  |
| 1.3.2 Meaningful sequence | A | Supports | K, I | The screen reader pass is still open. |
| 1.3.3 Sensory characteristics | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 1.3.4 Orientation | AA | Supports | V |  |
| 1.3.5 Identify input purpose | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 1.4.1 Use of color | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 1.4.2 Audio control | A | Not applicable | I | Nothing in the back office this criterion applies to. |
| 1.4.3 Contrast (minimum) | AA | Partially supports | A | Fails on ContactDetail. Fixed by [#4425](https://github.com/ConductionNL/pipelinq/issues/4425). |
| 1.4.4 Resize text | AA | Supports | V |  |
| 1.4.5 Images of text | AA | Supports | I |  |
| 1.4.10 Reflow | AA | Partially supports | V | Fails on TicketDetail, ClientDetail, Contacts, ContactDetail, Leads. Fixed by [#4426](https://github.com/ConductionNL/pipelinq/issues/4426). |
| 1.4.11 Non-text contrast | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 1.4.12 Text spacing | AA | Not evaluated | V | Not checked in this audit; see the audit record. |
| 1.4.13 Content on hover or focus | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 2.1.1 Keyboard | A | Supports | K, I |  |
| 2.1.2 No keyboard trap | A | Supports | K |  |
| 2.1.4 Character key shortcuts | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 2.2.1 Timing adjustable | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 2.2.2 Pause, stop, hide | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 2.3.1 Three flashes or below threshold | A | Supports | I |  |
| 2.4.1 Bypass blocks | A | Supports | K | Provided by Nextcloud (third party). |
| 2.4.2 Page titled | A | Does not support | I | Fails on all 14. Fixed by [#4429](https://github.com/ConductionNL/pipelinq/issues/4429). |
| 2.4.3 Focus order | A | Supports | K |  |
| 2.4.4 Link purpose (in context) | A | Supports | A, I |  |
| 2.4.5 Multiple ways | AA | Supports | I |  |
| 2.4.6 Headings and labels | AA | Supports | I |  |
| 2.4.7 Focus visible | AA | Supports | K |  |
| 2.5.1 Pointer gestures | A | Supports | I |  |
| 2.5.2 Pointer cancellation | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 2.5.3 Label in name | A | Partially supports | A | Fails on Leads, Pipeline. Fixed by [#4427](https://github.com/ConductionNL/pipelinq/issues/4427). |
| 2.5.4 Motion actuation | A | Not applicable | I | Nothing in the back office this criterion applies to. |
| 3.1.1 Language of page | A | Supports | A, I |  |
| 3.1.2 Language of parts | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 3.2.1 On focus | A | Supports | K |  |
| 3.2.2 On input | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 3.2.3 Consistent navigation | AA | Supports | I |  |
| 3.2.4 Consistent identification | AA | Supports | I |  |
| 3.3.1 Error identification | A | Not evaluated | I | Not checked in this audit; see the audit record. |
| 3.3.2 Labels or instructions | A | Supports | A, I |  |
| 3.3.3 Error suggestion | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 3.3.4 Error prevention (legal, financial, data) | AA | Not evaluated | I | Not checked in this audit; see the audit record. |
| 4.1.1 Parsing | A | Supports | I | Always met for HTML under the WCAG 2.1 errata. |
| 4.1.2 Name, role, value | A | Partially supports | A | Fails on Dashboard, KccWerkplek, ClientDetail, Pipeline. Fixed by [#4428](https://github.com/ConductionNL/pipelinq/issues/4428). |
| 4.1.3 Status messages | AA | Not evaluated | A, I | Not checked in this audit; see the audit record. |

## Next audit

The audit is repeated for every minor release, and at least every three years (design D6).
The next one adds the NVDA and Orca pass and rechecks the five known issues.
