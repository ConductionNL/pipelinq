# Tasks

- [x] 1. OpenSpec deltas on ticket-list and lead-management: create deep link
- [x] 2. `?new=1` opens `RequestCreateDialog` on `/tickets`
- [x] 3. `?new=1` opens the lead create dialog on `/leads` (the Leads manifest page, through the same redirect)
- [x] 4. Remove `new` from the URL on save or cancel; create rights are enforced by OpenRegister on save (the library's `?action=create` removes it; helper `src/services/createDeepLink.js`)
- [x] 5. Tests (vitest): `tests/vitest/createDeepLink.spec.js`
