# dashboard Specification (delta)

## ADDED Requirements

### Requirement: The Nextcloud Dashboard lists my requests and my open tasks

Pipelinq MUST offer two Nextcloud Dashboard widgets that read the same source as My work (GET /api/worklist/items, sorted by deadline), as board PqDashboardWidgets draws them. "My requests" MUST list at most five open requests the signed-in user handles, each with its title, number, client and how its deadline stands (overdue by days, due today, or days left); a request converted to a case MUST say so and that it lives in dossiq. "Open tasks" MUST list at most five of the user's open tasks that have a deadline, overdue first, each with how its deadline stands (hours overdue within a day, days overdue after it, today with its time, or its date); a task without a deadline MUST NOT be listed. A row MUST open the request or task, and the line at the bottom MUST open the user's full list (My work, the task list).

#### Scenario: Pieter sees his requests by deadline
@e2e exclude unit; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js covers the read, the rows and the links (no live Nextcloud Dashboard in the build sandbox)

- GIVEN request PQ-2026-0417 of Sanne de Vries is due today and assigned to Pieter
- WHEN Pieter opens the Nextcloud Dashboard with "My requests" chosen under Customize
- THEN the widget lists it with "PQ-2026-0417 · Sanne de Vries · due today"
- AND clicking it opens the ticket

#### Scenario: A task without a deadline is not listed
@e2e exclude unit; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js

- GIVEN Pieter has one open task due an hour ago and one without a deadline
- WHEN the "Open tasks" widget reads his work
- THEN it lists only the first, saying "1 hour overdue"

### Requirement: The Nextcloud Dashboard shows the CRM figures to whoever may see them

Pipelinq MUST offer a "CRM figures" Nextcloud Dashboard widget with four figures, as board PqDashboardWidgets draws them: clients (with the number added this month), open leads (with the number new this week), pipeline value (with the weighted forecast) and conversion over the quarter (with its change in whole points against the quarter before). The figures MUST come from the same analytics the pipelinq dashboard reads; a figure that cannot be read MUST show a dash, never a zero. The widget MUST be offered only to a user the analytics endpoints answer (CRM privilege): for anyone else it is not listed under Customize. Its bottom line MUST open the pipelinq dashboard.

#### Scenario: A sales manager sees the figures
@e2e exclude unit; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js and tests/Unit/Dashboard/CrmFiguresWidgetTest.php

- GIVEN 412 clients of which 18 were added this month, 11 open leads worth € 286.000 (weighted € 142.900), and a conversion of 28% this quarter against 23% the quarter before
- WHEN a user with CRM privilege opens the widget
- THEN it shows Clients 412 "+18 this month", Open leads 11, Pipeline value € 286.000 "weighted € 142.900" and Conversion 28% "quarter, +4 points"

#### Scenario: A colleague without CRM privilege is not offered the widget
@e2e exclude unit; tests/Unit/Dashboard/CrmFiguresWidgetTest.php

- GIVEN a KCC agent without CRM privilege
- WHEN they open Customize on the Nextcloud Dashboard
- THEN "CRM figures" is not listed
