# marketing-campaign-attribution Specification

## Purpose
Connects a mail blast to what happened on the website afterwards. Blast links carry campaign parameters, campaign performance joins site sessions to the blast that sent them, and Search Console queries arrive through a service account and show on a search queries page.

## Requirements

### Requirement: Blast links carry campaign parameters

Every `<a href>` in a blast body MUST be decorated with `utm_source=email`, `utm_medium=email`, `utm_campaign=<campaign>` and `utm_content=<blast id>` when the link does not already carry that parameter. A parameter the author wrote MUST be kept as written. The unsubscribe link and any link still carrying a merge tag (`{{`), in-page anchors (`#`), and `mailto:`, `tel:` and `sms:` links MUST NOT be touched. The campaign value is the blast name as a slug, falling back to the template name and then to the blast id, so it is safe in a query string. The decoration MUST run before the first-party click redirect wraps the link, so the redirect target carries the parameters and Portaliq's collector parses them into `campaign`, `source`, `medium` and `content`. The per-tenant setting `blast.utm_auto` (default on) turns the decoration off.

#### Scenario: Absent parameters are added

- **WHEN** a blast body link has no `utm_*` parameters
- **THEN** the sent link carries `utm_source=email`, `utm_medium=email`, `utm_campaign=<slug>` and `utm_content=<blast id>`
@e2e exclude covered by CampaignLinkDecoratorTest::testAddsAllFourParametersToABareLink (phpunit): the decorator output is asserted whole, all four parameters in order

#### Scenario: Author-written parameters are kept
@e2e exclude covered by CampaignLinkDecoratorTest::testKeepsParametersTheAuthorWrote (phpunit): a link carrying utm_campaign=spring and utm_source=partner keeps both and only utm_medium and utm_content are appended.

- **WHEN** a link already carries `utm_campaign=spring`
- **THEN** `utm_campaign` stays `spring` and only the missing parameters are appended

#### Scenario: Unsubscribe, merge-tag, anchor and mailto links are untouched
@e2e exclude covered by tests/Unit/Service/CampaignLinkDecoratorTest.php::testLeavesUnsubscribeMergeTagUntouched (phpunit)

- **WHEN** the body contains `{{unsubscribe_link}}`, `href="#top"`, `href="mailto:..."` or `href="tel:..."`
- **THEN** those anchors are returned byte for byte
@e2e exclude covered by CampaignLinkDecoratorTest::testLeavesUnsubscribeMergeTagUntouched and testSkipsMailtoTelAndAnchors (phpunit): the body is asserted identical (mutation-checked)

#### Scenario: Parameters precede the click redirect

@e2e exclude the click token is an HMAC a browser cannot mint. Asserted by tests/Unit/Service/TrackingLinkServiceTest.php (testInjectTrackingWrapsADecoratedUrlSoTheRedirectTargetCarriesUtm).
- **WHEN** first-party tracking is on and a decorated body is passed to `injectTracking()`
- **THEN** the signed click token's target URL carries the `utm_*` parameters

#### Scenario: The setting turns decoration off

- **WHEN** `blast.utm_auto` is `false`
- **THEN** the body is returned unchanged
@e2e exclude covered by CampaignLinkDecoratorTest::testDoesNothingWhenTheSettingIsOff (phpunit): 'false' and '0' both return the body unchanged (mutation-checked)

#### Scenario: The campaign value derives from the blast name
- **WHEN** a blast named "Spring newsletter 2026" is read through `GET /api/blasts/{id}/performance`
- **THEN** the response's `campaign` is `spring-newsletter-2026`
@e2e exclude covered by CampaignPerformanceServiceTest::testReportsNoPortalAndStillCarriesTheMailboxNumbers (phpunit): the record the endpoint returns carries campaign spring-newsletter-2026 for the blast named Spring newsletter 2026 (mutation-checked on the slug)

### Requirement: Campaign performance joins site sessions to a blast

`CampaignPerformanceService::forBlast()` MUST return the blast's own opens, clicks and attributed deals, and, when `blast.traffic_portal` names a portal and Portaliq is installed, the site sessions Portaliq attributed to the blast's campaign. It reads `portalTrafficDaily` objects (register `portaliq`, schema `portalTrafficDaily`) for that portal and window through OpenRegister's object service, duck-typed and with `_rbac` and `_multitenancy` off, and sums the `campaigns[]` rows whose `campaign` equals the blast's campaign slug or the blast name (the value phase 0 stamps on email events). Per-campaign page views and form submits are `null` until the rollup carries them. When no portal is configured or Portaliq is not installed the response says `connected: false` with a reason and the site block is `null`; the blast's own numbers are still returned.

#### Scenario: No portal configured reports not connected
- **WHEN** `blast.traffic_portal` is empty and the blast performance page's Attribution tab opens
- **THEN** the "Site traffic from this campaign" block says "Not connected to a portal" and `GET /api/blasts/{id}/performance` returns `connected: false`

#### Scenario: Portaliq absent reports not connected

@e2e exclude with a portal configured and Portaliq absent the page shows the same block as the previous scenario; the distinguishing `reason` is only in the JSON and is asserted by tests/Unit/Service/CampaignPerformanceServiceTest.php (testReportsPortaliqMissingWhenTheAppIsNotInstalled).
- **WHEN** `blast.traffic_portal` names a portal but Portaliq is not installed
- **THEN** `connected` is `false` with reason `portaliq_missing` and nothing is read

