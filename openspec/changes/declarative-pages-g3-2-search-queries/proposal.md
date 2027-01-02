# The search insight page is manifest config

`SearchQueries` on `/marketing/search-queries` becomes a declared `type: "dashboard"` page (story 6877, a slice of 6512). The shared header, the description and the documentation link come from the manifest, and the page is no longer a routed `type: "custom"` entry.

The body stays one section, `SearchQueriesView`, registered as `kind: "section"`. It reads `GET /api/marketing/search-queries` for the aggregated top queries (one row per query, clicks and impressions summed, impression-weighted position over a window) and mounts the keyword proposals, the competitor watches and the connection audit below them. No declared table widget expresses an aggregation-backed table with a period control yet, so the section is the part that is not declared.

The hand-written page chrome is gone from the view: the page header and the buildiq edit button. The Download of the query rows moves into the search queries card, beside the period control.

Not done in this slice: folding the four sections into tabs, and declaring the top queries table as a widget. Both wait for an aggregation-backed table primitive in the shared library; the story stays open for them.
