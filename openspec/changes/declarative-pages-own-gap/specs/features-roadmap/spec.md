## ADDED Requirements

### Requirement: The page is the library roadmap page declared in the manifest

The Features & roadmap page SHALL be a `type: "roadmap"` manifest page without an app component. Its manifest config
SHALL name the comparison on the public site as `compareUrl` with a `default` and an `nl` entry and the link text as
`compareLabel`, and SHALL NOT set `categories`, so the library page reads the curated list's groups from the
`features_roadmap_categories` initial state the server provisions.

#### Scenario: The page is declared

- **GIVEN** the manifest page `FeaturesRoadmap`
- **WHEN** the app loads it on `/features-roadmap`
- **THEN** its type is `roadmap` and it names no component
- **AND** `config.compareUrl` is `{ default: "https://pipelinq.conduction.nl/compare", nl: "https://pipelinq.conduction.nl/nl/compare" }`
- **AND** `config.compareLabel` is "How pipelinq compares to other help desks"
