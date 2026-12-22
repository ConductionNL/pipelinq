---
status: done
---

# Spec: Marketing Email Open/Click Tracking

**OpenSpec changes**: [marketing-email-open-click-tracking](../../changes/archive/2026-07-12-marketing-email-open-click-tracking/) _(archived 2026-07-12)_

## Purpose

Defines first-party open and click tracking for marketing blasts, so open/click rates
work on the base tier regardless of ESP webhook support. A public open-pixel route and
a public click-redirect route (`#[PublicPage]` + `#[NoCSRFRequired]`) record telemetry
into the existing `blastDelivery` fields (`openedAt`, `firstClickAt`, `clickedUrls`,
`status`) and the existing `BlastService::updateBlastTotals()` roll-up, so the
marketing-analytics open-rate/click-rate metrics populate without a new event schema.
Tracking tokens are opaque, HMAC-signed (per-instance secret, `hash_equals` verify) and
contain no PII; render-time link/pixel injection is feature-flagged with today's
provider-webhook path as the untouched fallback. Consent/unsubscribe gating
(marketing-compliance) is unchanged.

**Standards**: AVG (data minimisation, retention); HMAC-SHA256 signed tokens
**Primary feature tier**: V1
**Related specs**: `marketing-blast`, `marketing-blast-delivery`, `marketing-analytics`, `marketing-compliance`

## Requirements

### Requirement: First-party open tracking pixel

Pipelinq SHALL expose a public, unauthenticated `GET /api/blast/track/open/{token}`
endpoint (`#[PublicPage]` + `#[NoCSRFRequired]`) that always returns a 1×1
transparent GIF (`image/gif`) with caching disabled, and — when the token is valid —
records an open on the addressed `blastDelivery`. The endpoint SHALL fail closed:
an absent, malformed, or expired token still returns the pixel (so the email renders)
but records nothing.

#### Scenario: Valid pixel hit records the open
@e2e exclude covered by BlastTrackingControllerTest::testOpenWithValidTokenRecordsAndReturnsPixel (phpunit): a valid token records the open through TrackingLinkService::recordOpen and answers 200 with a non-empty image/gif body; TrackingLinkServiceTest::testRecordOpenSetsOpenedAtAndUpdatesTotals and ::testRecordOpenIsIdempotent assert openedAt is set only once, status becomes opened and the blast totals are refreshed.

- **WHEN** a recipient's mail client loads the pixel with a valid token for a delivered `blastDelivery`
- **THEN** the endpoint returns a 1×1 GIF and sets `openedAt` (only if unset) and transitions the delivery `status` to `opened`
- **AND** the per-blast `totals.opened` is refreshed via `updateBlastTotals()`
@e2e exclude covered by BlastTrackingControllerTest::testOpenWithValidTokenRecordsAndReturnsPixel and TrackingLinkServiceTest::testRecordOpenSetsOpenedAtAndUpdatesTotals and testRecordOpenIsIdempotent (phpunit): a valid token answers 200 with a non-empty image/gif and no-store and records the open; the service sets openedAt only when unset, moves the delivery to opened and refreshes the blast totals once (each mutation-checked); the controller and the service are separate tests, not one chain

#### Scenario: Repeated opens do not double-count the first open

- **WHEN** the same pixel is loaded a second time
- **THEN** `openedAt` (first-open timestamp) is unchanged and `totals.opened` still counts the delivery once

#### Scenario: Bad token returns a pixel but records nothing
@e2e exclude covered by BlastTrackingControllerTest::testOpenWithInvalidTokenRecordsNothingButReturnsPixel (phpunit): a token that fails verification answers 200 image/gif, TrackingLinkService::recordOpen is never called, and no exception reaches the caller (mutation-checked)

- **WHEN** the pixel is requested with a missing, tampered, or expired token
- **THEN** the endpoint returns the 1×1 GIF and writes no open (fail closed), never raising a 500

### Requirement: First-party click tracking redirect

Pipelinq SHALL expose a public `GET /api/blast/track/click/{token}` endpoint
(`#[PublicPage]` + `#[NoCSRFRequired]`) that verifies the token, records the click on
the addressed `blastDelivery`, and issues a 302 redirect to the original target URL
carried by the token. On an invalid token the endpoint SHALL NOT redirect to an
attacker-supplied location — it SHALL return a 4xx.

