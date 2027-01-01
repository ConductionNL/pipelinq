## ADDED Requirements

### Requirement: The Pipeline page is a declared index, not a custom view

The `Pipeline` page SHALL be a manifest page of type `index` over the `lead` schema that opens in the board view, and
SHALL NOT be a `type: "custom"` page.

#### Scenario: The page is declared

- **GIVEN** the manifest page `Pipeline` on `/pipeline`
- **WHEN** the app loads it
- **THEN** its type is `index`, it names no component, and its `viewMode` is `board`
- **AND** the header actions are Download (export) and New lead (add)

#### Scenario: The columns are the stages of the chosen pipeline
@e2e exclude covered by the manifest assertion in tests/vitest/pipelinePageManifest.spec.js; the board drawing is the library's CnBoardView, tested in nextcloud-vue.

- **GIVEN** the Pipeline page
- **WHEN** a pipeline is chosen in the selector
- **THEN** the board has one column per stage of that pipeline, in stage order, closed stages folded
- **AND** a stage with a limit shows "count / limit"
