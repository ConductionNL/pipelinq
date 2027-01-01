## ADDED Requirements

### Requirement: A link opens the New lead dialog

The leads list, a declared index page with a create modal, SHALL open its existing lead create dialog when its address carries `new=1` (rewritten to the library's `?action=create`), and SHALL then remove the parameter from the address and keep every other query parameter, so a reload or Back does not open the dialog again. The dialog opens for every user; OpenRegister refuses the save of a user who may not create.

#### Scenario: New lead from a link
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): `?new=1` on the Leads page is rewritten to `?action=create`.

- **GIVEN** a user who may create leads
- **WHEN** they open `/apps/pipelinq/leads?new=1`
- **THEN** the leads list opens with the lead create dialog open

#### Scenario: Closing the dialog leaves a clean address
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): the rewrite drops `new` and keeps other parameters; the library's index page then removes `action` itself.

- **GIVEN** the New lead dialog opened from such a link
- **WHEN** the user saves or cancels
- **THEN** the address no longer carries `new`, so a reload or Back does not open the dialog again

#### Scenario: A user without the right to create leads
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): the link opens the dialog as for anyone and the save is refused by OpenRegister, which has no browser surface of its own.

- **GIVEN** a user who may not create leads
- **WHEN** they open `/apps/pipelinq/leads?new=1`
- **THEN** the dialog opens as for anyone and OpenRegister refuses the save
