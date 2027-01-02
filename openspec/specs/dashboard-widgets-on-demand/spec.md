# dashboard-widgets-on-demand Specification

## Purpose
pipelinq's Nextcloud Dashboard widgets load their code only when the Dashboard draws one of them, so a Dashboard without pipelinq widgets pays nothing for them.

## Requirements

### Requirement: A Dashboard without pipelinq widgets loads none of their code

pipelinq's Nextcloud Dashboard widgets SHALL load Vue, pinia, their
components, nextcloud-vue and the library stylesheet only when the Dashboard
draws a pipelinq widget. The scripts every Dashboard loads for them SHALL only
register the widget ids with `OCA.Dashboard`.

#### Scenario: No pipelinq widget on the layout loads no widget code
@e2e exclude covered by tests/vitest/dashboardWidgetEntries.spec.js ("imports nothing heavy itself, so a Dashboard that does not show the widget loads none of it", vitest over the entry script): the script every Dashboard loads for the widgets imports neither Vue, pinia, nextcloud-vue nor the widget app, and loads nothing until the widget is drawn; importing Vue in it fails the case. Watching the network of a real Dashboard stays a browser concern.

- **GIVEN** a user whose Dashboard layout holds no pipelinq widget
- **WHEN** the Dashboard loads
- **THEN** pipelinq-shared-nc-vue.js, pipelinq-shared-vendor.js and css/nextcloud-vue.css are not requested

#### Scenario: A pipelinq widget on the layout loads its code once
@e2e exclude covered by tests/vitest/dashboardWidgetEntries.spec.js ("registers the widget id and mounts the component on callback" and "links the library stylesheet once for two widgets", vitest over the entry script): drawing a widget loads its component once, mounts it with its title, and links the library stylesheet once however many widgets are drawn; linking it on every draw fails the second case.

- **GIVEN** a user whose Dashboard layout holds the my leads widget
- **WHEN** the Dashboard draws it
- **THEN** its component loads, the library stylesheet is linked once, and the widget renders as before

### Requirement: A Dashboard without pipelinq widgets loads no pipelinq translations

The scripts every Dashboard loads for pipelinq's widgets SHALL be added without
pipelinq's translation catalogue. The catalogue in the page's language SHALL
load once, before the first pipelinq widget the Dashboard draws is mounted.

#### Scenario: No pipelinq widget on the layout loads no translations
@e2e exclude covered by tests/vitest/dashboardWidgetEntries.spec.js ("asks no catalogue until a widget is drawn, then once, before it mounts" and "imports nothing heavy itself, so a Dashboard that does not show the widget loads none of it", vitest): no catalogue is requested until a pipelinq widget is drawn. That a real Dashboard page never requests nl.js for a layout without such a widget is not asserted in a browser

- **GIVEN** a Dutch user whose Dashboard layout holds no pipelinq widget
- **WHEN** the Dashboard loads
- **THEN** `apps/pipelinq/l10n/nl.js` is not requested

#### Scenario: A pipelinq widget on the layout loads its translations once
@e2e exclude covered by tests/vitest/dashboardWidgetEntries.spec.js ("asks no catalogue until a widget is drawn, then once, before it mounts", "reads the catalogue next to the entry, in the page language, with its cache key" and "asks no catalogue the page already holds", vitest): the catalogue of the page language is requested once, before the widget mounts. That the widget then shows its Dutch texts is not asserted by a test of its own

- **GIVEN** a Dutch user whose Dashboard layout holds the my leads widget
- **WHEN** the Dashboard draws it
- **THEN** `apps/pipelinq/l10n/nl.js` is requested once, before the widget mounts, and the widget shows its Dutch texts

#### Scenario: The catalogue does not load
@e2e exclude covered by dashboardWidgetEntries.spec.js::mounts in English when the catalogue does not load (vitest): a registered pipelinq widget whose catalogue script fails to load (onerror) still mounts its component.

- **GIVEN** the catalogue answers with an error
- **WHEN** the Dashboard draws a pipelinq widget
- **THEN** the widget mounts with its English texts
