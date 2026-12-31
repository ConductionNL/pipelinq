# advanced-hub Specification

## Purpose

The Advanced page (board PqAdvancedHub) groups the app's advanced areas as link cards and ends its administrator group with a personal settings card that opens the user settings dialog.

## Requirements

### Requirement: The Advanced page opens personal settings

The Advanced page SHALL end its Administrator group with a Personal settings card that every user sees. The card SHALL
open the user settings dialog and SHALL NOT navigate to a settings page. The panel badge SHALL read in the purple tone.

#### Scenario: A user opens personal settings from the Advanced page
@e2e exclude covered by tests/vitest/advancedAndConnectionAudit.spec.js ("closes the Administrator group with personal settings, opened in the user settings dialog", vitest over the Advanced page config): the "Persoonlijke instellingen" card carries no permission, so a user who is not an administrator sees it, and no route, only the `user-settings` action that opens the dialog on the same page; adding a permission or a route, or another action, fails it. Pressing the card in a browser stays a browser concern.

- **GIVEN** a user who is not an administrator on the Advanced page
- **WHEN** the user clicks "Persoonlijke instellingen"
- **THEN** the user settings dialog SHALL open on the same page
