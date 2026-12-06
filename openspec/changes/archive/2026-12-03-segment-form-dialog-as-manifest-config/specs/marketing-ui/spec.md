# marketing-ui

## ADDED Requirements

### Requirement: The segment form is declared in the manifest

The Segments page SHALL open a segment form declared in the app manifest,
not an app-owned dialog component. The form's `rules` field SHALL be nc-vue's
condition-group field over pipelinq's fields and operators, and the form SHALL
save through `POST /api/segments` and `PATCH /api/segments/{id}`, so the rule
tree is validated and the privilege is checked exactly as before.

#### Scenario: A segment is created through the declared form

- **GIVEN** a privileged marketer on the Segments page
- **WHEN** the marketer clicks New segment, names it, builds "Place equals Zuiddrecht" and a group, and clicks Create segment
- **THEN** one `POST /api/segments` stores the tree, inner group included
- **AND** no pipelinq-owned dialog component is mounted

#### Scenario: A refused tree shows its reason on the rules field

- **GIVEN** the form open with a tree the endpoint refuses
- **WHEN** the marketer saves
- **THEN** the endpoint's message shows on the rules field and nothing is stored

## MODIFIED Requirements

### Requirement: Segment Builder UI Composes Rule Trees

The Segments index page's Add action and row Edit action open the built-in form, declared in `src/manifest.d/75-marketing-blasts.json` (segment-form-dialog-as-manifest-config): the rules are nc-vue's `conditionGroup` field over `CnConditionGroupEditor`, with `src/components/SegmentEstimate.vue` under it as the field's hint widget (`SegmentRuleNode.vue`, `SegmentBuilder.vue` and `SegmentFormDialog.vue` are gone). Both scenarios below are exercised end to end by `tests/e2e/spec-coverage/marketing.spec.ts` ("the Segment builder holds save until the rules are complete and valid, then estimates").

The segment form SHALL allow marketers to construct rule trees visually
using AND/OR logic with leaf predicates, validate them, and show a live size
estimate before commit.

#### Scenario: Visual rule tree with live validation

- **GIVEN** a marketer opens the segment form for entityType "contact"
- **WHEN** a predicate is unfinished, or the backend validator rejects it
- **THEN** the form SHALL disable save until resolved, and SHALL display a rejection as an error on the predicate it names

#### Scenario: Live size estimate shown

- **GIVEN** a valid rule tree
- **WHEN** the rules change
- **THEN** the form SHALL show "Estimated members: N" from a debounced backend call
