# Tasks: brp-monitor-moves-to-integriq (pipelinq)

Spec only in this PR. Build after integriq `brp-connection-monitor-from-pipelinq` and keepiq `connection-certificate-expiry-for-integriq`. Tier V1.

## 1. Move the settings

- [x] 1.1 Repair step `MoveBrpConnectionToIntegriq` as in design section 2: no overwrite, secrets only through integriq's event, keys cleared only after confirmation, report per key.
  - spec_ref: `specs/brp-lookup/spec.md#requirement-the-brp-connection-settings-move-to-integriq-once`
  - files: `lib/Repair/MoveBrpConnectionToIntegriq.php`, `lib/Event/BrpConnectionHandoverEvent.php` (the string-named event integriq listens for: settings and secrets in, an answer per part out), `appinfo/info.xml`, `tests/Unit/Repair/MoveBrpConnectionToIntegriqTest.php`, `tests/Unit/Event/BrpConnectionHandoverEventTest.php`
  - test: `vendor/bin/phpunit --no-coverage --filter MoveBrpConnectionToIntegriqTest`

## 2. Look up through integriq only

- [x] 2.1 Remove the direct OAuth2 and mTLS path from `HaalCentraalClient`; a missing or broken source gives the message from design section 4.
  - spec_ref: `specs/brp-lookup/spec.md#requirement-brp-person-lookup-goes-through-integriq-only`
  - files: `lib/Service/HaalCentraalClient.php`, its test
  - Built: the token exchange, the mTLS client, the direct `/personen` call, `getCertificateExpiry()`, `BrpOauthMessages` and `TimedResponse` are gone. Without integriq (`isConfigured()` is now `isInstalled('integriq')`) or when its source does not answer, `lookupPersoon()` throws `NO_SOURCE_MESSAGE` with status 503 and makes no call; `BrpController` answers that status with "BRP lookups go through integriq. Ask your administrator to set up the BRP connection there." (en, nl). Tests: `HaalCentraalClientTest`, `HaalCentraalClientGoldenTest`, `BrpLookupWithoutIntegriqTest`.

## 3. Remove the monitor

- [x] 3.1 Remove `BrpHealthCheckJob`, `BrpMonitorJob`, `BrpController::monitor` and its route, `BrpMonitor.vue`, its manifest page and registry entry, and the connection fields in `BrpAdminController`; clear `brp.monitor_report` and `brp.cert_health`.
  - spec_ref: `specs/brp-lookup/spec.md#requirement-pipelinq-does-not-monitor-the-brp-connection`
  - acceptance: `git grep -n "BrpMonitor\|BrpHealthCheck\|brp.cert_path" lib src appinfo` is empty
  - Built: the jobs, the monitor route, `BrpMonitor.vue` and its page were already gone, and `RemoveBrpMonitorState` clears the jobs and the two reports. This change takes the connection fields (`baseUrl`, `oauthEndpoint`, `clientId`, `clientSecret`, `certPath`, `keyPath`, `caBundle`) and the monitor's `healthTimezone` out of `BrpAdminController`; `GET /api/brp/settings` answers `connectionManagedBy: integriq`. `BrpAdminControllerTest`. The acceptance grep still lists two repair steps that must name the old keys and jobs to move or clear them: `MoveBrpConnectionToIntegriq` (reads `brp.cert_path`) and `RemoveBrpMonitorState` (the job class names it unregisters).

## 4. Verify

- [x] 4.1 `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, `npm run lint`, `npm run test:l10n` once before push.
  - Ran on the 2.1/3.1 branch: PHPUnit all green, phpstan clean, `npm run lint` 0 errors, `npm run test:l10n` OK. The phpmd and psalm findings that remain are the ones development already carries, in files this change does not add to.
- [x] 4.2 Live check: a BRP lookup on the customer workplace succeeds through integriq with the pipelinq keys cleared.
  - Live 28 Nov 2026 (sandbox NC 34 + MariaDB, OpenRegister main 90e8e364, integriq development with its shipped `brp-haalcentraal` source in mock mode, pipelinq development, Zuiddrecht set; pipelinq holds no BRP connection key). Found red first, three times, every lookup answering 503:
    1. `HaalCentraalClient` reached OpenRegister's BRP leaf over a loopback HTTP call to `/apps/openregister/api/integrations/brp/person`, which carries no session: OpenRegister answered 401 and pipelinq said "BRP lookups go through integriq". FIX: the client calls OpenRegister's `BrpPersonProviderInterface::lookupByBsn()` in process (bound in OpenRegister's ContractBindings; the HTTP endpoint is a thin wrapper around it). Tests `HaalCentraalClientTest`, `HaalCentraalClientGoldenTest` (stub `tests/Stubs/Service/Integration/Providers/BrpPersonProviderInterface.php`).
    2. Caching the person failed: `brpPersoon.birthCountry` allowed 2 characters while the BRP gives its four-digit country code (6030). FIX: `register.d/99-zzzzzzzz-brp-birth-country-code.json` (brpPersoon 1.1.0, maxLength 4). An existing install keeps its VARCHAR(2) column until OpenRegister widens it (OpenRegister retypes JSON columns but does not widen a VARCHAR when maxLength grows); the sandbox column was widened by hand to check the rest.
    3. Caching the person failed again: `lookupRequestId` and `gekoppeldContact` were required uuids written as '' (the request id is back-filled after the verzoek is saved; a lookup need not name a contact). FIX: `BrpController::remotePerson` writes neither when empty, and the fragment drops both from `required`. Tests `BrpPersonCacheSchemaTest`, `BrpLookupGoldenTest` (re-recorded).
  - After the fixes, as admin in `zuiddrecht-kcc`: `POST /api/brp/lookup` for 999990019 answers 200 with Jan Pieter de Tester (birthCountry 6030, sourceSystem HaalCentraal-BRP-v2.0, lookupRequestId back-filled), a second lookup answers from the cache; on the KCC Werkplek, New request, Look up in the BRP with 999994001 answers 200 and fills in Sanne de Vries as the client. Not this task: a KCC member who is not an administrator (daan.verbeek) is refused by OpenRegister on creating brpPersoon, brpLookupVerzoek and bsnAuditRecord objects, because those schemas grant no group; queued as an access question.
