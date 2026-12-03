# Tasks: segment-form-dialog-as-manifest-config

Moved from `segment-groups-its-rules` task 1.5 (archived 3 Dec 2026).

## 1. nc-vue (ConductionNL/nextcloud-vue, base development)

- [ ] 1.1 A `conditionGroup` field widget in the form dialog that mounts `CnConditionGroupEditor` with the field's `fields`, `operators` and `maxDepth`; the value is the group tree
  - Test: jest for tree in, tree out, and an incomplete tree blocking confirm
- [ ] 1.2 The form dialog posts create and update to a named endpoint and maps the endpoint's field errors onto the fields
  - Test: jest for the create and update calls and an error shown on its field
- [ ] 1.3 Document both in the nc-vue component docs

## 2. pipelinq

- [ ] 2.1 Declare the segment form in `src/manifest.d/75-marketing-blasts.json` (rules as `conditionGroup` over `fieldOptionsFor()` and `segmentOperators`, the audience locked on edit, the estimate) and remove `src/dialogs/SegmentFormDialog.vue` and its registry entry
  - Test: the marketing-ui scenarios of "A segment groups its rules" stay green (tests/vitest/SegmentBuilder.spec.js and the segment e2e)
- [ ] 2.2 Live: the board PqSegmentBuilder tree built in the manifest-declared dialog, saved and reopened
