# Tasks: client portal account

- [ ] 1. `client.portal` in a register.d fragment, a select whose options come from portaliq's published portals, hidden without portaliq. Verify: `npm run check:register`, vitest for the option loader.
- [ ] 2. Contact row action "Portaalaccount aanmaken" on ClientDetail, gated on `GET /apps/portaliq/api/accounts/for-object?portal=`. Verify: vitest for the action module and the dialog. (2a done: `src/services/portalAccountActions.js` with availability, create and resend, `tests/vitest/portalAccountActions.spec.js`; 2b, drawing it in the contacts widget, is next.)
- [ ] 3. State chip ("Uitgenodigd", "Actief") and "Uitnodiging opnieuw sturen". Verify: vitest.
- [ ] 4. Copy in en and nl (`l10n/source`), `npm run l10n:build`. Verify: `npm run check:l10n-js`, `npm run test:l10n`.
- [ ] 5. The conduction example set gives each client its portal. Verify: the seeded client page shows the action.
- [ ] 6. Merge after portaliq `client-account-invitation`. Verify: the PR body says so.
