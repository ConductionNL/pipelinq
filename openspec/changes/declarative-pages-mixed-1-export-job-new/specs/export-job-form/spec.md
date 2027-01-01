## MODIFIED Requirements

### Requirement: Export jobs are created and edited on a manifest form page

The pages `ExportJobNew` and `ExportJobDetail` SHALL be one manifest page of type `form` over the `exportJob` schema, creating a job on `/export/jobs/new` and editing it on `/export/jobs/:id`. Every field and action of the hand-written form SHALL stay reachable: name, description, source schemas, delivery (destination or mail with users and groups as recipients), format, mode with the watermark column for incremental, schedule with its description in words, row filter, column allowlist, and Test run on an existing job.

#### Scenario: A new job is created from the form page
@e2e exclude waits on the form page gaps listed in the proposal; tracked in story 6995.

- **GIVEN** the page `ExportJobNew` on `/export/jobs/new`
- **WHEN** it loads
- **THEN** the manifest declares it as a form page over the exportJob register, with the destination select, the dataset and field selection and the schedule, and `ExportJobFormView` is no longer a routed custom page

#### Scenario: An existing job opens in the same form
@e2e exclude waits on the form page gaps listed in the proposal; tracked in story 6995.

- **GIVEN** the page `ExportJobDetail` on `/export/jobs/:id`
- **WHEN** it loads
- **THEN** it is the same form page in edit mode and `ExportJobFormView` is no longer a routed custom page

#### Scenario: A job that does not exist
@e2e exclude waits on the form page gaps listed in the proposal; tracked in story 6995.

- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
