---
status: in-progress
---

# Portal Contribution Specification

**Spec refs**: hydra ADR-046 (portaliq external portal, contract v2), ADR-005 (server-derived subject), ADR-022 (apps consume OR abstractions)
**Change**: `openspec/changes/portal-contribution/` (Wave 1 — tracking issue Conduction/pipelinq#343; requirement text below mirrors the in-flight change delta and is authoritative once the change archives)

## Purpose

Declare pipelinq's contribution to portaliq, the ONE shared external portal for
people without Nextcloud accounts: which OpenRegister collections a `client`
(B2B org contact) or `customer` (B2C) subject may read, and which whitelisted
create-actions they may perform. The contribution is a single dependency-free
class discovered by convention FQCN and duck-typed by portaliq — pipelinq is
inert without portaliq installed. The claim-names contract
(`claims.pipelinq.clientId` / `contactId` / `customerUid`), the
schema→scopeField→claim scoping map, and the internal-data exclusions
(contactmoment, booking, berichtenboxMessage) are specified in the change's
`design.md` and are STABLE once shipped.

## Requirements

### Requirement: Dependency-Free Provider Discovery

pipelinq MUST expose exactly one portal contribution class at the convention FQCN `OCA\Pipelinq\Portal\PortalContributionProvider`. The class MUST be plain and dependency-free: no portaliq imports, no `implements` clause, no info.xml dependency, no constructor dependencies — portaliq duck-types it via `method_exists()`, and without portaliq installed the class MUST be inert (pipelinq behaves exactly as before). It MUST implement both `getAudiences(): array` (contract v2) and `getAudience(): string` (contract v1 fallback returning the primary audience).

#### Scenario: Provider is discoverable and inert without portaliq

- **WHEN** the class `OCA\Pipelinq\Portal\PortalContributionProvider` is constructed directly (no container, no portaliq)
- **THEN** construction MUST succeed without any portaliq class being loadable
- **AND** the class MUST declare no constructor parameters and reference no portaliq symbol
- `@e2e exclude` discovery is portaliq-side; pipelinq-side inertness is pinned by direct-construction PHPUnit tests

#### Scenario: Audiences advertised on both contract versions

- **WHEN** portaliq probes the provider
- **THEN** `getAudiences()` MUST return `['client', 'customer']`
- **AND** `getAudience()` MUST return `'client'` (the primary audience) for v1 registries
- `@e2e exclude` pure data contract with no UI in pipelinq; asserted by PHPUnit

### Requirement: Client Audience Contribution

For a subject with `audience = 'client'`, `getContribution()` MUST return a manifest whose collections expose exactly `request`, `complaint`, and `contract` from the `pipelinq` register — scoped by `client`, `client`, and `clientRef` respectively, all via `scopeClaim: "clientId"` (the pipelinq `client` object UUID) — and whose actions whitelist exactly two `create` actions: `request` with fields `title`, `description`, `category` and `complaint` with fields `title`, `description`, `category`. No action may expose `status`, assignment, pipeline/queue, or SLA fields.

#### Scenario: Client sees org-scoped read collections

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain collections for `request` (scopeField `client`), `complaint` (scopeField `client`) and `contract` (scopeField `clientRef`), each with `scopeClaim` `clientId`, register `pipelinq`, `listable: true`
- **AND** it MUST NOT contain a `contactmoment` collection (internal `notes` would leak — see the change design.md exclusions)
- `@e2e exclude` portal rendering happens in portaliq, not pipelinq CI; manifest shape pinned by PHPUnit

#### Scenario: Client create actions are conservative whitelists

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest actions MUST be exactly `create request` (fields `title`, `description`, `category`) and `create complaint` (fields `title`, `description`, `category`)
- **AND** no action field list may include `status`, `assignee`, `assignedTo`, `priority`, `pipeline`, `queue`, `stage`, or any SLA property
- `@e2e exclude` whitelist is declarative data enforced portaliq-side; pinned by PHPUnit

### Requirement: Customer Audience Contribution

For a subject with `audience = 'customer'`, `getContribution()` MUST return a manifest whose collections expose exactly `avgVerzoek` (scopeField `verzoekerContact`, `scopeClaim: "contactId"`, `minTrust: "substantial"`) and `customerLoyaltyAccount` (scopeField `customerId`, `scopeClaim: "customerUid"`) from the `pipelinq` register, and whose actions whitelist exactly one `create` action: `avgVerzoek` (DSAR intake) with fields `artikel`, `specifiekeVraag`, `scope`. Lifecycle, handler, deadline and verification properties MUST stay server-side.

#### Scenario: Customer sees own DSAR and loyalty surfaces

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain an `avgVerzoek` collection scoped by `verzoekerContact` via claim `contactId` with `minTrust` `substantial`
- **AND** a `customerLoyaltyAccount` collection scoped by `customerId` via claim `customerUid`
- **AND** it MUST NOT contain `booking` (staff-only `internalNotes` — see the change design.md) or any `berichtenboxMessage` inbox (BSN-scoped, not a contact/customer UUID ref)
- `@e2e exclude` portal rendering happens in portaliq, not pipelinq CI; manifest shape pinned by PHPUnit

#### Scenario: DSAR intake is the only customer action

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest actions MUST be exactly `create avgVerzoek` with fields `artikel`, `specifiekeVraag`, `scope`
- **AND** the field list MUST NOT include `status`, `behandelaar`, `verzoekerBsn`, `verzoekerBsnGeverifieerd`, `wettelijkeTermijnVerloopt`, or any retention/outcome property
- `@e2e exclude` whitelist is declarative data enforced portaliq-side; pinned by PHPUnit

### Requirement: Fail-Closed Contribution

`getContribution()` MUST return `null` for any subject whose `audience` is not one pipelinq serves (including a missing audience key), and MUST branch only on server-derived subject data (`subjectRef`, `audience`, `organisation`, `trust`) — never on client-supplied input. The manifest MUST NOT contain `endpoint` actions in Wave 1.

#### Scenario: Unknown audience yields null

- **WHEN** `getContribution()` is called with `audience` `'supplier'`, an empty subject, or no audience key
- **THEN** it MUST return `null` in every case
- `@e2e exclude` negative-path data contract; asserted by PHPUnit

#### Scenario: No endpoint actions in Wave 1

- **WHEN** `getContribution()` is called for any served audience
- **THEN** every declared action MUST have `type = 'create'` (receiver-side assertion verification does not exist yet)
- `@e2e exclude` static manifest property; asserted by PHPUnit

### Requirement: Field-Projected Client Contactmoment Collection

For a subject with `audience = 'client'`, `getContribution()` MUST return a manifest whose collections include `contactmoment` from the `pipelinq` register, scoped by `client` via `scopeClaim: "clientId"`, with a `fields` whitelist of exactly `subject`, `channel`, `outcome`, `contactedAt`. The whitelist MUST NOT include any staff-only or internal property — `summary`, `notes`, `channelMetadata`, `duration`, `agent`, `contactsUid`, the linking refs, or any CTI union field (recording URL, disposition notes, telephony numbers).

#### Scenario: Client contactmoment is field-projected to client-safe facts

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain a `contactmoment` collection (id `clientContactmoments`, scopeField `client`, `scopeClaim` `clientId`, register `pipelinq`, `listable: true`) with `fields` exactly `["subject", "channel", "outcome", "contactedAt"]`
- **AND** the `fields` whitelist MUST NOT contain `notes`, `channelMetadata`, `duration`, `agent`, `contactsUid`, `summary`, `recording_url`, or `disposition_notes`
- `@e2e exclude` projection is enforced portaliq-side after per-row verification; pipelinq ships only the declarative whitelist, pinned by PHPUnit — no pipelinq UI renders it

### Requirement: Field-Projected Customer Booking Collection

For a subject with `audience = 'customer'`, `getContribution()` MUST return a manifest whose collections include `booking` from the `pipelinq` register, scoped by `customerId` via `scopeClaim: "customerUid"` (the Nextcloud addressbook contact-UID identity space, NOT the pipelinq `contact` object UUID), gated at `minTrust: "substantial"`, with a `fields` whitelist of exactly `serviceId`, `startAt`, `endAt`, `status`, `notes`, `depositAmount`, `depositPaidAt`. The whitelist MUST NOT include `internalNotes`, `statusHistory`, `resourceAssignments`, cancellation-actor fields, or provenance/ops timestamps.

#### Scenario: Customer booking is field-projected and trust-gated

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain a `booking` collection (id `customerBookings`, scopeField `customerId`, `scopeClaim` `customerUid`, `minTrust` `substantial`, register `pipelinq`, `listable: true`) with `fields` exactly `["serviceId", "startAt", "endAt", "status", "notes", "depositAmount", "depositPaidAt"]`
- **AND** the `fields` whitelist MUST NOT contain `internalNotes`, `statusHistory`, `resourceAssignments`, `source`, `cancelledBy`, `cancellationReason`, or `previousBookingId`
- `@e2e exclude` booking projection + trust gate are declarative data enforced portaliq-side; pinned by PHPUnit, no pipelinq CI UI

### Requirement: Projection Whitelists Track The Shipped Register

Every field declared in a collection `fields` whitelist MUST exist as a property on the collection's schema in the shipped register config (`pipelinq_register.json` + `register.d/*.json`, union-merged), so a register drift (renamed or removed field) fails a pin test instead of silently dropping a projected column. `berichtenboxMessage` MUST remain excluded from all audiences (BSN-scoped, not a contact/customer UUID domain ref).

#### Scenario: Projected fields exist on the schema; Berichtenbox stays excluded

- **WHEN** the register-drift pin test loads the schema property universe at HEAD
- **THEN** every `fields` entry on every collection MUST resolve to a real property on that collection's schema
- **AND** no manifest for any audience may contain a `berichtenboxMessage` collection
- `@e2e exclude` register-drift is a static config invariant asserted by PHPUnit against the shipped JSON; no runtime UI

### Requirement: A portal assertion is verified with portaliq's dedicated secret only (REQ-PVS-001)

The app SHALL verify a portal assertion only with portaliq's dedicated `jwt_signing_secret`, read decrypted through `IAppConfig`. It SHALL NOT fall back to the Nextcloud instance `secret` or any other key. When portaliq's secret is empty or shorter than 16 characters, every assertion SHALL be refused.

#### Scenario: Portaliq's secret is missing
- GIVEN portaliq has no dedicated signing secret
- WHEN a request arrives with an assertion signed with the Nextcloud instance secret
- THEN the app refuses it as if it carried no assertion
- @e2e exclude pinned by `PortalAssertionVerifierTest::testNoFallbackToTheInstanceSecret`

### Requirement: A client accepts their own quote in the portal

Pipelinq MUST contribute to the `customer` audience a collection `myQuotes` of the quotes (`salesQuote`) whose `client` is the client the portal account names (`clientRef`), a page `quotes` that lists them with the one opened, and an endpoint action `acceptQuote` on a quote of that collection whose status is `sent`. The action MUST ask three statements as required ticks and the client's name as a signature. The receiver (`POST /api/portal/quotes/accept`) MUST take the subject and the client only from portaliq's verified assertion, MUST answer 404 for a quote whose `client` is not that client, 409 for a quote that is not `sent` and 422 for a missing statement or a blank name, and otherwise MUST store `acceptedName`, `acceptedAt` and `acceptedStatements` (in the words on the form) and move the quote along its lifecycle's `accept` transition, approved by pipelinq.

The collection MUST declare `openedAtField: openedAt`, so portaliq writes the first moment the client opens a quote (portaliq's portal-contribution-contract requirement "A collection may record when its owner first opened a record") and the lead and quote pages read when the client opened it.

#### Scenario: Ahmed accepts quote OFF-2026-0141 in Mijn Zuidwaard
- GIVEN Ahmed Benali's portal account names his client and quote OFF-2026-0141 is sent to him
- WHEN he opens Offertes, opens the quote, ticks the three statements, types his name and chooses "Akkoord geven op deze offerte"
- THEN the quote is accepted, with his name, the moment and the three statements, as board zuidwaard/PtQuoteAccept
- @e2e exclude pinned by `PortalQuoteAcceptanceTest`; checked live on Nextcloud 34 + PostgreSQL 16

#### Scenario: Another client's quote stays out of reach
- GIVEN a quote whose client is someone else
- WHEN its id is sent to the receiver under Ahmed's assertion
- THEN the answer is 404 and nothing is written
- @e2e exclude pinned by `PortalQuoteAcceptanceTest::testAnotherClientsQuoteIsNotFound`

#### Scenario: Ahmed's first open of his quote is recorded once
- GIVEN quote OFF-2026-0141 has no `openedAt`
- WHEN Ahmed Benali opens it in Mijn Zuidwaard, and opens it again later
- THEN `openedAt` holds the moment of the first open and the second open leaves it
- @e2e exclude pinned by `PortalContributionProviderTest` (golden) and portaliq's `FirstOpenMarkTest`; checked live on Nextcloud 34 + PostgreSQL 16