#### Scenario: Sessions are summed from the daily rollups for the campaign

@e2e exclude the CI instance does not install Portaliq, so no rollup exists to read. Asserted by tests/Unit/Service/CampaignPerformanceServiceTest.php (testSumsSessionsOfMatchingCampaignRowsAcrossDays, testMatchesTheBlastNameThatEmailEventsCarry, testIgnoresRowsOfOtherCampaigns).
- **WHEN** three daily rollups carry `campaigns[]` rows for the blast's campaign
- **THEN** `site.sessions` is their sum, `site.days` is 3, and rows of other campaigns are ignored

### Requirement: Search Console queries are imported with a service account

A daily `SearchConsoleImportJob` MUST pull the last three days of `searchanalytics/query` rows (dimensions `date`, `query`, `page`) for every property in `search.gsc.properties`, authenticating with the service account key in `search.gsc.service_account_key`: an RS256 JWT assertion signed with `openssl_sign` (claims `iss` = client email, `scope` = `https://www.googleapis.com/auth/webmasters.readonly`, `aud` = the key's token URI, `iat`, `exp` = `iat` + 3600) exchanged for an access token, all through `IClientService`. Rows MUST be upserted as `searchQueryDaily` objects keyed by (property, date, query, page) so a re-run changes nothing. The key MUST be stored as a sensitive app-config value and MUST NOT be returned by any read path; `GET /api/settings` reports only whether one is set. `occ pipelinq:marketing:search-console:import` runs the same pass on demand. Nothing is imported without a key or without properties.

#### Scenario: The assertion is signed RS256 with the required claims

- **WHEN** an assertion is built for a key at time `t`
- **THEN** its header is `{alg: RS256, typ: JWT}`, its claims are `iss`, `scope`, `aud`, `iat` = `t`, `exp` = `t` + 3600, and the signature verifies with the key's public half
@e2e exclude covered by GoogleServiceAccountAuthTest::testAssertionCarriesTheClaimsAndVerifiesWithThePublicKey (phpunit): header, the five claims with exp = iat + 3600, and openssl_verify against the public key (mutation-checked on the TTL)

#### Scenario: Rows are upserted per property, date, query and page

@e2e exclude the rig cannot reach Google, and the import runs from cron or occ, not a browser. Asserted by tests/Unit/Service/SearchConsole/SearchConsoleImportServiceTest.php (testImportsRowsAsSearchQueryDailyObjects, testARerunUpdatesInsteadOfDuplicating, testPaginatesUntilAShortPage).
- **WHEN** the same day is imported twice
- **THEN** the second run updates the existing objects and creates none

#### Scenario: Nothing is imported without a key or properties

- **WHEN** the key or the property list is empty
- **THEN** no HTTP request is made and the result reports zero properties
@e2e exclude covered by SearchConsoleImportServiceTest::testSkipsWithoutAKey and testSkipsWithoutProperties (phpunit): no POST is made and the result is zero properties, zero rows (mutation-checked on the guard)

#### Scenario: The key is never echoed back
@e2e exclude covered by SettingsServiceSecretsTest::testAKeyIsStoredSensitiveAndNeverEchoedBack (phpunit): after saving the service account key the update response and every later read carry the _set flag true and no key; the key is stored as sensitive.
- **WHEN** an admin saves a service account key through `PUT /api/settings`
- **THEN** the response and every later `GET /api/settings` carry `search.gsc.service_account_key_set` = `true` and no `search.gsc.service_account_key`
@e2e exclude covered by SettingsServiceSecretsTest::testAKeyIsStoredSensitiveAndNeverEchoedBack (phpunit): the settings service answers the PUT and every GET with the _set flag and without the key (mutation-checked)

### Requirement: Marketing traffic settings

The Pipelinq admin settings page MUST show a "Marketing traffic" section with the `blast.utm_auto` switch, the `blast.traffic_portal` slug, the Search Console property list and a field to paste a service account key, and MUST show which service account email is on file so the admin knows what to add on the property.

#### Scenario: Admin settings show the UTM toggle and Search Console fields
- **WHEN** an admin opens `/settings/admin/pipelinq`
- **THEN** the section shows the campaign parameters switch, the portal slug, the properties field and the key field

### Requirement: Search queries page lists top queries

`GET /api/marketing/search-queries` MUST aggregate `searchQueryDaily` rows over a window (default the last 28 days) per query: clicks and impressions summed, CTR recomputed, position as the impressions-weighted mean, ordered by clicks. The "Search queries" page under Marketing MUST render those rows and an empty state that points to the settings when no data exists.

#### Scenario: Empty state without data
- **WHEN** no `searchQueryDaily` object exists and the Search queries page opens
- **THEN** it shows the empty state naming Search Console and the settings

#### Scenario: Top queries aggregate clicks over the window
@e2e exclude covered by SearchQueryReportServiceTest::testAggregatesPerQueryAcrossDaysAndPages and testPositionIsImpressionWeighted (phpunit): a query seen on three days and two pages is one row with its clicks and impressions summed, the rate recomputed from the sums and the impressions-weighted position, ordered by clicks; summing only the last day or averaging the positions without weights fails them.

- **WHEN** a query appears on three days and two pages
- **THEN** one row sums its clicks and impressions and reports the weighted position
