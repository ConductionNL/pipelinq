# marketing-campaign-attribution Specification (delta)

## ADDED Requirements

### Requirement: The search insight page is manifest config

The page `SearchQueries` on `/marketing/search-queries` SHALL be a manifest entry of type `dashboard` with no grid widgets. Its body SHALL be the one section `SearchQueriesView`, which reads `GET /api/marketing/search-queries` and shows the top queries with the keyword proposals, the competitor watches and the connection audit below them. `SearchQueriesView` SHALL no longer be a routed `type: "custom"` page and SHALL draw no page header of its own. The Download of the query rows SHALL stay reachable from the page.

#### Scenario: A marketer opens the page

- GIVEN Search Console rows imported for the last 28 days
- WHEN a marketer opens `/marketing/search-queries`
- THEN the page shows the shared header titled Search insight, and the body shows the period control, Download, the top queries, the keywords, the competitors and the connection audit

@e2e exclude covered by searchInsightHub.spec.js (the manifest entry, the section registration and the Download placement) and searchQueriesRendered.spec.js (the body) in vitest; a Playwright scenario waits for a running stack (story 6877).

#### Scenario: The same rights check

- GIVEN a user the CRM privilege check refuses
- WHEN the page reads the search queries
- THEN the endpoint answers the same refusal as before

@e2e exclude covered by the existing controller tests in phpunit; the endpoint did not change.
