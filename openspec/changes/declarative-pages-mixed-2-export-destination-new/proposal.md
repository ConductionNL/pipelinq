# The export destination pages as a declared form page

## Why

`ExportDestinationNew` on `/export/destinations/new` and `ExportDestinationDetail` on `/export/destinations/:id` are routed `type: "custom"` pages that both mount `ExportDestinationFormView`, a hand-written connection editor. The library's form page now declares conditional fields (`visibleWhen`), reads the record it edits from an endpoint (`loadEndpoint`) and mounts a registered action in its header, so the two pages no longer need their own view (pipelinq#6996, split from pipelinq#6514).

## What changes

- Both pages become `type: "form"` pages over the `exportDestination` schema in `src/manifest.json`, with the same fields as before: name and type, and the OpenConnector source, path template, compression, naming convention and encryption switch shown only when the type is not `mail`. The type field's help says that a mailed report goes to the recipients chosen on its export job.
- The new page creates the destination through the object API (`mode: "create"`); the detail page reads the destination from the object API and saves it back (`mode: "edit"`, `loadEndpoint`, `submitEndpoint`). Cancel returns to the destination list on both.
- Test connection moves into `ExportDestinationTestAction`, a registered `actions` component the detail page mounts in its header.
- `src/views/export/ExportDestinationForm.vue` and its registry entry are removed, with the specs that tested its methods.

## Impact

`src/manifest.json`, `src/registry.js`, `src/views/export/ExportDestinationForm.vue` (removed), `src/components/export/ExportDestinationTestAction.vue` (new), the BI export specs. The destination list and its row actions are unchanged; the route names stay the same.

After a save the page stays open with the "Destination saved" banner instead of returning to the list: the form page has no route to go to after a submit yet. A record that does not exist, or that the reader may not see, shows the form page's load refusal in place of the form.
