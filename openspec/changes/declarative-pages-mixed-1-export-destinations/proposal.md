# The ExportDestinations page as a declared index page

## Why

`ExportDestinations` on `/export/destinations` is a routed `type: "custom"` page whose component, `ExportDestinationsView`, wraps `CnIndexPage` for the export destinations and adds a Test connection button per row. The library now declares index pages with header and row actions, so the page no longer needs its own component (pipelinq#6992, split from pipelinq#6513).

## What changes

- `ExportDestinations` becomes a `type: "index"` page over the `exportDestination` schema in `src/manifest.json`, with the same columns and the tab strip over jobs, destinations and runs. A row opens `ExportDestinationDetail`; the header's New destination opens `ExportDestinationNew`.
- Test connection is a row action naming the registered handler `testExportDestination`. The export controller answers a failed connection with 200 and `valid: false`, so a plain `api-call` action would report success for both outcomes; the handler reads the answer, says which it was, and refreshes the page so the validation status shows the new result.
- `src/views/export/ExportDestinations.vue`, its registry entry and the specs that tested its methods are removed.

## Impact

`src/manifest.json`, `src/registry.js`, `src/utils/exportDestinationTest.js` (new), `src/views/export/ExportDestinations.vue` (removed), the BI export specs. The export controller and its rights check are unchanged.
