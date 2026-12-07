# Tasks: marketing-articles-move-to-portaliq (pipelinq)

Spec only in this PR. Build after portaliq ships `marketing-articles-from-pipelinq` (schema, pages, usage event). Tier V1.

## 1. Read articles from portaliq

- [x] 1.1 `ArticleService::loadArticlesByIds()` reads register `portaliq`, schema `article`, guarded by `isInstalled('portaliq')`; empty result and a logged reason when portaliq is absent.
  - spec_ref: `specs/marketing-articles/spec.md#requirement-pipelinq-reads-marketing-articles-from-portaliq`
  - files: `lib/Service/ArticleService.php`, `tests/Unit/Service/ArticleServiceTest.php`
  - test: `vendor/bin/phpunit --no-coverage --filter ArticleServiceTest`
- [x] 1.2 The template article picker and the social post form list portaliq's published articles.
  - spec_ref: `specs/marketing-ui/spec.md#requirement-the-templates-form-lets-a-marketer-pick-articles`
  - files: `src/services/templateArticlePicker.js`, `src/dialogs/TemplateFormDialog.vue`, `src/views/social/SocialPostFormView.vue`

## 2. Contribute usages

- [x] 2.1 `ArticleUsageListener` answers portaliq's usage event for templates, blasts and social posts.
  - spec_ref: `specs/marketing-articles/spec.md#requirement-pipelinq-tells-portaliq-where-an-article-is-used`
  - files: `lib/Listener/ArticleUsageListener.php`, `lib/AppInfo/Application.php`, its test

## 3. Move the data

- [x] 3.1 Repair step `MoveMarketingArticlesToPortaliq` as in design section 4: idempotent by `legacyRef`, rewrites references, reports counts.
  - spec_ref: `specs/marketing-articles/spec.md#requirement-existing-pipelinq-articles-move-to-portaliq-once`
  - files: `lib/Repair/MoveMarketingArticlesToPortaliq.php`, `appinfo/info.xml`, its test
  - test: run twice on a seeded instance, second run reports `alreadyMoved` for all three demo articles
- [x] 3.2 Move the three demo articles from `lib/Settings/pipelinq_example_register.json` to portaliq's example data (portaliq PR).

## 4. Remove the pages and the write path

- [x] 4.1 Delete `src/manifest.d/77-marketing-articles.json`, the `Articles` Modules card, `ArticleFormView`, `ArticleEditModal`, `ArticleDetailFormDialog`, `ArticleContentSection`, `ArticleUsageSection`, `articlesApi.js`, `articleStatus.js`; add redirects for the old routes.
  - spec_ref: `specs/marketing-ui/spec.md#requirement-the-marketing-menu-no-longer-carries-articles`
  - acceptance: `tests/vitest/modulesPage.spec.js` counts one card fewer; `git grep -n "ArticleEditModal\|articlesApi" src/` is empty
- [x] 4.2 Remove `ArticleController` and the `/api/articles` routes; drop the `article` schema fragment only after the repair step reported zero failures on the release instances.
  - Built: `ArticleController`, its test and the eight `/api/articles` routes are gone (and from `openapi.json`). Left: dropping the `article` schema fragment waits for the repair step to report zero failures on the release instances, which needs a live run; until then the schema stays, with `migratedTo` (1.1.0) for the move.
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, OpenRegister main 9b45fde8, zuiddrecht example set): NOT zero: the repair step reports 'Article move failures: 0 moved, 0 already moved, 1 failed'. Reason in nextcloud.log: 'A new object starts in "draft"; "published" cannot be set when it is created.' (example-set article 'Zo scheidt u uw afval'): the move creates the portaliq article with its published status, which portaliq's lifecycle refuses on create. The schema fragment stays until the move creates the article as a draft and then moves it to its status.
  - Fix (branch `localhost-1/article-move-draft-first`): `PortaliqArticleStore::create()` now creates the portaliq copy as `draft` and moves it to its own status in one more save (`moveTo()`, a plain status update that takes the lifecycle transition); a refused move counts as failed, leaves the pipelinq article unmarked, and the next run moves the draft copy on. Needs a rerun of the repair step on the demo host before 4.2 can be ticked.
  - Laptop demo host, 7 Dec 2026 (localhost-1, NC 34.0.0 + PG 16, OpenRegister main 9b45fde8, zuiddrecht example set) with this draft-first move: the repair step reports 'Article move done: 1 moved, 0 already moved, 0 failed, 1 references rewritten' (before: 1 failed). Zero failures on the demo host; dropping the `article` schema fragment is handed back to a cloud lane.
  - Done 7 Dec 2026 (helper-filinq-1, overflow): the `article` schema left `97-marketing-articles.json` (the fragment keeps `campaignTemplate`, which 95/96 register), its `tags` labels in `98-shared-labels.json`, its 3 demo rows in the mock register, `SettingsLoadService`'s slug list and `LabelRenameService`'s targets (a rename in pipelinq's list no longer rewrites anything in portaliq). The social post's article picker reads portaliq's `article` (`78-social-publishing.json`), and the Zuiddrecht set seeds 'Zo scheidt u uw afval' straight into portaliq, `optional` so the set still installs without portaliq (OpenRegister lets an example set create in any lifecycle state). The move repair step stays for an instance that kept old rows; `article_schema` is listed as read without write. Delta on shared-labels: lead and client forms pick from the list. Tests: label rename golden re-recorded (article calls gone), counts one lower, `SharedLabelListSchemaTest::testTheArticleSchemaIsGone`.

## 5. Verify

- [x] 5.1 `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, `npm run lint`, `npm run test:l10n` once before push.
  - Ran here: `npm run lint` (0 errors), `npm run test:l10n` (OK), the whole PHPUnit unit suite and vitest suite, and phpcs, phpmd, psalm and phpstan on every touched lib file. `composer check:strict` itself refuses to run as root in the build container, so the full composer chain is left for a local run.
  - Run 29 Nov 2026 on development (with this change's code merged): `composer check:strict` (COMPOSER_ALLOW_SUPERUSER=1) ran the full chain; its only reds are the ones development carries for every branch (7 `DashboardWidgetLoadTest` cases that need a built js/, phpstan `CompanyRegistryHttp::$logger`, psalm needing PHP >= 8.3.16), none in this change's files. `npm run lint` 0 errors; `npm run test:l10n` OK (486 files, 3166 keys).
- [x] 5.2 Live check: a template naming a moved article previews the article's title and summary.
  - Live 29 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main, portaliq and pipelinq development): portaliq's example data carries the moved demo article "OpenRegister 3.0 is uit" (published); `GET /api/templates/articles` lists it from portaliq (`available: true`). A template "Nieuwsbrief december" with `articleIds` [that article] and `{{articles}}` in both bodies previews (`GET /api/templates/{id}/preview`) with `articles` = [{title "OpenRegister 3.0 is uit", summary "Schema's met een levenscyclus, …"}], the title in bodyHtml and the summary in bodyText.
