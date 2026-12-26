# Proposal: search-queries-report-template

## Why

Pipelinq computes its search query report itself: `SearchQueryReportService` reads the imported
`searchQueryDaily` rows and sums, divides, weights, orders and cuts them in PHP. Every other report
in the fleet is moving onto OpenRegister's report engine (epic ConductionNL/.github#1208), so that
figures, exports, schedules, rights and read logging live in one place. This report is PQ-8 in that
inventory.

## What changes

- Pipelinq's register configuration ships a report template `search-queries` on the engine: one
  grouped section over `searchQueryDaily`, grouped by `query`, with five columns (clicks,
  impressions, CTR, impressions-weighted position, distinct pages), ordered by clicks then
  impressions, cut at the page's limit. Its shape is in `design.md`.
- `GET /api/marketing/search-queries` and the Search queries page read the template's json render.
  Exports (csv, xlsx, ods, html, pdf) and schedules are the engine's.
- A parity test proves the template's figures equal the old code's on one fixture
  (`tests/fixtures/search-queries-parity-*.json`).
- The report arithmetic leaves pipelinq: `SearchQueryReportService::topQueries()` and
  `aggregate()`, the `SearchQueryReportServiceInterface` contract and their tests.

## Not in this change

- The raw read over `searchQueryDaily` (`rows()`) is not report code: the keyword intelligence
  derivations (`KeywordProposals`) read the rows themselves. It stays, moved to a reader class of
  its own, so removing the report does not remove that read.
- The import (`SearchConsoleImportService`) is unchanged.

## Depends on

- ConductionNL/openregister#17501: a grouped section lists calculated columns per group
  (SUMPRODUCT and COUNT_DISTINCT included) and orders and cuts on them. That story builds on
  openregister#17222, #17318, #17305 and #17294. The template cannot be written against main
  until it has merged.

## Deliberate differences

- The old code trims each query and skips an empty one, and skips an empty page when it counts
  pages. The engine groups and counts the stored values verbatim. The import stores what the Search
  Console API returns, which never pads a query and never returns an empty query or page for the
  `query` and `page` dimensions, so no imported figure changes. The parity fixture therefore holds
  only rows the import can produce.
