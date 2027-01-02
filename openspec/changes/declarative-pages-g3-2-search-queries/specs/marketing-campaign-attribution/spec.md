# marketing-campaign-attribution Specification (delta)

## ADDED Requirements

### Requirement: The search insight page is manifest config

The page `SearchQueries` on `/marketing/search-queries` SHALL be a manifest entry of type `dashboard` whose body is one `tabs` widget with the tabs Search queries, Keywords, Competitors and Connection audit, in that order, and no body sections. The period SHALL be a page filter (`days`: 7, 28 or 90 days, default 28) that every tab reading a period follows. The Search queries tab SHALL read `GET /api/marketing/search-queries` for the top queries and keep the Download of the query rows. `SearchQueriesView` SHALL no longer be a routed `type: "custom"` page and SHALL draw no page header of its own.

#### Scenario: A marketer opens the page

- GIVEN Search Console rows imported for the last 28 days
- WHEN a marketer opens `/marketing/search-queries`
- THEN the page shows the shared header titled Search insight with the period filter, and the Search queries tab shows Download and the top queries, beside the tabs Keywords, Competitors and Connection audit

@e2e exclude covered by searchInsightHub.spec.js (the manifest entry, the tabs and their registered widgets) and searchQueriesRendered.spec.js (the Search queries and Connection audit tabs) in vitest; marketing-search-intelligence.spec.ts opens the Keywords tab in Playwright.

#### Scenario: The period filter reaches the tabs

- GIVEN the page open on the default period of 28 days
- WHEN the marketer picks Last 7 days in the period filter
- THEN the Search queries tab reads the queries of the last 7 days and the Keywords tab reads its proposals for the same period

@e2e exclude covered by workspaceTabWidget.spec.js (the workspace value reaches the wrapped component and follows a change) and searchQueriesRendered.spec.js (a changed period reloads the queries) in vitest.

#### Scenario: The same rights check

- GIVEN a user the CRM privilege check refuses
- WHEN the page reads the search queries
- THEN the endpoint answers the same refusal as before

@e2e exclude covered by the existing controller tests in phpunit; the endpoint did not change.
