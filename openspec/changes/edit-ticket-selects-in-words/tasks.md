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

- [ ] 2.1 Fase as a select of the chosen pipeline's stages: needs nextcloud-vue to hand a registered field component the form's values (`formData`)

## 3. Tests and checks

- [ ] 3.1 e2e spec from the scenarios: written, runs in nightly (not run here)
  - Files: tests/e2e/spec-coverage/edit-ticket-selects-in-words.spec.ts
- [ ] 3.2 Live check against board PqEditTicket (live lane)
