## 1. Deep link

- [x] 1.1 `findLinkedPipeline` and `pipelineSlug` in `src/services/pipelineDeepLink.js`
- [x] 1.2 The board opens on the linked pipeline, and switches when the link changes while it is open
- [x] 1.3 Vitest `pipelineDeepLink.spec.js`
- [x] 1.4 Playwright: the board opens on the pipeline named by id and by slug, and as by itself for an unknown name

## 2. Stable slug

- [x] 2.1 Optional `slug` on the pipeline schema (register fragment, 3.4.0 to 3.5.0)
- [x] 2.2 `uitbreidingen-bij-klanten` on the Conduction example set's pipeline Uitbreidingen bij klanten
- [x] 2.3 Vitest: the example set's slug resolves, also after a new title
