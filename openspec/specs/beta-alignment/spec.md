# beta-alignment Specification

## Purpose
Keeps what pipelinq says about itself honest. The app store listing, the website pages and the docs may only claim a feature the code ships, and `appinfo/info.xml` must agree with itself on version, dependencies and supported platforms, so an administrator who installs pipelinq gets what the listing promised.

## Requirements

### Requirement: Marketing and docs surfaces SHALL only claim code-verified features
Pipelinq's public product page (conduction.nl) and `docs/intro.md` SHALL only
describe integrations, third-party connectors, and named data structures that
can be traced to actual code in `lib/` or `src/`. Any such claim without a
traceable implementation is a beta blocker and MUST be removed or corrected
before it ships.

#### Scenario: Product page feature claim traced to code
@e2e exclude covered by BetaAlignmentTest::testEveryIntroFeatureClaimIsTracedToCode (phpunit): every feature docs/intro.md claims (lead pipeline, clients and contacts, quotes that become the contract, contact moments, scheduled CSV export) is checked against the schema, service or controller that ships it
- **WHEN** the product page or `docs/intro.md` asserts a feature (e.g. "quotes
  become the contract", "contactmomenten", "scheduled CSV export")
- **THEN** a corresponding controller, service, schema, or manifest page
  exists in the repository at HEAD that implements it.

#### Scenario: Unverifiable integration claim is removed
@e2e exclude covered by BetaAlignmentTest::testNoThirdPartyProductIsClaimedWithoutCode (phpunit): a third-party product named in docs/intro.md or the info.xml description fails the test unless lib/ or src/ names its client
- **WHEN** a marketing surface claims an integration with a named third-party
  product or app (e.g. an accounting system, a document-signing app, a BI
  app)
- **THEN** that claim is removed unless a grep of `lib/`/`src/` finds the
  corresponding client, service, or dependency wiring it in.

### Requirement: info.xml version, dependency, and platform claims SHALL be internally consistent
`appinfo/info.xml` is the source of truth for the app version, licence, and
supported Nextcloud version range. Product-page and docs surfaces referencing
these values SHALL match `info.xml`, and any app-to-app dependency implied by
marketing copy (e.g. "Requires: OpenRegister") SHALL be documented in
`info.xml`'s `<dependencies>` block, even where the XML schema requires this
as a comment rather than a machine-checked tag.

#### Scenario: Docs Nextcloud version matches info.xml
@e2e exclude covered by tests/Unit/Settings/BetaAlignmentTest.php::testDocsNextcloudVersionMatchesInfoXml (phpunit): docs/installation.md states the info.xml range, and no doc states another minimum or maximum Nextcloud version
- **WHEN** `docs/installation.md` (or any other doc) states a minimum
  Nextcloud version
- **THEN** it matches `<nextcloud min-version="..." max-version="...">` in
  `appinfo/info.xml`.

#### Scenario: Claimed app dependency is documented in info.xml
@e2e exclude covered by tests/Unit/Settings/BetaAlignmentTest.php::testClaimedAppDependencyIsDocumentedInInfoXml (phpunit): the description says it requires OpenRegister, and the dependencies block carries one comment naming that dependency and lib/Settings/pipelinq_register.json as the code that proves it
- **WHEN** the app description or product page states the app requires
  another Conduction/Nextcloud app to function
- **THEN** `appinfo/info.xml`'s `<dependencies>` block carries a comment
  naming that dependency and the code location that proves it (since
  app-info.xsd has no native cross-app dependency tag).
</content>
