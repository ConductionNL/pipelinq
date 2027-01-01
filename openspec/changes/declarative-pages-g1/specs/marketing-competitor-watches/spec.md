# marketing-competitor-watches Specification (delta)

## ADDED Requirements

### Requirement: The competitors pages are manifest config

The page `CompetitorWatches` on `/marketing/competitors` SHALL be a manifest entry of type `index` over `GET /api/marketing/watch-events` (rows under `watches`), and what the watches saw SHALL be the manifest page `CompetitorWatchEvents` on `/marketing/competitors/events` (rows under `events`). `CompetitorWatchesView` SHALL no longer be a routed `type: "custom"` page. Every watch and event row SHALL carry `competitorName`.

#### Scenario: A watch's last outcome is its own column
@e2e exclude covered by tests/vitest/competitorPagesManifest.spec.js 'shows a watch's last outcome as its own column with every outcome named' (vitest): the manifest declares lastOutcome and lastReason as columns; rendering them needs a running stack, which the sandbox that built this slice lacks

- GIVEN a watch whose last run could not reach its source
- WHEN the Competitors page lists it
- THEN the row shows the outcome "Could not reach it" and the reason, not an empty list

#### Scenario: Run now
@e2e exclude covered by tests/vitest/competitorPagesManifest.spec.js 'offers Run now on a row, posting to the per-watch run route' (vitest): the row action is declared with the run route; the existing controller test covers the run endpoint

- GIVEN a watch row
- WHEN the user chooses Run now
- THEN the page calls `POST /api/marketing/competitor-watches/{id}/run` and refreshes the list

#### Scenario: Events name their competitor
@e2e exclude covered by tests/Unit/Controller/CompetitorWatchControllerTest.php testIndexListsEventsNewestFirst (phpunit): every event carries competitorName, the id for an unknown competitor and an empty string for none

- GIVEN an event of a competitor whose name is known
- WHEN the events page lists it
- THEN its row shows the competitor's name, and the competitor's id when the competitor is unknown

#### Scenario: An unscored event is not a zero
@e2e exclude covered by tests/vitest/competitorPagesManifest.spec.js 'lists the events from the same endpoint with the competitor name and the relevance' (vitest) for the declared column; that the renderer leaves a null score empty is not asserted here and needs a running stack

- GIVEN an event no one scored
- WHEN the events page lists it
- THEN its relevance cell is empty
