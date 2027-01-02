# The search insight page is manifest config

`SearchQueries` on `/marketing/search-queries` becomes a declared `type: "dashboard"` page (story 6877, a slice of 6512). The shared header, the description and the documentation link come from the manifest, and the page is no longer a routed `type: "custom"` entry.

The body stays one section, `SearchQueriesView`, registered as `kind: "section"`. It reads `GET /api/marketing/search-queries` for the aggregated top queries (one row per query, clicks and impressions summed, impression-weighted position over a window) and mounts the keyword proposals, the competitor watches and the connection audit below them. No declared table widget expresses an aggregation-backed table with a period control yet, so the section is the part that is not declared.

The hand-written page chrome is gone from the view: the page header and the buildiq edit button. The Download of the query rows moves into the search queries card, beside the period control.

## Second slice: tabs and a page filter

The four sections become tabs of one declared `tabs` widget: Search queries, Keywords, Competitors and Connection audit. The period is a page filter (`days`, a segmented control on the description line) that the dashboard writes into its workspace. Each tab is a registered `kind: "widget"` built with `workspaceTabWidget`, a small factory that reads the page's workspace and passes the period to the wrapped component as a prop, so `KeywordIntelligence` follows the period the reader picked in the header as it did when the host view passed it.

`SearchQueriesView` is no longer a body section. It is reduced to the Search queries tab: the top queries table with its Download and its two empty states, taking the period as a prop. The connection audit moves to its own component, `ConnectionAuditSection`. The keyword proposals and the competitor watches keep their components, mounted embedded.

The top queries stay a component rather than an endpoint-bound `object-table`: the empty state tells an unconnected Search Console property apart from an empty period and points at the Marketing traffic settings, which the declared table cannot express. `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.97 for the page filter and tabs behaviour on dashboards.
