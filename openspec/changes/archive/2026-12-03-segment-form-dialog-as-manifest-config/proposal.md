# Proposal: segment-form-dialog-as-manifest-config

## Why

`segment-groups-its-rules` moved the rule-group editor into nc-vue as
`CnConditionGroupEditor`, but the Segments page still opens pipelinq's own
`SegmentFormDialog` (`src/dialogs/SegmentFormDialog.vue`) in the index page's
`form-dialog` slot (`src/manifest.d/75-marketing-blasts.json`). It exists for
two reasons only:

1. nc-vue's form dialog has no field type for a condition-group tree, so the
   `rules` property cannot be declared as a field.
2. The dialog must save through `POST` / `PATCH /api/segments` instead of the
   object API, because only that endpoint validates the rule tree and checks
   the privilege (`SegmentController`).

Task 1.5 of `segment-groups-its-rules` named this as a follow-up outside that
change; it moves here so that change could be archived.

## What changes

- nc-vue: the form dialog gains a `conditionGroup` field widget that mounts
  `CnConditionGroupEditor`, taking its `fields`, `operators` and `maxDepth`
  from the field declaration.
- nc-vue: the form dialog can post to a named endpoint (create and update),
  showing the endpoint's validation errors on the field they name.
- pipelinq: the Segments page declares the segment form in the manifest
  (name, audience locked on edit, description, rules as `conditionGroup`,
  the debounced estimate) and `SegmentFormDialog.vue` is removed.

## Not changed

- The stored shape of `rules`, the endpoints and their privilege checks.
- What the marketer sees: the board PqSegmentBuilder stays the reference.

## Rollback

Point the page's `form-dialog` slot back at `SegmentFormDialog`.
