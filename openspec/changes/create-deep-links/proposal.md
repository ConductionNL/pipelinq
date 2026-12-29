# A link opens the New ticket and New lead dialogs

## Why
The Launchpad "Vandaag" board offers "Nieuw verzoek" and "Nieuwe lead". Today those links land on the tickets or leads list, and the employee still has to find and press the add button. One click from the start page should open the create dialog straight away.

## What changes
- `/apps/pipelinq/tickets?new=1` opens the tickets list with its existing create dialog (`RequestCreateDialog`) open.
- `/apps/pipelinq/leads?new=1` opens the leads list with its existing lead create dialog open.
- The page takes `new` out of the address as soon as it has read it, so a reload or Back does not open the dialog again. Other query parameters stay.
- The dialog opens for every user; OpenRegister refuses the save of a user who may not create.
- One shared helper (`src/services/createDeepLink.js`) does this for any index page, so no second create form is built.

## Out of scope
- Prefilling the dialog from other query parameters.
- Deep links to the create dialogs of other pages; the helper makes those a one-line change later.
