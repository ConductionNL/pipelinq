# Tasks: edit-ticket-selects-in-words

## 1. The fields

- [x] 1.1 `OptionListField` (a value by its words, a stored value kept, free text without choices), `TicketCategoryField`, `SkillField`, registered as `form-field`
  - Spec ref: specs/request-management/spec.md (REQ-ETS-001)
  - Files: src/components/fields/OptionListField.vue, src/components/fields/TicketCategoryField.vue, src/components/fields/SkillField.vue, src/mixins/fieldWidgetMixin.js, src/registry.js
  - Test: tests/vitest/editTicketSelects.spec.js, tests/vitest/registryContract.spec.js
- [x] 1.2 The ticket page's edit form mounts them (Categorie; Benodigde vaardigheid with label "Required skill"); l10n
  - Files: src/menu-layout.simple.json, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/vitest/editTicketSelects.spec.js

## 2. Follow-up

- [x] 2.1 Fase as a select of the chosen pipeline's stages (`PipelineStageField`), writing `stageOrder` beside the stage; nextcloud-vue#3457 hands a registered field component the form's values (`formData`) and its `set-field`
  - Spec ref: specs/request-management/spec.md (REQ-ETS-002)
  - Files: src/components/fields/PipelineStageField.vue, src/services/pipelineStages.js, src/registry.js, src/menu-layout.simple.json
  - Test: tests/vitest/editTicketSelects.spec.js, tests/vitest/registryContract.spec.js

## 3. Tests and checks

- [x] 3.1 e2e spec from the scenarios: 3/3 green live on PostgreSQL (6/6 with --repeat-each=2; the Fase scenario added with 2.1, NC 34.0.7 + PG16, OpenRegister main; on sqlite the save hits 'database is locked', a sandbox artefact), live lane
  - Files: tests/e2e/spec-coverage/edit-ticket-selects-in-words.spec.ts
- [x] 3.2 Live check against board PqEditTicket (live lane), on the simple structure: Categorie and Benodigde vaardigheid ('Required skill') are selects by their words. Found live: the select drew its own label under the form's (two labels) and sat narrower than its column; fixed
