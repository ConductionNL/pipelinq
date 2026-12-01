## ADDED Requirements

### Requirement: REQ-WALK-PQ-010 An install can keep the walkthrough from starting on its own

Pipelinq SHALL read an app setting `walkthrough_autostart` (default `true`). When it is `false`, a user with no
stored walkthrough seen version SHALL read the installed app version as their seen version, so no tour opens on
its own. The setting SHALL NOT write any per-user value, and a user-initiated replay SHALL keep working.

#### Scenario: A story install keeps the tour closed
- **GIVEN** the app setting `walkthrough_autostart` is `false`
- **AND** a user who never saw the walkthrough
- **WHEN** the shell reads `walkthrough_seen_version`
- **THEN** the answer SHALL be the installed app version
- **AND** the getting-started tour SHALL NOT open on its own

#### Scenario: Default installs keep the first visit
- **GIVEN** the app setting `walkthrough_autostart` is unset or `true`
- **WHEN** a fresh user reads `walkthrough_seen_version`
- **THEN** the answer SHALL be null and the first-visit tour SHALL start

#### Scenario: A stored seen version wins
- **GIVEN** `walkthrough_autostart` is `false` and the user stored seen version `1.0.0`
- **WHEN** the shell reads `walkthrough_seen_version`
- **THEN** the answer SHALL be `1.0.0`

#### Scenario: The KvK set keeps the tour closed for the cast
- **GIVEN** the `kvk` example set is installed
- **THEN** `walkthrough_autostart` SHALL be `false`
