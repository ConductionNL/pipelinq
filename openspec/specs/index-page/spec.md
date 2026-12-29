# index-page Specification

## Purpose
Index pages in the board look: which list columns show first when the page is narrow, and which give way.

## Requirements

### Requirement: A board-look list starts with the columns that fit
A board-look list SHALL start with at most six data columns. Every other column it declares SHALL start hidden and stay available in the Columns menu.

#### Scenario: Website submissions
- WHEN a user opens the website submissions list
- THEN it shows when, title, reporter, organisation, source and status
- AND the page and the handler are offered in the Columns menu
@e2e exclude covered by tests/vitest/indexColumnsGiveWay.spec.js 'website submissions start without the page and the handler' (vitest): the shown columns are occurredAt, title, reporterName, reporterOrganisation, source and status; sourceUrl and assignee are declared and offered hidden

#### Scenario: Contracts
@e2e exclude covered in part by tests/vitest/indexColumnsGiveWay.spec.js ("contracts start without the billing period and name the number column briefly", vitest over the contracts list fragment): the contracts list shows exactly number, title, client, status, value per interval and end date. That the billing period is then offered in the Columns menu is not asserted by a test of its own
- WHEN a user opens the contracts list
- THEN it shows number, title, client, status, value per interval and end date
- AND the billing period is offered in the Columns menu

#### Scenario: Export jobs
- WHEN a user opens the export jobs list
- THEN the next run is offered in the Columns menu and not shown
@e2e exclude covered by tests/vitest/indexColumnsGiveWay.spec.js 'export jobs start without the next run, which the schedule column already says' (vitest): the nextRunAt column is declared hidden, so the Columns menu offers it and the list does not show it
