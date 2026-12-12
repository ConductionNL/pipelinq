## Why

The Conduction dashboard (board conduction/LpToday, card Mijn leads) links "Pijplijn Uitbreidingen" to the pipeline board. The board opens where the open leads are (REQ-RAF-021), so the link lands on whichever pipeline that is, not on Uitbreidingen bij klanten. Another app cannot know a pipeline's id ahead of time, because the example set creates it on install.

## What changes

- `/pipeline?pipeline=<id or slug>` opens the board on that pipeline. The value matches a pipeline's id, then its slug: the object's own slug, or its title as a slug (`uitbreidingen-bij-klanten`).
- A value that matches nothing opens the board as it opens by itself.
- Following such a link while the board is open switches the pipeline.

## Impact

`src/services/pipelineDeepLink.js` (new), `src/views/pipeline/PipelineBoard.vue`. No data or API change.
