# Export job pages as a manifest form page

`ExportJobNew` (`/export/jobs/new`) and `ExportJobDetail` (`/export/jobs/:id`) both mount the hand-written `ExportJobFormView`, which wraps `views/export/ExportJobForm.vue`. They become one manifest page of type `form` that creates or edits an `exportJob` record.

## What the form does today

- Plain fields: name, description, format (csv, parquet, jsonl), mode (full or incremental), watermark column (only for incremental), schedule as a cron expression, row filter, column allowlist.
- Source schemas: a multiple select over a fixed list (client, contact, lead, ticket, crmTask, product).
- Destination: a select over the `exportDestination` register objects, minus mail destinations.
- Delivery: either a destination, or mail. Mail shows a recipients picker that searches users and groups, and saving creates the mail destination that carries those recipients.
- The schedule field shows the cron expression in words, asked from the server while the user types, and for mail adds who it goes to.
- Edit mode has a Test run button that opens `ExportTestRunModal`.

## What the form page covers and what it lacks

Covered by `type: "form"` with `register` and `schema`: the plain fields, the two selects, `optionsFrom` for the destination select, `visibleWhen` for the watermark column and the recipients, and create versus edit from the route id.

Gaps to close in `@conduction/nextcloud-vue` or as a small app endpoint before the custom page can go:

1. A recipients picker over users and groups (the same search as `searchAssignees`).
2. Saving the mail destination as part of the submit, so the job points at it. Best as an app endpoint that takes the job and the recipients and writes both.
3. A field helper line that is the server's description of the cron expression (a `describeFrom` endpoint on a field).
4. A header action on the edit page that opens the test run.
5. The allowlist as a list field (today a comma separated string turned into an array).

## Plan

Build the gaps as stories in nextcloud-vue (one per gap), then declare the page and delete `ExportJobFormView`, `ExportJobForm.vue`, and the registry entry. Until then both routes stay `type: "custom"`, so no function is lost.
