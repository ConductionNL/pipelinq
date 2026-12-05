# Tasks: admin-tab-components

- [x] 1.1 One component per tab under `src/views/settings/tabs/` (General, Connections, Integrations, Pos, Marketing), each with its own state, reads and saves; `Settings.vue` keeps the shell, the tabs, the address, the settings read and the re-import
- [x] 1.2 The tabs take `config`, `isAdmin`, `isConfigured` and emit `configChange` / `sectionSaved`; the root merges them
- [x] 1.3 The xWiki status check runs when Koppelingen opens for an administrator (`ConnectionsTab` `isAdmin` watcher), the lead sources and request channels are read when Algemeen opens with a register mapped (`GeneralTab` `isConfigured` watcher)
- [x] 1.4 Tests: `tests/vitest/adminSettingsLogic.spec.js` (each tab's logic, the root's hand-over), `tests/vitest/adminSettingsMounted.spec.js` (mounted page, Algemeen alone does not check xWiki), the source specs read the page through `tests/vitest/support/adminPageSource.js`; `tests/Unit/Settings/ConnectionsDeclarationTest.php` follows the marketing intelligence anchor to `MarketingTab.vue`
- [x] 1.5 e2e spec `tests/e2e/admin-tab-components.spec.ts` (Algemeen asks no xWiki status, Koppelingen asks once): written, runs in nightly
