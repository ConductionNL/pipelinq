# marketing-competitor-watches Specification (delta)

## MODIFIED Requirements

### Requirement: The competitors pages are manifest config

The page `CompetitorWatches` on `/marketing/competitors` SHALL be a manifest entry of type `index` over `GET /api/marketing/watch-events` (rows under `watches`), and what the watches saw SHALL be the manifest page `CompetitorWatchEvents` on `/marketing/competitors/events` (rows under `events`). `CompetitorWatchesView` SHALL no longer be a routed `type: "custom"` page. Every watch and event row SHALL carry `competitorName`.

#### Scenario: A watch's last outcome is its own column

- GIVEN a watch whose last run could not reach its source
- WHEN the Competitors page lists it
- THEN the row shows the outcome "Could not reach it" and the reason, not an empty list

#### Scenario: Run now

- GIVEN a watch row
- WHEN the user chooses Run now
- THEN the page calls `POST /api/marketing/competitor-watches/{id}/run` and refreshes the list

#### Scenario: Events name their competitor

- GIVEN an event of a competitor whose name is known
- WHEN the events page lists it
- THEN its row shows the competitor's name, and the competitor's id when the competitor is unknown

#### Scenario: An unscored event is not a zero

- GIVEN an event no one scored
- WHEN the events page lists it
- THEN its relevance cell is empty
