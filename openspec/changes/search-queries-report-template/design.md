# Design: search-queries-report-template

## The template

Shipped as an object of OpenRegister's `report-templates` schema in pipelinq's register
configuration, owned by pipelinq (`app: pipelinq`). The column keys are the keys the page and the
route answer today, so the frontend keeps its column definitions.

```json
{
  "name": "Search queries",
  "slug": "search-queries",
  "app": "pipelinq",
  "description": "Top search queries by clicks over a window, from the imported Search Console rows.",
  "dataSource": { "register": "pipelinq", "schema": "searchQueryDaily" },
  "dateField": "date",
  "sections": [
    {
      "key": "queries",
      "title": "Search queries",
      "type": "grouped",
      "groupBy": "query",
      "metrics": [
        { "as": "clicks", "label": "Clicks", "expression": "SUM(clicks)", "decimals": 0 },
        { "as": "impressions", "label": "Impressions", "expression": "SUM(impressions)", "decimals": 0 },
        { "as": "ctr", "label": "CTR", "expression": "SUM(clicks) / SUM(impressions)", "decimals": 4 },
        { "as": "position", "label": "Position", "expression": "SUMPRODUCT(position, impressions) / SUM(impressions)", "decimals": 1 },
        { "as": "pages", "label": "Pages", "expression": "COUNT_DISTINCT(page)", "decimals": 0 }
      ],
      "orderBy": [
        { "column": "clicks", "direction": "desc" },
        { "column": "impressions", "direction": "desc" }
      ],
      "limit": "{limit}",
      "other": false
    }
  ],
  "formats": ["json", "csv", "xlsx", "ods", "html", "pdf"]
}
```

The exact spelling of `metrics[].expression`, `orderBy` as a list and the run-time `{limit}`
parameter follow whatever openregister#17501 and the run-time parameters (E12) settle on; this
change adapts to them, it does not define them.

## Mapping from the old code

| Old (`SearchQueryReportService`) | Template |
| --- | --- |
| window: `from`/`to`, default last 28 days, `to` inclusive | the engine's period on `dateField: date` |
| optional `property` filter | a run-time filter on `property` |
| clicks, impressions summed per query | `SUM(clicks)`, `SUM(impressions)` |
| CTR = clicks / impressions, 4 decimals, 0 when no impressions | `SUM(clicks) / SUM(impressions)`, `decimals: 4`; 0 on a zero denominator (#17501) |
| position = Σ(position × impressions) / Σ impressions, 1 decimal | `SUMPRODUCT(position, impressions) / SUM(impressions)`, `decimals: 1` |
| pages = distinct pages | `COUNT_DISTINCT(page)` |
| order: clicks desc, impressions desc, query asc | `orderBy` clicks, impressions, key tiebreak ascending |
| `limit` 1..500, `totalQueries` before the cut | `limit`; the section's uncut group count |
| read as the system (`withRights: false`) | read with the caller's rights (story scenario 2) |

The last row is a change of behaviour the story asks for: a user sees figures only over the rows
they may read. Search Console rows carry no personal data and the schema is readable by the
marketing group, so for the people who use the page the figures do not change.

## The route

`SearchConsoleController::index` keeps its URL and answer shape (`from`, `to`, `rows`,
`totalQueries`, plus the settings fields the settings page reads), and fills `rows` and
`totalQueries` from the template's json render instead of the service.
