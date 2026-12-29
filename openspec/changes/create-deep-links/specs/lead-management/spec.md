## ADDED Requirements

### Requirement: A link opens the New lead dialog

The leads list SHALL open its existing lead create dialog when its address carries `new=1`, for a user who may create leads. It SHALL then remove `new` from the address and keep every other query parameter, so a reload or Back does not open the dialog again. For a user who may not create leads the list SHALL show as normal and no dialog SHALL open.

#### Scenario: New lead from a link
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): `?new=1` calls the index page's openFormDialog once.

- **GIVEN** a user who may create leads
- **WHEN** they open `/apps/pipelinq/leads?new=1`
- **THEN** the leads list opens with the lead create dialog open

#### Scenario: Closing the dialog leaves a clean address
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): the router is asked to replace the address without `new`, other parameters kept.

- **GIVEN** the New lead dialog opened from such a link
- **WHEN** the user saves or cancels
- **THEN** the address no longer carries `new`, so a reload or Back does not open the dialog again

#### Scenario: A user without the right to create leads
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): the helper opens the dialog and the save is refused by OpenRegister, which has no browser surface of its own.

- **GIVEN** a user who may not create leads
- **WHEN** they open `/apps/pipelinq/leads?new=1`
- **THEN** the dialog opens as for anyone and OpenRegister refuses the save
