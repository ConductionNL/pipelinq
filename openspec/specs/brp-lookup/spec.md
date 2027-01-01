# brp-lookup Specification

**OpenSpec changes**: [vng-klantinteracties-leaf](../../changes/archive/2026-07-12-vng-klantinteracties-leaf/) _(archived 2026-07-12 — consumes this capability's 11-proef + `brpPersoon.bsnHash` flow for the AVG hash-only handling of VNG `partijIdentificator` BSNs; no requirement of this spec changes)_

## Purpose
An agent looks up a person in the BRP (Basisregistratie Personen) by BSN to fill in or verify a client, through integriq's `brp-haalcentraal` source over OpenRegister's BRP leaf, with no direct fallback. Every lookup leaves the audit trail the Wet BRP asks for, and a lookup returns the person it asked for or nothing.

## Requirements

### Requirement: BRP person lookup goes through integriq's source and keeps the Wet-BRP audit trail

The pipelinq BRP person-lookup client (`HaalCentraalClient`) SHALL query the OpenRegister BRP leaf (`GET /apps/openregister/api/integrations/brp/person?bsn=<bsn>`, ADR-022 — connection + credentials in integriq's source) via `IClientService` + `IURLGenerator` as an internal, server-side, `OCS-APIREQUEST` + `allow_local_address` call. The elfproef checksum + BSN masking (`BsnValidationService`) SHALL run before any external call, and the raw BSN SHALL NEVER be written to the log.

On HTTP 200 with a person the client SHALL map the leaf's raw `results[0]` HAL+JSON person through the EXISTING `normalisePerson()` exactly as before the re-point, and SHALL map the leaf's `meta` into the audit fields the consuming controller persists into the Wet-BRP `brpLookupVerzoek` record: `meta.correlationId → haalcentraalCorrelationId`, `meta.durationMs → responseDuurMs`, `meta.status → responseStatus`. A null correlation id SHALL be persisted as an absent field. On HTTP 200 with zero persons the client SHALL return not-found.

When the source cannot answer (integriq is absent, the source throws, or the leaf answers that it is unavailable or with a non-200), the client SHALL throw a `HaalCentraalException` with the no-source message and status 503 and SHALL make no direct call to Haal Centraal. `BsnValidationService` (elfproef + mask) and `normalisePerson()` are retained.

**Standards**: ADR-022 (apps consume OpenRegister abstractions; connection + credentials in OpenConnector), Wet BRP (audit trail: correlation id, response duration, response status), RvIG HaalCentraal Personen v2.0
**Feature tier**: V1 (BSN-verified contact enrichment)

#### Scenario: BRP lookup uses the OR leaf with audit metadata when it is available
@e2e exclude AVG-sensitive server transport: HaalCentraalClientTest::testLookupUsesOpenRegisterLeafWithMeta asserts the OR URL was hit, no direct call was made, and the full audit envelope (_correlationId, _responseDurationMs, _responseStatus). Driving a real BSN through a browser is not permissible and the transport choice is not observable in the UI.

- **WHEN** the OpenRegister `brp-haalcentraal` source is enabled and a BRP lookup runs after the elfproef passes
- **THEN** `HaalCentraalClient` calls `GET /apps/openregister/api/integrations/brp/person?bsn=…` (internal, OCS-APIREQUEST, allow_local_address), maps the raw `results[0]` through `normalisePerson()`, attaches `meta.correlationId`/`meta.durationMs`/`meta.status` as the audit metadata, and does NOT call the direct HaalCentraal endpoint

#### Scenario: BRP audit record carries what the integriq source answered
@e2e exclude server-side audit mapping with no UI surface: HaalCentraalClientTest::testLookupUsesOpenRegisterLeafWithMeta asserts the correlation id, duration and status are attached from the source's meta, and ::testLookupOpenRegisterLeafNullCorrelationId asserts a null correlation id is attached as absent.

- **WHEN** a BRP lookup succeeds through integriq's `brp-haalcentraal` source with a correlation id, a duration and a status in its `meta`
- **THEN** the person carries `_correlationId`, `_responseDurationMs` and `_responseStatus` from that `meta`, and a null correlation id is carried as an absent value, so the caller persists the same `brpLookupVerzoek` audit fields

#### Scenario: A source that does not answer fails the lookup without a direct call
@e2e exclude server-side transport with no UI surface: HaalCentraalClientTest::testLookupFailsWhenTheSourceDoesNotAnswer asserts the refusal with the no-source message and status 503 when the source throws, and ::testLookupFailsOnANon200Answer asserts the same for an unavailable answer; neither makes a direct Haal Centraal call.

- **WHEN** integriq's source throws, or answers that it is unavailable
- **THEN** `HaalCentraalClient::lookupPersoon` throws a `HaalCentraalException` with the no-source message and status 503
- **AND** no direct call to Haal Centraal is made, because there is no legacy fallback

#### Scenario: OR-200 with no person is treated as not-found
@e2e exclude covered by HaalCentraalClientTest::testLookupOpenRegisterLeafEmptyResultsIsNotFound (phpunit): a 200 with empty results from the OR leaf makes lookupPersoon return null through the empty sentinel

- **WHEN** the OR leaf returns HTTP 200 with an empty `results` array
- **THEN** `HaalCentraalClient::lookupPersoon` returns null (not-found) and makes no direct call

#### Scenario: the raw BSN is never logged on the source path or on a failed lookup
@e2e exclude log-content assertion with no UI surface: HaalCentraalClientTest::testRawBsnNeverLoggedOnOpenRegisterPath and ::testRawBsnNeverLoggedOnAFailedLookup record debug/info/warning/error and assert the BSN appears in no message and in no json_encode($context). Playwright cannot read the server log.

- **WHEN** a BRP lookup runs through the integriq source, or is refused because the source does not answer
- **THEN** only the masked BSN appears in any log message or context, the BSN is passed to the OR leaf in the query string only (the leaf places it in the upstream request body and never logs it), and no raw BSN is written to the log on either path

### Requirement: A BRP lookup can verify a client's identity

A BRP lookup with `verifiedClient` that finds the person MUST record on that client `identityVerifiedAt` (when), `identityVerifiedVia: BRP`, and the `identityCheck` the employee gave. The purpose binding and the audit record MUST be as for any lookup.

#### Scenario: Pieter verifies Sanne in a call
- GIVEN a call with Sanne de Vries, BSN 999994001 in the BRP
- WHEN Pieter looks her up from "Wie is het" with "Geboortedatum en adres gevraagd"
- THEN Sanne's client reads Gecontroleerd "Geboortedatum en adres gevraagd" and Bron "BRP, opgezocht" with today's date

### Requirement: The lookup reads the person it asked for

When the source answers several people, the lookup MUST read the person whose `burgerservicenummer` is the BSN asked for, and the first person when none of them carries it. It MUST read the name from both the English shape (`name`) and HaalCentraal's Dutch shape (`naam`).

#### Scenario: The source answers several people
@e2e exclude covered by HaalCentraalClientTest::testLookupReadsThePersonWhoseBsnItAskedFor (phpunit): of two persons in the answer the lookup reads the second, whose burgerservicenummer is the one asked for.
- GIVEN a BRP answer with two persons, the second carrying `burgerservicenummer` 999993653, the BSN asked for
- WHEN the lookup reads the answer
- THEN it reads the second person

#### Scenario: The Dutch shape
@e2e exclude covered by HaalCentraalClientTest::testLookupReadsTheDutchNameShape (phpunit): a person with naam.voornamen/voorvoegsel/geslachtsnaam and no name reads as givenNames Sanne, namePrefix de, surname Vries.
- GIVEN a HaalCentraal answer whose person carries `naam.voornamen` and `naam.geslachtsnaam` and no `name`
- WHEN the lookup reads the answer
- THEN it reads the given names and surname from `naam`

### Requirement: BRP person lookup goes through integriq only

pipelinq SHALL perform every BRP person lookup through integriq's `brp-haalcentraal` source. It SHALL NOT hold BRP connection settings, OAuth2 credentials or mTLS material, and SHALL NOT call Haal Centraal directly. When integriq is not installed or the source cannot answer, the lookup SHALL fail with a message that names integriq, and the failed attempt SHALL be written to the audit trail as today. Purpose (doelbinding), BSN validation, the Wet BRP audit trail, the cache, retention and who may look up SHALL stay in pipelinq.

#### Scenario: A lookup reaches the BRP through integriq
@e2e exclude covered by HaalCentraalClientTest::testLookupUsesOpenRegisterLeafWithMeta and BrpControllerTest::testLookupPersistsMetaIntoAuditRecord (phpunit): the lookup reaches integriq's source over the OpenRegister leaf with no direct call, and the controller answers the person and writes the brpLookupVerzoek audit record with the purpose binding, the source's correlation id and a hashed BSN; dropping that audit write fails the controller test. How the workplace shows the person is not covered

- **GIVEN** integriq's `brp-haalcentraal` source is set up
- **WHEN** an agent looks up a person on the customer workplace with a purpose
- **THEN** the person SHALL be shown and the audit trail SHALL record the lookup

#### Scenario: Without integriq a lookup fails and says why
@e2e exclude covered by HaalCentraalClientTest::testLookupFailsWithoutIntegriqAndCallsNothing (phpunit): without integriq lookupPersoon throws with the 'BRP lookups go through integriq' message and the person provider is never called; replacing the message fails it.


- **GIVEN** integriq is not installed
- **WHEN** an agent looks up a person
- **THEN** the lookup SHALL fail with a message that BRP lookups go through integriq
- **AND** no direct call to Haal Centraal SHALL be made

### Requirement: pipelinq does not monitor the BRP connection

pipelinq SHALL NOT offer a BRP monitor page, a certificate expiry check or a performance report of the BRP connection. Those belong to integriq, which watches every connection, and to keepiq, which holds the certificate.

#### Scenario: The BRP monitor is not in pipelinq

- **GIVEN** an administrator in pipelinq
- **WHEN** they look for the BRP monitor
- **THEN** pipelinq SHALL offer no such page
- **AND** the BRP settings section SHALL say that the connection and its certificate are managed in integriq, with a link there

### Requirement: The BRP connection settings move to integriq once

A repair step SHALL move pipelinq's BRP connection settings to integriq's `brp-haalcentraal` source: the base URL, OAuth endpoint and client id as source settings, and the client secret, certificate, key and CA bundle as keepiq secrets the source references. It SHALL NOT overwrite a value already set in integriq. It SHALL clear pipelinq's keys only after integriq confirms every reference resolves. It SHALL never log or store a secret outside keepiq, and SHALL be idempotent.

#### Scenario: Settings move and the keys are cleared

@e2e exclude a repair step has no browser surface; covered by MoveBrpConnectionToIntegriqTest.

- **GIVEN** pipelinq holds a base URL, client id, client secret and certificate paths, and integriq's source has none
- **WHEN** the repair step runs
- **THEN** the source SHALL hold the base URL and client id and references to keepiq secrets
- **AND** pipelinq's `brp.*` connection keys SHALL be empty

#### Scenario: A value already set in integriq is kept

@e2e exclude a repair step has no browser surface; covered by MoveBrpConnectionToIntegriqTest.

- **GIVEN** integriq's source already holds a different base URL
- **WHEN** the repair step runs
- **THEN** integriq's base URL SHALL be kept and the report SHALL name the conflict
