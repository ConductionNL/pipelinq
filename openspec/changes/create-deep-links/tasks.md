# Tasks

- [x] 1. OpenSpec deltas on ticket-list and lead-management: create deep link
- [x] 2. `?new=1` opens `RequestCreateDialog` on `/tickets`
- [x] 3. `?new=1` opens the lead create dialog on `/leads` (`LeadListView`)
- [x] 4. Remove `new` from the URL on save or cancel; create rights are enforced by OpenRegister on save (helper `src/services/createDeepLink.js`; tickets page follows with task 2)
- [x] 5. Tests (vitest): helper done in `tests/vitest/createDeepLink.spec.js`; tickets page to follow
