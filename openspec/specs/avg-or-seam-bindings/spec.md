# avg-or-seam-bindings Specification

## Purpose

pipelinq plugs into OpenRegister's DSAR case engine through its seams: a BSN/BRP identity-verify provider (`pipelinq-bsn-brp`) and an AP-complaint regulator-escalate provider (`pipelinq-ap-complaint`), registered first-wins from pipelinq's bootstrap (ADR-019). The AVG case surface itself is OpenRegister's. From change avg-consume-or-workflow.

## Requirements

### Requirement: pipelinq registers a BSN/BRP identity-verify provider into OR's registry
pipelinq SHALL register an `IdentityVerifyProvider` implementing BSN/BRP/RvIG data-subject identity verification into OpenRegister's `IdentityVerifyRegistry` from pipelinq's own bootstrap, first-wins per ADR-019.
The provider MUST expose a stable id (matching the NL pack's `identityVerifyProvider` selector) and a verify-for-case operation returning exactly one of `verified`, `failed`, or `needs-more`. Registration MUST happen in `lib/AppInfo/Application.php` `register()`, mirroring OR's existing registry bootstrap, and MUST follow the registry's first-wins collision policy. pipelinq MUST NOT embed identity verification in any local AVG engine (that engine is retired).

#### Scenario: pipelinq's identity provider registers and is discoverable
@e2e exclude covered by AvgSeamPackSelectorTest::testTheIdentityProviderIsFoundByTheNlPackSelector (phpunit): boot hands OpenRegister's identity registry a provider found under the NL pack's identityVerifyProvider id; OpenRegister's own pack-selector resolution is OpenRegister's to test
- **WHEN** pipelinq boots on a gated install
- **THEN** its BSN/BRP `IdentityVerifyProvider` MUST be registered in OR's `IdentityVerifyRegistry` under the id named by the NL pack
- **AND** OR's case engine MUST be able to resolve it by that id via the pack selector

#### Scenario: The provider returns a three-state verify result
@e2e exclude covered by PipelinqBsnIdentityVerifyProviderTest::testTheFirstUsableBsnFieldIsLookedUp, ::testACaseWithoutABsnNeedsMore, ::testNoBrpRecordFails and ::testABrpErrorFailsClosedAndIsLogged (phpunit): verified, needs-more and failed, with a BRP error and a missing record failing closed
- **WHEN** OR's case engine verifies a data subject through pipelinq's provider
- **THEN** the result MUST be exactly one of `verified`, `failed`, or `needs-more`
- **AND** an unverifiable subject MUST NOT be reported as `verified` (fail-closed)

@e2e On a gated install, a steward advances a case to verifying and it verifies through pipelinq's registered BSN/BRP provider, returning a three-state result.

### Requirement: pipelinq registers an AP-complaint regulator-escalate provider into OR's registry
pipelinq SHALL register a `RegulatorEscalateProvider` implementing AP-complaint (Autoriteit Persoonsgegevens) escalation/dossier into OpenRegister's `RegulatorEscalateRegistry` from pipelinq's bootstrap, first-wins per ADR-019.
The provider MUST expose a stable id (matching the NL pack's `regulatorEscalateProvider` selector) and an escalate-for-case operation returning an outcome carrying a regulator reference and a status. Registration MUST happen in `lib/AppInfo/Application.php` `register()`, follow the registry's first-wins collision policy, and MUST NOT embed escalation in any local AVG engine (retired).

#### Scenario: pipelinq's regulator provider registers and is discoverable
@e2e exclude covered by AvgSeamPackSelectorTest::testTheRegulatorProviderIsFoundByTheNlPackSelector (phpunit): boot hands OpenRegister's regulator registry the AP-complaint provider found under the NL pack's regulatorEscalateProvider id; OpenRegister's own pack-selector resolution is OpenRegister's to test
- **WHEN** pipelinq boots on a gated install
- **THEN** its AP-complaint `RegulatorEscalateProvider` MUST be registered in OR's `RegulatorEscalateRegistry` under the id named by the NL pack
- **AND** OR's case engine MUST resolve it by that id via the pack selector

#### Scenario: Escalation returns a regulator reference and status
@e2e exclude covered by PipelinqApRegulatorEscalateProviderTest::testTheFirstUsableReferenceFieldWins and ::testACaseWithoutAnyIdentifierIsRefused (phpunit): an escalation carries an AP-KLACHT reference, and a case without an identifier is refused, not escalated
- **WHEN** OR's case engine escalates a case through pipelinq's provider
- **THEN** the outcome MUST carry a regulator reference and a status
- **AND** a failed escalation MUST NOT be reported as done (fail-closed)

@e2e On a gated install, a steward escalates a case and it routes through pipelinq's registered AP-complaint provider, returning a regulator reference and status.

### Requirement: pipelinq keeps no AVG case surface and leaves it to OpenRegister's own menu
pipelinq SHALL NOT render an AVG/DSAR case page of its own. OpenRegister's AVG case surface (`/apps/openregister/avg`, `AvgIndex.vue`) is the one place handlers work AVG requests, reached from OpenRegister's own navigation.
pipelinq MUST NOT retain any internal `AvgRequests`/`AvgIntake`/`AvgRequestDetail` route or page, and MUST NOT carry an AVG menu entry of its own: the deep-link entry this change first added was dropped by the nav-ia-cleanup IA revision (`_removalsNote` in `src/menu-layout.json`), because a bare link into another app's surface is noise in pipelinq's menu (ADR-044, ADR-047 Phase 3).

#### Scenario: A handler reaches the AVG cases in OpenRegister
- **WHEN** a handler opens OpenRegister's "GDPR / AVG processing register" menu entry
- **THEN** OpenRegister's AVG case surface MUST open at `/apps/openregister/avg`
- **AND** pipelinq MUST NOT render its own AVG dashboard/intake/detail pages

#### Scenario: No internal AVG route remains
@e2e exclude covered by tests/vitest/noInternalAvgSurface.spec.js (vitest): the bundled manifest and every manifest.d fragment hold no AvgRequests, AvgIntake or AvgRequestDetail page, component or menu entry and no `/avg` route, so no former AVG path resolves to a page; adding one fails it.
- **WHEN** pipelinq's manifest, menu layout and router are inspected after this change
- **THEN** no internal `AvgRequests`/`AvgIntake`/`AvgRequestDetail` route, page component or menu entry MUST remain
- **AND** opening a former AVG path in pipelinq MUST NOT render an AVG page

