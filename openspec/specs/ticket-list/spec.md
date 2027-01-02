# ticket-list Specification

## Purpose
How the tickets list keeps and shares saved views.

## Requirements

### Requirement: A saved view of the tickets list can be shared

The tickets list SHALL let a reader save the current filters as a view and SHALL offer, while one of the reader's own views is open, "Share: {name}" in the toolbar, opening the saved-view share dialog (people and groups, may use or may update), the same dialog dossiq's case list uses.

#### Scenario: Klachten deze week
@e2e exclude covered in part by tests/vitest/ticketsShareSavedView.spec.js 'saves views and shares the open one from the toolbar' (vitest): the Tickets page turns on saved views and the saved-view share (allowSavedViews, savedViewShare) for the pipelinq ticket schema; turning either off fails it. Not covered: the toolbar button reading "Delen: Klachten deze week" and the dialog titled "Weergave delen: Klachten deze week", which come from nextcloud-vue's saved-view share and need a rendered page; the Dutch strings are in l10n/nl.js.

- GIVEN Pieter saved the tickets list filtered on complaints received this week as "Klachten deze week"
- WHEN he opens that view
- THEN the toolbar shows "Delen: Klachten deze week" beside "Weergave opslaan"
- AND the button opens "Weergave delen: Klachten deze week"
