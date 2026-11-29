# features-roadmap

## ADDED Requirements

### Requirement: The dependency statuses read the manifest once per file version

The dependency list behind the `dependency_statuses` initial state SHALL be
read from `src/manifest.json` at most once per version of that file (path,
modification time and size) while the local memory cache holds it, and SHALL
contain the same ids as a fresh read.

#### Scenario: a page render with an unchanged manifest
- **GIVEN** the manifest was read on an earlier request
- **WHEN** any Nextcloud page renders
- **THEN** the dependency ids SHALL come from the cache without decoding the manifest
- @e2e exclude {a decode has no screen; covered by ManifestDependenciesTest and the live excimer numbers}

#### Scenario: a new manifest is deployed
- **WHEN** the manifest file changes
- **THEN** the next render SHALL read the new dependency ids
- @e2e exclude {covered by ManifestDependenciesTest}
