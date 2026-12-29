## ADDED Requirements

### Requirement: A link opens the New ticket dialog

The tickets list SHALL open its existing create dialog when its address carries `new=1`, for a user who may create tickets. It SHALL then remove `new` from the address and keep every other query parameter, so a reload or Back does not open the dialog again. For a user who may not create tickets the list SHALL show as normal and no dialog SHALL open.

#### Scenario: New ticket from a link
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): `?new=1` on a manifest index page with a createModal is rewritten to the library's `?action=create`.

- **GIVEN** a user who may create tickets
- **WHEN** they open `/apps/pipelinq/tickets?new=1`
- **THEN** the tickets list opens with `RequestCreateDialog` open

#### Scenario: Closing the dialog leaves a clean address
@e2e exclude covered by the library index page, which drops `action=create` from the address when it opens the dialog.

- **GIVEN** the New ticket dialog opened from such a link
- **WHEN** the user saves or cancels
- **THEN** the address no longer carries `new`, so a reload or Back does not open the dialog again

#### Scenario: A user without the right to create tickets
@e2e exclude covered by tests/vitest/createDeepLink.spec.js (vitest): the helper opens the dialog and the save is refused by OpenRegister, which has no browser surface of its own.

- **GIVEN** a user who may not create tickets
- **WHEN** they open `/apps/pipelinq/tickets?new=1`
- **THEN** the dialog opens as for anyone and OpenRegister refuses the save
