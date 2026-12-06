# Tasks

- [x] 1 Move the full catalogues to `l10n/source/<lang>.json`; point every reader there.
- [x] 2 `scripts/build-l10n-js.js` writes `l10n/<lang>.json` (server keys, no identity entries); `check:l10n-js` fails on a stale one. Test: tests/vitest/backendCatalogueSlice.spec.js.
- [x] 3 The scanner counts JSON only where a declared site names it.
- [x] 4 AGENTS.md says where to edit.
