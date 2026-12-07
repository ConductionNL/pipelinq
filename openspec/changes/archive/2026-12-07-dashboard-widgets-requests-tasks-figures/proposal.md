# The Nextcloud Dashboard gets My requests, Open tasks and CRM figures

## Why
Board PqDashboardWidgets draws five pipelinq widgets on the Nextcloud Dashboard: Mijn leads, Mijn verzoeken, Open taken, Pijplijnsamenvatting and CRM-cijfers. The pixel pass of live-pipelinq-5 (7 Dec 2026, `PqDashboardWidgets: Mijn verzoeken, Open taken, CRM-cijfers widgets not built`) found three of them missing. The board's note says every widget reads the same source as My work, a row opens the request or task, and the line at the bottom opens the filtered list; a widget for a role the user does not have is not listed under Customize.

## What changes
- `MyRequestsWidget` (`pipelinq_my_requests_widget`, "My requests"): the open requests the user handles, by deadline, read from GET /api/worklist/items (lens tickets, sort deadline, kind request), five rows. A row says the request's number, client and how its deadline stands ("due today", "1 day left", "2 days overdue"); a request converted to a case says "converted to a case · in dossiq". It opens the ticket; the bottom line "All requests in my name" opens My work.
- `OpenTasksWidget` (`pipelinq_open_tasks_widget`, "Open tasks"): the user's open tasks that have a deadline, by deadline (overdue first), read from the same endpoint (lens tasks); tasks without a deadline are not listed. A row says how the deadline stands ("1 hour overdue", "today 16:00", a date). It opens the task; "All my tasks" opens the task list.
- `CrmFiguresWidget` (`pipelinq_crm_figures_widget`, "CRM figures"): clients (with new this month), open leads (with new this week), pipeline value (with the weighted forecast) and conversion over the quarter (with the change in points against the quarter before), from the analytics endpoints the pipelinq dashboard reads and OpenRegister list totals. A figure that cannot be read is a dash, never a zero. The widget is an `IConditionalWidget` offered only to a user with CRM privilege, the same check the analytics endpoints answer with.
- The three registrars are webpack entries named like the existing ones (`-l10nOnDemand`), registered by `DashboardRegistrar`; the new strings are in the en and nl catalogues.

## Out of scope
- The header link of every widget to the pipelinq dashboard (Nextcloud's `getUrl()`): the existing widgets return none either; the CRM figures widget carries the link as its bottom line.
- The "Zonder signalen" empty state of Mijn leads and the Pijplijnsamenvatting widget (existing widgets, not part of this gap).
- A live check on the Nextcloud Dashboard (no instance in this sandbox).
