# social-metrics Specification (delta)

## ADDED Requirements

### Requirement: The Social performance page is manifest config

The page `SocialPerformance` on `/social-performance` SHALL be a manifest entry of type `dashboard` whose one `object-table` widget reads `GET /api/social-performance`. A network select in the page header SHALL scope the request through `@workspace.network`; its first option, All networks, SHALL leave the parameter out. Each ranking row SHALL carry the network's label (`networkLabel`) and the engagement rate as a percentage with two decimals (`engagementPercent`, null when the account has no followers recorded), computed server side. Every column SHALL sort. `SocialPerformanceView` SHALL no longer exist, and the endpoint's CRM-user rights check SHALL stay unchanged.

#### Scenario: A marketer opens the page
@e2e exclude covered by tests/vitest/socialPerformancePage.spec.js (vitest): the entry is a dashboard on `/social-performance` with the endpoint-bound table, the eight sortable columns and the empty text, and the view and its registry entry are gone; tests/e2e/spec-coverage/social-publishing.spec.ts asserts the headers render once a stack runs

- **GIVEN** published posts with their numbers pulled
- **WHEN** a marketer opens `/social-performance`
- **THEN** the page SHALL show the shared header with a network select and one table of network, published date, views, likes, comments, shares, followers and engagement rate

#### Scenario: The network select scopes the table
@e2e exclude covered by tests/vitest/socialPerformancePage.spec.js 'reads the ranking endpoint once, scoped by the network select' (vitest): the widget's endpoint params read `@workspace.network?` and the select offers All networks plus the seven networks

- **GIVEN** the page is open
- **WHEN** the marketer chooses LinkedIn in the network select
- **THEN** the table SHALL read the ranking again with `network=linkedin`, and All networks SHALL read it without the parameter

#### Scenario: The rate arrives computed
@e2e exclude covered by SocialMetricsServiceTest::testRankRowCarriesTheNetworkLabelAndTheRateAsAPercentage and ::testRankRowWithoutFollowersHasNoPercentageAndAnUnknownNetworkKeepsItsKey (phpunit)

- **GIVEN** a publication with 7 engagements on an account with 3 followers on LinkedIn
- **WHEN** the ranking is computed
- **THEN** its row SHALL carry `networkLabel` LinkedIn and `engagementPercent` 233.33, and a row with no followers recorded SHALL carry a null `engagementPercent`
