## MODIFIED Requirements

### Requirement: Search queries page lists top queries

`GET /api/marketing/search-queries` MUST answer the figures of the report template `search-queries` on OpenRegister's report engine, rendered as json for the requested window (default the last 28 days) and optional property: per query, clicks and impressions summed, CTR recomputed from the sums, position as the impressions-weighted mean and the number of distinct pages, ordered by clicks then impressions then query, cut at the limit, with the number of queries before the cut. The figures MUST count only the rows the caller may read. Exports and schedules of this report MUST be the engine's. Pipelinq MUST NOT carry code of its own that computes these figures. The "Search queries" page under Marketing MUST render those rows and an empty state that points to the settings when no data exists.

#### Scenario: Empty state without data
- **WHEN** no `searchQueryDaily` object exists and the Search queries page opens
- **THEN** it shows the empty state naming Search Console and the settings

#### Scenario: Top queries aggregate clicks over the window

- **WHEN** a query appears on three days and two pages
- **THEN** one row sums its clicks and impressions and reports the weighted position

#### Scenario: The template gives the same figures
- **GIVEN** the parity fixture `tests/fixtures/search-queries-parity-input.json` and the figures the old report code gave for it (`search-queries-parity-expected.json`)
- **WHEN** the template `search-queries` renders through the engine for the same window and limit
- **THEN** every figure equals the recorded one, or `proposal.md` names the difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the search query report in pipelinq
- **WHEN** a user opens the page, or a caller asks the route for its figures or an export
- **THEN** the figures come from the engine's json render or its csv, xlsx, ods, html and pdf writers, schedules are the engine's, and only rows the user may read are counted

#### Scenario: The app's own report code is gone
- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for `SearchQueryReportService::topQueries`, `aggregate` and `SearchQueryReportServiceInterface`
- **THEN** they no longer exist, the route answers from the engine render, and gate-119's count for the app is not higher