#### Scenario: Valid click records and redirects
@e2e exclude covered by BlastTrackingControllerTest::testClickWithValidTokenRedirectsAndRecords (phpunit): a valid token records the click for the delivery and URL through TrackingLinkService::recordClick and 302-redirects to the decoded target, utm_campaign kept; TrackingLinkServiceTest::testRecordClickDelegatesToAttributionServiceAndUpdatesTotals asserts recordClick goes through AttributionService::recordClick and refreshes the blast totals.

- **WHEN** a recipient clicks a tracked link with a valid token
- **THEN** the endpoint records the click (sets `firstClickAt` if unset, appends the URL to `clickedUrls`, bumps `status` toward `clicked`) and 302-redirects to the decoded target URL
- **AND** `totals.clicked` is refreshed and `utm_campaign` attribution is preserved via the existing `AttributionService::recordClick()` path

#### Scenario: Tampered click token is rejected
@e2e exclude covered by BlastTrackingControllerTest::testClickWithInvalidTokenReturns410AndDoesNotRedirect (phpunit): a token that fails verification answers 410 as a JSON response (no redirect) and TrackingLinkService::recordClick is never called (mutation-checked)

- **WHEN** the click token's signature does not verify (or it is expired)
- **THEN** the endpoint returns a 4xx and performs no redirect and no record — the target URL bound in the token is trusted only after the signature verifies

### Requirement: Tracking tokens are HMAC-signed and PII-free

@e2e exclude both scenarios are properties of the TOKEN STRING and of the comparison used to verify it: "the payload encodes no PII" and "verification is constant-time" (`hash_equals`, not `===`). Neither has any rendered form, and a timing property is specifically not observable through a browser. Asserted by tests/Unit/Service/TrackingLinkServiceTest.php (testOpenTokenRoundTrip, testClickTokenRoundTrip, testVerifyTokenRejectsTamperedToken, testVerifyTokenRejectsMalformedToken, testVerifyTokenRejectsExpiredToken).

Tracking tokens SHALL be opaque, encoding only the `blastDelivery` UUID (and, for
clicks, the target URL) plus an issue/expiry timestamp, signed with a per-instance
secret from app-config using `hash_hmac('sha256', …)` and verified with the
constant-time `hash_equals`, mirroring the existing `PortalController::signLink()` /
`PortalTokenService` precedent. A tracking URL SHALL NOT contain the recipient's
email address, name, or any other personal identifier.

#### Scenario: Token carries no PII
- **WHEN** a tracking URL is generated for a recipient
- **THEN** the URL path contains only the opaque signed token — no email, name, or contact id in cleartext

#### Scenario: Signature verification is constant-time
- **WHEN** a token signature is checked
- **THEN** verification uses `hash_equals` against the recomputed HMAC and rejects any mismatch

### Requirement: Render-time injection is feature-flagged with a provider fallback


A `TrackingLinkService` SHALL rewrite `<a href>` links to the click-redirect and
append the open pixel to a blast email at per-delivery render time, only when the
`blast.first_party_tracking` admin setting is enabled. When the flag is off, blast
rendering SHALL behave exactly as today (tracking deferred to the openconnector
source / provider webhooks). Injection SHALL NOT alter the unsubscribe link or the
compliance footer required by marketing-compliance.

#### Scenario: Flag on injects first-party tracking
- **WHEN** `blast.first_party_tracking` is enabled and a delivery is rendered
- **THEN** each outbound link is rewritten to a signed click-redirect and a signed open pixel is appended, while `{{unsubscribe_link}}` and the physical-address block are left intact

#### Scenario: Flag off preserves current behaviour
@e2e exclude covered by BlastServiceTest::testSendOneDeliveryDoesNotInjectTrackingWhenFlagOff (phpunit): with first-party tracking off the delivery is sent with its rendered body unchanged and TrackingLinkService is never resolved.
- **WHEN** `blast.first_party_tracking` is disabled
- **THEN** the rendered email is unchanged from today and open/click telemetry continues to arrive only via provider webhooks

### Requirement: Events roll into the existing analytics surface with a retention posture

Recorded opens and clicks SHALL use the existing `blastDelivery` fields and the
existing `BlastService::updateBlastTotals()` roll-up, so the marketing-analytics
open-rate / click-rate metrics populate without a new event schema. Per-recipient
tracking events SHALL be retained only as long as the parent blast/delivery records,
and the retention posture SHALL be documented.

