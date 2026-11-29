# Tasks: admin-tab-in-fragment

- [x] 1.1 Raise `@conduction/nextcloud-vue` to `^2.259.0` and pass `tabInFragment` to `CnAdminSettingsShell` in `src/views/settings/Settings.vue`
- [x] 1.2 Read the open tab from the fragment; rewrite an old `?tab=<id>[#<section>]` link to `#<id>` and scroll to the section once (`tabFromAddress`, `scrollToPendingSection`)
- [x] 1.3 The customer lookup link on the till tab is `#pos-lookup`
- [x] 1.4 Tests: `tests/vitest/adminSettingsLogic.spec.js` (fragment, old link rewritten, section scrolled once), `tests/vitest/adminSettingsTabs.spec.js` (shell props, link)
- [x] 1.5 e2e spec `tests/e2e/admin-tab-in-fragment.spec.ts` (`#connections` opens Koppelingen; an old `?tab=marketing` link lands on `#marketing`): written, runs in nightly
