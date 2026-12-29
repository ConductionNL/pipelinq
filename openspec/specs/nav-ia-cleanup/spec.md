# nav-ia-cleanup Specification

## Purpose
Keeps the pipelinq navigation about daily work. Admin configuration lives on the Nextcloud admin page, the two payment surfaces carry names that tell them apart, the menu holds no empty groups or duplicate entries, and messaging sits under marketing as one of its channels.

## Requirements

### Requirement: Admin configuration lives on the admin page

Configuration an administrator sets up once SHALL live on the Nextcloud admin page
(`/settings/admin/pipelinq`), not in the operator's app navigation — not as a
top-level entry and not in the in-app gear foldout, which is still the app's own
shell.

Six surfaces move: Messaging (WhatsApp/SMS providers, send budgets, templates), CTI
telephony, Payment providers (PSP), Payment methods at the till, POS staff, POS roles. Their
in-app pages and nav entries are removed; the Vue views render as sections on the
admin page instead.

#### Scenario: Configuration is absent from the app navigation
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js, which reads the menus of src/manifest.json and every src/manifest.d fragment

- **WHEN** an operator opens the Pipelinq app
- **THEN** the navigation contains no Messaging, CTI, Betalingsmethoden, POS
  betaalmethoden, POS medewerkers or POS rollen entry — in the main list or in the
  gear foldout

#### Scenario: Configuration is present on the admin page
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js (the sections on the admin page's connections and POS tabs) and tests/vitest/adminCtiPosRecords.spec.js (what the CTI event log, tender types, roles and staff list)

- **WHEN** an administrator opens `/settings/admin/pipelinq`
- **THEN** it renders sections for messaging providers, send budgets, templates, CTI
  integration, the CTI webhook event log, payment providers, payment methods at the till, POS
  staff and POS roles

#### Scenario: A moved list works without a router
@e2e exclude covered by the vitest specs tests/vitest/recordDialogMixin.spec.js (the dialog opens and closes with no navigation) and tests/vitest/posAdminFormFields.spec.js (the staff and role forms save and cancel in place)

- **GIVEN** the admin page is its own webpack entry and has no vue-router
- **WHEN** an administrator opens a POS staff member or POS role from its list
- **THEN** the form opens in a dialog and saving or cancelling returns to the list,
  with no navigation and no console error

### Requirement: The two payment surfaces name themselves

A payment **provider** (the PSP that processes the money) and a POS **tender type**
(how a customer pays at the till, and the GL account it posts to; its section is
"Payment methods at the till", in Dutch "Betaalwijzen aan de kassa") are different things. They SHALL be named so, and each SHALL describe itself relative to the
other.

#### Scenario: Neither reads as "payment methods" twice
@e2e exclude covered in part by tests/vitest/paymentSectionNames.spec.js (vitest): the PSP section is named "Payment providers (PSP)" (nl "Betaalproviders (PSP)") and the till's section "Payment methods at the till" (nl "Betaalwijzen aan de kassa"), each with its own description, and neither is labelled "Betalingsmethoden" or "POS betaalmethoden"; renaming either back to the old label fails it. The spec still calls the second section "POS tender types", which is the English name it had before the rename; the scenario's wording needs updating. Seeing the sections on a rendered admin page stays a browser concern.

@e2e exclude covered by tests/vitest/paymentSurfaceNames.spec.js::names the providers section and the till section apart, names them in Dutch as the payment providers and the payment methods at the till and labels neither section with the old names (vitest)

- **WHEN** an administrator opens the admin page
- **THEN** one section is "Payment providers (PSP)" and another is "Payment
  methods at the till", each describing what it is and how it differs from the other
- **AND** neither is labelled "Betalingsmethoden" or "POS betaalmethoden"

### Requirement: Navigation carries no empty groups or duplicate surfaces

A navigation group SHALL describe a real domain and hold more than one page. A page
SHALL NOT exist solely to answer a question an existing search already answers.

#### Scenario: Reports & Compliance and Billing categories are gone
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js, which reads the menus of src/manifest.json and every src/manifest.d fragment

- **WHEN** an operator opens the app
- **THEN** there is no "Reports & Compliance" group and no "Billing categories" page
- **AND** the `billingCategory` schema and its objects still exist, because
  `ShillinqWipService` and the "Hours by billing category" widget read them

#### Scenario: Barcode lookup is answered by the Products search

- **WHEN** an operator types or scans a barcode into the Products index search
- **THEN** the matching product is returned
- **AND** there is no separate "Barcode lookup" page
- **AND** `barcode` is a column on the index, so the value is visible on the row

#### Scenario: Product catalog does not wrap a single page
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js, which reads the menus of src/manifest.json and every src/manifest.d fragment

- **WHEN** an operator opens the app
- **THEN** Products is a top-level entry and there is no "Product catalog" group
  around it

#### Scenario: AVG-verzoeken is not a pipelinq menu entry
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js, which reads the menus of src/manifest.json and every src/manifest.d fragment

- **GIVEN** OpenRegister owns the data-subject-request engine (ADR-047 Phase 3) and
  pipelinq only contributes evidence to it
- **WHEN** an operator opens the app
- **THEN** there is no "AVG-verzoeken" entry deep-linking out of the app

### Requirement: Messaging is a marketing channel, not a peer of marketing

Messaging SHALL NOT be a top-level navigation concept. Its configuration is
administration; what an operator does with it is send campaigns, which is Marketing.

#### Scenario: Marketing holds the operator-facing messaging surfaces
@e2e exclude covered by the vitest spec tests/vitest/navConfigurationAbsent.spec.js, which reads the menus of src/manifest.json and every src/manifest.d fragment

- **WHEN** an operator opens the Marketing group
- **THEN** it holds Blasts and Blast performance
- **AND** there is no top-level "Messaging (WhatsApp/SMS)" entry beside it