#### Scenario: Analytics open/click rates populate first-party

@e2e exclude the rendered half of this — the Overview table's open-rate and click-rate columns, derived from `blast.totals` — IS asserted end to end by tests/e2e/spec-coverage/marketing.spec.ts ("the Overview tab lists blasts with delivery rates in sortable columns"). What is left, and what this scenario is actually about, is the PROVENANCE of those totals: that a first-party recorded open reaches the same `updateBlastTotals()` roll-up as a webhook-sourced one. Provenance is not visible in the rendered percentage — both sources produce an identical column — and the first-party path needs a valid HMAC token a browser cannot mint. Asserted by tests/Unit/Service/TrackingLinkServiceTest.php (testRecordOpenSetsOpenedAtAndUpdatesTotals, testRecordClickDelegatesToAttributionServiceAndUpdatesTotals) and tests/Unit/Service/BlastServiceTest.php (testUpdateBlastTotalsRecountsByStatus, testUpdateBlastTotalsZeroesAllStatusesWhenNoDeliveries).
- **WHEN** first-party tracking has recorded opens and clicks for a blast
- **THEN** the marketing-analytics Overview table's open-rate and click-rate columns reflect them, derived from `blast.totals` exactly as for webhook-sourced events

### Requirement: Opens and clicks are reported to Portaliq as email traffic events

An open or click MUST be reported to Portaliq's traffic collector as an email event
when a portal is configured. The app-config key `blast.traffic_portal` names the
Portaliq portal slug; when it is empty, or Portaliq's
`OCA\Portaliq\Service\TrafficIngestService` is not loadable, the report is skipped
silently and the `blastDelivery` write is unaffected. The report runs strictly AFTER
the `blastDelivery` write and the `updateBlastTotals()` roll-up. The event follows the
fleet traffic contract's server-side shape: `name` `email_open` or `email_click`,
`sequence` 0 or 1, `pageLocation` the clicked URL or `mailto:blast/<blastId>`,
`campaign` the blast name, `source` and `medium` `email`, `blastRef` and `contactRef`.
It MUST NOT carry a client id, an email address, an IP address or a user agent.

#### Scenario: Portal configured and Portaliq installed ingests one email event

@e2e exclude the CI instance does not install Portaliq (.github/workflows/code-quality.yml pins `additional-apps` to openregister and planninq), so Portaliq's ingest service is never loadable there, and the recording path needs a valid HMAC token a browser cannot mint. Asserted by tests/Unit/Service/TrafficEventEmitterTest.php (testOpenEventMatchesTheContract, testClickEventCarriesTheClickedUrl, testEventCarriesNoPii, testCampaignFallsBackToTemplateIdThenBlastId) and tests/Unit/Service/TrackingLinkServiceTest.php (testRecordOpenReportsToTrafficAfterSaveAndTotals, testRecordClickReportsToTrafficWithTheClickedUrl).
- **WHEN** `blast.traffic_portal` names a portal, Portaliq's ingest service is loadable, and a valid open token is recorded
- **THEN** exactly one `email_open` event with `blastRef`, `contactRef`, `source` and `medium` `email` and no email address, IP or client id is passed to `ingest()` for that portal, after the `blastDelivery` write and the totals roll-up

#### Scenario: No portal configured sends nothing and still records

- **WHEN** `blast.traffic_portal` is empty and a valid open or click token is recorded
- **THEN** nothing is sent to Portaliq and the delivery is recorded exactly as before

#### Scenario: Portaliq absent skips the report and the pixel still answers
- **WHEN** `blast.traffic_portal` names a portal but Portaliq is not installed
- **THEN** the open pixel still answers 200 `image/gif` with caching disabled, nothing is sent, and an unverified token leaves the delivery untouched

#### Scenario: A failing ingest never loses the record

- **WHEN** `ingest()` throws or the service cannot be resolved
- **THEN** the delivery is still recorded, the totals are still refreshed, the failure is logged at warning, and the pixel or redirect still answers

## Follow-ups

- **`blast.totals` aggregation migration** (ADR-031 declarative-vs-imperative): the
  per-blast totals roll-up (`BlastService::updateBlastTotals()`) remains imperative —
  reused as-is by this change rather than migrated to
  `x-openregister-aggregations`. A future change may migrate it; out of scope here
  per the design.md Open Questions ruling and the orchestrator's ruling for this
  build (noted explicitly as deferred, not implemented).
