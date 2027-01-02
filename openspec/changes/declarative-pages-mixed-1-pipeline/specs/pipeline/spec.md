## ADDED Requirements

### Requirement: The pipeline board is a view of the Leads page

The pipeline board SHALL be the board view of the Leads index page, opened by the Pipeline menu entry with
`?_view=board`, and SHALL NOT be a `type: "custom"` page or a second index page over `lead`.

#### Scenario: The page is declared

- **GIVEN** the manifest
- **WHEN** the app loads it
- **THEN** there is no `Pipeline` page, the Leads page offers the board view, and the Pipeline menu entry opens Leads with `_view=board`
- **AND** the header actions Download and New lead are those of the Leads page

#### Scenario: The columns are the stages of the chosen pipeline
@e2e exclude covered by the manifest assertion in tests/vitest/pipelinePageManifest.spec.js; the board drawing is the library's CnBoardView, tested in nextcloud-vue.

- **GIVEN** the Leads page in board view
- **WHEN** a pipeline is chosen in the selector
- **THEN** the board has one column per stage of that pipeline, in stage order, closed stages folded
- **AND** a stage with a limit shows "count / limit"
