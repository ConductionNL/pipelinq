## ADDED Requirements

### Requirement: The app page renders without waiting on OpenRegister

The app page (`GET /apps/pipelinq/`) MUST NOT read an OpenRegister object while it renders. Every initial state the page carries MUST come from app config, user config or the current session; anything that needs an OpenRegister read MUST be fetched by the frontend after the page has loaded.

#### Scenario: OpenRegister is slow and the page still renders
@e2e exclude covered by DashboardControllerTest::testPageDoesNotCallTheSettingsEndpoint and SettingsControllerTest::testPageAnswerReadsNoOpenRegisterBackedService (phpunit): a slow OpenRegister cannot be staged in the Playwright environment; the unit tests prove the render path reaches no OpenRegister-backed service.

- **GIVEN** an OpenRegister object search that takes longer than a minute
- **WHEN** a signed-in user opens `/apps/pipelinq/`
- **THEN** the page renders without waiting on that search
- **AND** the `settings` initial state carries the config map, `openRegisters`, `isAdmin` and `leadStaleThresholdDays`
- **AND** it carries no `screenPopPossible`, so the incoming-call card asks the server itself

#### Scenario: The settings endpoint still answers the screen pop question
@e2e exclude covered by SettingsControllerTest::testIndexSaysWhetherTheScreenPopCanBeOn (phpunit).

- **GIVEN** a signed-in user
- **WHEN** the frontend calls `GET /apps/pipelinq/api/settings`
- **THEN** the answer carries `screenPopPossible` as before
