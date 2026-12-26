# Tasks: client portal account

- [x] 1. `client.portal` in a register.d fragment (a string slug; portaliq owns the portals). Verify: `clientCustomFields.spec.js` (shipped client properties), register PHPUnit. The form offers portaliq's published portals (`x-options-from` on `portaliq/portal`, `status: published`, slug as value, title as label, `hideWhenEmpty`).
- [x] 2. Contact row action "Create portal account" (nl "Portaalaccount aanmaken") on ClientDetail's contacts list (`content.rowActions`, `gate: "portal-account"`), drawn only when the client's portal is open to the clerk (`portalAccountGate.js`, `ContactAwareObjectListWidget`); it opens `PortalAccountDialog`. Verify: `portalAccountActions.spec.js`, `portalAccountGate.spec.js`, `portalAccountDialog.spec.js`, `contactListPortalAccountAction.spec.js`.
- [x] 3. The dialog shows the state (none, invited, active) and "Send invitation again" (nl "Uitnodiging opnieuw sturen") for an invited account. Verify: `portalAccountDialog.spec.js`.
- [x] 4. Copy in en and nl (`l10n/source`), `npm run l10n:build`. Verify: `npm run check:l10n-js`, `npm run test:l10n`.
- [x] 5. The conduction example set gives each client its portal: the commonground.nu client `mijn-commonground`, the other eight `mijn-conduction`. Verify: the seeded client page shows the action (laptop check, not run here).
- [x] 6. Merge after portaliq `client-account-invitation`: its code is on portaliq main, and this change is on pipelinq main.
