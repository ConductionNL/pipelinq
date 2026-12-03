# Tasks: segment-form-dialog-as-manifest-config

Moved from `segment-groups-its-rules` task 1.5 (archived 3 Dec 2026).

## 1. nc-vue (ConductionNL/nextcloud-vue, base development)

- [x] 1.1 A `conditionGroup` field widget in the form dialog that mounts `CnConditionGroupEditor` with the field's `fields`, `operators` and `maxDepth`; the value is the group tree
  - Test: jest for tree in, tree out, and an incomplete tree blocking confirm
  - Built 3 Dec 2026: nextcloud-vue#2746 (the widget; `fields` may be a function of the form's values), #2749 (`fields` / `operators` may name a function registered on CnAppRoot, for a manifest), #2750 (a stored bare condition or list opens as one AND group; Save held while a condition is unfinished or an inner group empty; `readOnlyOnEdit`; `clearsOnChange`), #2751 (a `hintWidget` may emit `invalid` to hold Save and `node-errors` to mark condition-group nodes). jest `CnFormDialogConditionGroup.spec.js` 16 cases; full suite green each time.
- [x] 1.2 The form dialog posts create and update to a named endpoint and maps the endpoint's field errors onto the fields
  - Test: jest for the create and update calls and an error shown on its field
  - Built 3 Dec 2026: nextcloud-vue#2748, CnIndexPage `saveEndpoint` (manifest `config.saveEndpoint`: `create`, `update` with `{id}`, `updateMethod`, `fields`, `errorField`); a 400/422 keeps the form open with `{errors}` on their fields or `{error}` on `errorField`. jest `CnIndexPageSaveEndpoint.spec.js` 7 cases.
- [x] 1.3 Document both in the nc-vue component docs
  - `docs/components/cn-form-dialog.md` (widget table, `widget: 'conditionGroup'`, `readOnlyOnEdit` / `clearsOnChange`, hint widget reports) and `docs/components/cn-index-page.md` (`saveEndpoint` prop and section), in the same PRs.

## 2. pipelinq

- [ ] 2.1 Declare the segment form in `src/manifest.d/75-marketing-blasts.json` (rules as `conditionGroup` over `fieldOptionsFor()` and `segmentOperators`, the audience locked on edit, the estimate) and remove `src/dialogs/SegmentFormDialog.vue` and its registry entry
  - Test: the marketing-ui scenarios of "A segment groups its rules" stay green (tests/vitest/SegmentBuilder.spec.js and the segment e2e)
- [ ] 2.2 Live: the board PqSegmentBuilder tree built in the manifest-declared dialog, saved and reopened
