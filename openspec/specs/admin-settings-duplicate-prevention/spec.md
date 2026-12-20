---
status: done
---

# Spec: Admin Settings — Duplicate Prevention

## Purpose

Prevent administrators from creating duplicate tag values in the `TagManager` component used on the admin settings page (lead sources and request channels). Duplicate detection is case-insensitive and runs client-side before any emit. A clear error message is displayed when a duplicate is detected; no data is submitted.

## Requirements

### Requirement: Duplicate detection on add [MVP]

When adding a new tag via `TagManager.saveNew()` (REQ-ASDP-001), the system MUST compare the trimmed input value case-insensitively against all existing tag names. If a match is found, an error MUST be shown and the `add` event MUST NOT be emitted.

#### Scenario: Exact duplicate is rejected

- **GIVEN** a TagManager with existing tags `["website", "telefonisch", "e-mail"]`
- **WHEN** the user types `"website"` and confirms
- **THEN** `TagManager.saveNew()` MUST NOT emit the `add` event
- **AND** the `NcNoteCard` error MUST display `'An item with the name "website" already exists.'`
- **AND** the add input MUST remain open so the user can correct the entry

#### Scenario: Case-insensitive duplicate is rejected

- **GIVEN** a TagManager with existing tags `["Website", "telefonisch"]`
- **WHEN** the user types `"WEBSITE"` and confirms
- **THEN** `TagManager.saveNew()` MUST NOT emit the `add` event
- **AND** the error message MUST be shown with the name interpolated as entered: `'An item with the name "WEBSITE" already exists.'`
@e2e exclude covered by tests/vitest/tagAndCategoryManagersMounted.spec.js 'refuses a taken name in any case, ignores a blank one and shows a failed add' (vitest): HOT against the existing hot gives the message with HOT as typed and the add listener is never called (mutation-checked on the case-insensitive compare and on the guard); the spec's names are Website and WEBSITE, the test's are hot and HOT

#### Scenario: Unique name is accepted

- **GIVEN** a TagManager with existing tags `["website", "telefonisch"]`
- **WHEN** the user types `"beurs"` and confirms
- **THEN** `TagManager.saveNew()` MUST emit the `add` event with the value `"beurs"`
- **AND** no error MUST be shown

#### Scenario: Whitespace-trimmed name is validated

- **GIVEN** a TagManager with existing tags `["website"]`
- **WHEN** the user types `"  website  "` (with leading/trailing spaces) and confirms
- **THEN** the trimmed value `"website"` MUST be used for duplicate comparison
- **AND** the add MUST be rejected with the error message
@e2e exclude covered by tests/vitest/tagAndCategoryManagersMounted.spec.js 'refuses a taken name in any case, ignores a blank one and shows a failed add' (vitest): '  hot  ' is refused with the trimmed name in the message and the add listener is not called (mutation-checked on the trim)

### Requirement: Duplicate detection on rename [MVP]

When renaming an existing tag via `TagManager.saveRename()` (REQ-ASDP-002), the system MUST compare the trimmed new name case-insensitively against all existing tag names **excluding the tag being renamed**. If a match is found on a different tag, an error MUST be shown and the `rename` event MUST NOT be emitted.

#### Scenario: Rename to existing other tag is rejected

- **GIVEN** a TagManager with tags `[{ id: "1", name: "website" }, { id: "2", name: "telefonisch" }]`
- **WHEN** the user renames tag `2` to `"website"`
- **THEN** `TagManager.saveRename()` MUST NOT emit the `rename` event
- **AND** the error MUST display `'An item with the name "website" already exists.'`
@e2e exclude covered by tests/vitest/tagAndCategoryManagersMounted.spec.js 'renames on double-click, letting a tag keep its own name but not take another' (vitest): renaming tag 1 to Cold shows the message and onRename is not called, while keeping its own name goes through (mutation-checked on the other-tags filter)

#### Scenario: Rename to same name with different casing is allowed

- **GIVEN** a TagManager with tags `[{ id: "1", name: "website" }, { id: "2", name: "Telefonisch" }]`
- **WHEN** the user renames tag `1` to `"Website"` (capitalised)
- **THEN** `TagManager.saveRename()` MUST emit the `rename` event with `(id: "1", name: "Website")`
- **AND** no error MUST be shown (renaming to a casing variant of the tag's own current name is allowed)

#### Scenario: Rename to unique name is accepted

- **GIVEN** a TagManager with tags `[{ id: "1", name: "website" }, { id: "2", name: "telefonisch" }]`
- **WHEN** the user renames tag `2` to `"beurs"`
- **THEN** `TagManager.saveRename()` MUST emit the `rename` event with `(id: "2", name: "beurs")`
- **AND** no error MUST be shown

#### Scenario: Case-insensitive match on rename is rejected

- **GIVEN** a TagManager with tags `[{ id: "1", name: "Website" }, { id: "2", name: "telefonisch" }]`
- **WHEN** the user renames tag `2` to `"WEBSITE"`
- **THEN** `TagManager.saveRename()` MUST NOT emit the `rename` event
- **AND** the error MUST be shown

### Requirement: Error display [MVP]

The duplicate error (REQ-ASDP-003) MUST be displayed using the existing `NcNoteCard` component with `type="error"` already present in `TagManager.vue`. The error MUST be cleared when the user cancels the add or rename action.

#### Scenario: Error shown in NcNoteCard
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- **GIVEN** a duplicate is detected in `saveNew()` or `saveRename()`
- **THEN** the `NcNoteCard` with `type="error"` MUST become visible below the tag list
- **AND** the error text MUST contain the duplicate name interpolated using the `t()` function

#### Scenario: Error cleared on cancel

- **GIVEN** an error is currently shown from a duplicate detection
- **WHEN** the user clicks cancel (cancelAdding or cancelEdit)
- **THEN** the `error` data property MUST be set to `null`
- **AND** the `NcNoteCard` MUST no longer be visible

### Requirement: Translation keys [MVP]

The error message (REQ-ASDP-004) MUST be translated using the `t()` function with keys present in both `l10n/en.json` and `l10n/nl.json`. No hardcoded strings are permitted per ADR-007.

#### Scenario: English translation key present
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- **GIVEN** the `l10n/en.json` file
- **THEN** it MUST contain the key `"An item with the name \"{name}\" already exists."`
- **AND** its value MUST be the identity string: `"An item with the name \"{name}\" already exists."`

#### Scenario: Dutch translation present
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- **GIVEN** the `l10n/nl.json` file
- **THEN** it MUST contain the same key `"An item with the name \"{name}\" already exists."`
- **AND** its Dutch value MUST be `"Er bestaat al een item met de naam \"{name}\"."`

#### Scenario: t() call uses correct key
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- **GIVEN** the TagManager component
- **WHEN** a duplicate is detected
- **THEN** the error MUST be set via `t('pipelinq', 'An item with the name "{name}" already exists.', { name })`
- **AND** the key MUST be English sentence case per ADR-007
