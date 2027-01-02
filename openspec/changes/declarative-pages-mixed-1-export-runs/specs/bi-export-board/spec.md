## ADDED Requirements

### Requirement: The export run history is a declared index page
The system MUST declare `ExportRuns` (route `/export/runs`) in the manifest as a `type: "index"` page over the `exportRun` schema with no component of its own. It MUST list the runs newest start first, keep the tab strip over jobs, destinations and runs, open a run's detail page from a row, and offer Retry on a row only for a failed, partial or skipped run.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `ExportRuns` entry is read
- **THEN** its type is `index`, it names no component, and `ExportRunsView` is not registered

#### Scenario: Retry is offered only for runs that can be retried
- **GIVEN** the run list
- **WHEN** a row has status `failed`, `partial` or `skipped_overlap`
- **THEN** the row menu offers Retry, which posts to the run's retry endpoint and reads the list again
- **AND** a succeeded, running or pending run does not offer it
