# The ExportRuns page as a declared index page

## Why

`ExportRuns` on `/export/runs` is a routed `type: "custom"` page whose component, `ExportRunsView`, wraps `CnIndexPage` for the export run history and adds a Retry button per failed run. The library now declares an endpoint action on a row (`type: "api-call"` with `visibleWhen`), so the page no longer needs its own component (pipelinq#6993, split from pipelinq#6513).

## What changes

- `ExportRuns` becomes a `type: "index"` page over the `exportRun` schema in `src/manifest.json`, with the same columns and sort, the tab strip over jobs, destinations and runs, and a `retry` row action that posts to `/apps/pipelinq/api/export/runs/{objectId}/retry` for failed, partial and skipped runs.
- `src/views/export/ExportRuns.vue` and its registry entry are removed, with the specs that tested its methods; a manifest spec shows where each function is reachable.

## Impact

`src/manifest.json`, `src/registry.js`, `src/views/export/ExportRuns.vue` (removed), the BI export specs. The run detail page and its own Retry button are unchanged.
