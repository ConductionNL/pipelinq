# Tasks: platform-properties

## 1. Tags
- [x] 1.1 Add `@spec openspec/specs/platform-properties/spec.md#REQ-PLAT-004` to `lib/AppInfo/Application.php` (class docblock) and `#REQ-PLAT-005` to the class docblock of each controller that has a `#[PublicPage]` method (V1)
- [x] 1.2 Add an XML comment `<!-- @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-001, #REQ-PLAT-002 -->` above `<licence>` in `appinfo/info.xml` (V1)

## 2. Checks that keep the properties true
- [x] 2.1 `tests/Unit/Platform/AppInfoPropertiesTest.php`: reads `appinfo/info.xml` and `LICENSE`; asserts `<licence>EUPL-1.2</licence>`, that `LICENSE` is the EUPL-1.2 text, and that `openregister` is the only dependency `src/manifest.json` marks required (the others carry `"required": false`) (REQ-PLAT-001, REQ-PLAT-002) (V1)
- [x] 2.2 Same test: asserts no file under `lib/` contains a seat or licence-key check (`maxUsers`, `seatCount`, `licenseKey`, `licenceKey`) (REQ-PLAT-003) (V1)
- [x] 2.3 Same test: parses `appinfo/routes.php` and the controllers and asserts every routed method carries a Nextcloud access attribute, and that every `#[PublicPage]` method is listed in an allow-list in the test with the token or signature check it relies on (REQ-PLAT-005) (V1)
  - Built: `AppInfoPropertiesTest::testEveryRouteDeclaresItsAccessPosture()` and `testEveryPublicRouteNamesItsCheck()` (`PUBLIC_ROUTES` with each route's check, `ADMIN_DEFAULT_ROUTES` pinned for the admin-only default); green on development.

## 3. House style
- [x] 3.1 Add a stylelint rule (`color-no-hex` with `ignore` for CSS custom property fallbacks) to `.stylelintrc` scoped to `src/**/*.vue` and `css/**/*.css` (REQ-PLAT-006) (V1)
- [x] 3.2 Replace the hard-coded hex colours in the 31 `.vue` files a grep finds on development (`grep -rlE '#[0-9a-fA-F]{6}\b' src --include=*.vue`) with Nextcloud theme variables (`--color-primary-element`, `--color-main-text`, `--color-error`, `--color-success`, ...); keep a hex only as the fallback of a `var()` (V1)
- [x] 3.3 Verify live with thematiq on: the dashboard, a client page and the pipeline board take the configured colours (V1)
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main, thematiq development 7097752, pipelinq development; Playwright at 1440 px as agent1): without a token set the dashboard, client Anna de Vries and the pipeline board draw their primary buttons, links, header links, stage dots and bar segments in Nextcloud's `--color-primary-element` `#00679e` (18, 31 and 21 painted properties). With `token_set` `amsterdam` the same pages read `--color-primary-element` `#004699` and paint it on 45, 103 and 70 properties, and a scan of every visible element in the app content finds no `#00679e` or `#0082c9` left.

## 4. Matrix
- [x] 4.1 When the tasks are done, archive this change and repoint the six rows in `openspec/parity/capabilities.json` from `built.change` to `built.spec: openspec/specs/platform-properties`
  - Done 28 Nov 2026: archived; the six rows read `built.spec: openspec/specs/platform-properties` with their requirements there (6 REQs -> 6).
