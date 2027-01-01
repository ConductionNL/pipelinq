# marketing-competitor-watches Specification (delta)

## ADDED Requirements

### Requirement: The competitor watches are a section of Search insight

The competitor watches (each watch's last outcome, the run action and the list of what changed) SHALL be shown as the Competitors section of the Search insight page (`SearchQueries`, `/marketing/search-queries`). `CompetitorWatchesView` SHALL no longer be a routed `type: "custom"` page, and no menu entry SHALL point at a separate Competitors page. The section SHALL list every watch event, so no change the separate page showed is lost.

#### Scenario: The Competitors section is on Search insight
- GIVEN the manifest and its fragments
- WHEN the app builds its routes and menu
- THEN no page `CompetitorWatches` is declared, no menu entry or module link routes to it, and Search insight mounts the watches and their events in its Competitors section
- @e2e exclude: the section is the same component as before, embedded; asserted in tests/vitest/competitorsOnSearchInsight.spec.js

#### Scenario: An old Competitors link still lands
- GIVEN a bookmark or a watch notification that links to `/marketing/competitors`
- WHEN the user opens it
- THEN the app opens Search insight, where the Competitors section lists the change
- @e2e exclude: a router redirect with no page of its own; asserted in tests/vitest/competitorsOnSearchInsight.spec.js

#### Scenario: Every watch event stays reachable from the section
- GIVEN a watch that saw new items
- WHEN the Competitors section is open
- THEN each event shows its title as a link, its competitor, its kind, when it was seen and its relevance or "Not scored", under the one-line summary of the newest change
- @e2e exclude: covered by tests/vitest/competitorWatchesDutch.spec.js
