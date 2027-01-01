---
status: done
---

# Spec: CRM MCP Tool Surface

**OpenSpec changes**: [crm-mcp-tool-surface](../../changes/archive/2026-07-12-crm-mcp-tool-surface/) _(archived 2026-07-12)_ · [mcp-provider-declarative-migration](../../changes/archive/2026-07-13-mcp-provider-declarative-migration/) _(archived 2026-07-13 — ADR-063 leaf migration steps 1–2, config-only)_ · [plq-mcp-provider-surgery](../../changes/archive/2026-07-13-plq-mcp-provider-surgery/) _(archived 2026-07-13 — ADR-063 leaf migration steps 3–6, completes the migration)_

## Purpose

Defines the agent-addressable CRM tool surface Pipelinq exposes to the Nextcloud Hub
Assistant / AI Chat Companion (ADR-034, ADR-035) via OpenRegister's MCP tool registry
(ADR-063). Reads for clients, leads, and tickets (incl. the `request` subtype) are served
entirely by OpenRegister's schema-derived `pipelinq.{schema}.{search|get}` tools, declared
via `x-openregister-mcp` on the respective schemas. Three curated, non-CRUD operations —
create a lead, log a contactmoment, and the pipeline forecast — are `#[McpTool]`-attributed
methods on `LeadService`/`TicketService`, discovered by OpenRegister's `AttributeToolScanner`
via Pipelinq's `IMcpScannableServices::pipelinq` opt-in (`PipelinqScannableServices`).
Pipelinq ships no hand-written `IMcpToolProvider` of its own any more. Every read is scoped
through OpenRegister's `ObjectService` with RBAC enabled; every write goes through the app's
existing write path (`ObjectService`/`TicketService`) with `create` authorization enforced.
This is Pipelinq's sovereign AI wedge: bring-your-own-LLM through Nextcloud's Assistant at
no per-seat AI premium.

**Standards**: Model Context Protocol (MCP); OpenRegister `x-openregister-mcp` dialect, `SchemaDerivedToolProvider`, `#[McpTool]` attribute + `IMcpScannableServices` (ADR-063)
**Primary feature tier**: V1

## Requirements

### Requirement: MCP provider exposes a CRM read tool surface

The Pipelinq CRM read tool surface (clients, leads, and the sales pipeline) SHALL
resolve its objects through OpenRegister's `ObjectService` with RBAC left at its
default (enabled), so only objects the calling user may read are returned; a
permission denial SHALL be surfaced as a `forbidden` error envelope and MUST NOT
be swallowed into an empty success result. Reads SHALL be served exclusively by the
OpenRegister-derived `pipelinq.{schema}.{search|get}` tools declared via
`x-openregister-mcp` (see the declarative-tool-surface requirement below) — Pipelinq
ships no hand-written read tool of its own. For leads, `winProbability` SHALL be the
schema's **declarative** `x-openregister-calculations` field (the recency-decayed value
materialised by OpenRegister on read), NOT a tool-side alias of the raw
`probability` input; no Pipelinq code path SHALL alias `probability` into
`winProbability` (pipelinq #381, now fully resolved — the `decorateLead()` alias and
every hand-written read tool that called it are deleted). `qualificationScore` and
`weightedValue` likewise SHALL be read as materialised, never recomputed.

#### Scenario: List clients returns only readable clients

`@e2e exclude` MCP JSON-RPC tool surface — `pipelinq.client.search` is invoked by the Nextcloud Assistant through OpenRegister's MCP registry, never by a page in this app; it has no route, no view and no DOM. The tool itself is DERIVED by OpenRegister from the `x-openregister-mcp` block on the `client` schema, so pipelinq ships no handler for it (the hand-written `listClients`/`searchClients` descriptors were deleted together with `PipelinqToolProvider`; no such class exists under `lib/` — the name survives only in migration comments in `lib/Service/LeadService.php` and `lib/Service/TicketService.php`) — the RBAC-scoped read and the list cap are OpenRegister's `ObjectService` behaviour, covered by OpenRegister's own suite. Pipelinq's half is the declaration, asserted by tests/Unit/Service/ConfigFileLoaderServiceTest.php (testForecastFragmentPreservesLeadMcpAnnotation) and tests/Unit/Service/RegisterFragmentMergeTest.php (testFragmentConfigurationUnionKeepsBaseMcpAnnotation).

- **WHEN** the assistant lists clients via the derived `pipelinq.client.search` tool with
  an optional `type` or `query` filter
- **THEN** the query runs through OpenRegister's schema-derived read with RBAC enabled
- **AND** returns at most the derived tool's list cap of client summaries the caller may
  read

#### Scenario: Get client returns the object plus its declarative calculated fields

`@e2e exclude` MCP JSON-RPC tool surface with no browser view — `pipelinq.client.get` is derived by OpenRegister from the `client` schema's `x-openregister-mcp` block (`lib/Settings/pipelinq_register.json`: `enabled: true`, tools `search` + `get`, both `scope: read`), and pipelinq ships no code on that path at all. The second bullet is a NON-goal (the 360 summary is deliberately not on this surface); the app-side summary it points at instead is asserted by tests/Unit/Service/Customer360SummaryServiceTest.php.

- **WHEN** the assistant invokes the derived `pipelinq.client.get` tool with a client `id`
- **THEN** the tool returns the client record plus any declarative
  `x-openregister-calculations` fields the `client` schema declares
- **AND** a client-360-summary style enrichment (open-ticket count, open-lead count/value,
  recent contactmomenten) is NOT part of this MCP surface (see Non-Goals in the
  `plq-mcp-provider-surgery` design — an open question, not silently dropped)

#### Scenario: Get client not found or denied


- **WHEN** the requested client `id` does not resolve, or the caller may not read it
- **THEN** the derived tool returns a `not_found` or `forbidden` error envelope, never a
  partial/empty client object presented as success

#### Scenario: List and get leads expose the declarative winProbability

`@e2e exclude` MCP JSON-RPC tool surface with no browser view — `pipelinq.lead.search` / `pipelinq.lead.get` are derived by OpenRegister from the `lead` schema's `x-openregister-mcp` block and materialised from its `x-openregister-calculations` block (`lib/Settings/pipelinq_register.json` declares `winProbability` with `materialise: false`, plus `qualificationScore` and `weightedValue`), so the value under test is computed inside OpenRegister on read. The pipelinq half of the claim is an ABSENCE — "no Pipelinq code overwrites `winProbability`" (pipelinq #381) — and `decorateLead` returns no match anywhere under `lib/` or `src/`.

- **WHEN** the assistant invokes the derived `pipelinq.lead.search` (optionally filtered by
  `status`, `stage`, or `client`) or `pipelinq.lead.get` tool
- **THEN** the tool returns RBAC-scoped lead data including the backend-computed
  `qualificationScore`, `weightedValue`, and the declarative recency-decayed
  `winProbability` calculated field
- **AND** no Pipelinq code overwrites `winProbability` with the raw `probability` input —
  there is no Pipelinq-owned lead-read code path left to do so (pipelinq #381)

#### Scenario: Pipeline forecast summary

`@e2e exclude` MCP JSON-RPC tool surface — `pipelinq.pipelineForecast` is reached only by OpenRegister's `AttributeToolProvider` calling `LeadService::pipelineForecast()` in-process; no entry in `appinfo/routes.php` targets that service method and no view calls it, so a browser cannot invoke it (the app's own Pipeline/Forecast SCREENS are a different code path with their own e2e coverage). Asserted by tests/Unit/Service/LeadServiceTest.php (testPipelineForecastHasMcpToolAttribute, testPipelineForecastGroupsByStageAndSumsWeightedValue — per-stage rows with count, summed `value`, summed `weightedValue` and a grand total; testPipelineForecastWithoutConfigReturnsNotConfigured).

- **WHEN** the assistant invokes `pipelinq.pipelineForecast`
- **THEN** `LeadService::pipelineForecast()` (`#[McpTool]`-attributed) returns per-stage
  rows over open leads the caller may read, each with the stage name, lead count, summed
  `value`, and summed probability-weighted `weightedValue`, plus a grand total
- **AND** the aggregation reads only RBAC-visible leads via `ObjectService`

### Requirement: CRM CRUD tools are declared on the schema, not hand-coded

The Pipelinq CRM CRUD tool surface SHALL be **declared** via the `x-openregister-mcp`
dialect (ADR-063) on the `client`, `contact`, `lead`, `ticket`, `crmTask`, `product`, and
`leadProduct` schemas rather than hand-coded in a per-app `IMcpToolProvider`
implementation. Each opted-in schema SHALL carry an `x-openregister-mcp` block with
`enabled: true` and a `tools` map declaring the verbs OpenRegister derives, each with a
`scope`, a per-verb `description`, a `reach` (see the scope-and-reach requirement), and
optional `filters`. The derived verb sets SHALL be:

- `client`: `search`, `get` (scope `read`) and `create`, `update` (scope `create`/`update`) — client writes are plain object saves with no app-side invariant
- `contact`: `search`, `get`, `create`, `update` (new block; filter `client` on `search`)
- `crmTask`: `search`, `get`, `create`, `update` (new block; filters `type`, `status`, `clientId` on `search`)
- `lead`: `search`, `get` only — `create`/`update` SHALL stay disabled because the curated `pipelinq.createLead`/`pipelinq.updateLead` service tools are the write path (`stageEnteredAt` maintenance)
- `ticket`: `search`, `get` only — `create`/`update` SHALL stay disabled because ticket writes MUST pass `TicketService::save()` (date normalisation + `ticketType` discriminator) via the curated tools
- `product`: `search`, `get` only — the product master is not agent-writable
- `leadProduct`: `search`, `get`, `create` and additionally `update`, `delete` (the UI's `lead-lines` object-list already declares `allowEdit: true`; `delete` SHALL carry `destructiveHint: true`)

The derived tool ids SHALL follow `pipelinq.{schema}.{verb}` and reuse the schema itself
as inputSchema/outputSchema. MCP annotation hints remain advisory UX only; the
authoritative access gate SHALL remain OpenRegister RBAC enforced at invoke time. All
blocks SHALL survive the `register.d` fragment merge (the pipelinq #396 failure mode),
asserted by the existing merge-preservation unit tests extended to the new blocks and
verbs.

**Feature tier**: V1

#### Scenario: contact and crmTask schemas gain full derived CRUD

`@e2e exclude` static assertion about imported register JSON plus tools derived and served over MCP JSON-RPC by OpenRegister — no app route, no browser surface; declaration + fragment-merge survival asserted by unit tests over `lib/Settings/pipelinq_register.json`.

- **WHEN** the `contact` and `crmTask` schemas' `x-openregister-mcp` blocks are imported
- **THEN** OpenRegister derives `pipelinq.contact.{search,get,create,update}` and `pipelinq.crmTask.{search,get,create,update}` with the declared scopes, reaches, and filters
- **AND** each write verb enforces OpenRegister validation (`required`, enums, formats) and RBAC exactly as the UI's own saves do

#### Scenario: leadProduct lines become correctable and removable

`@e2e exclude` MCP JSON-RPC derived write tools with no browser view — the UI edits lines through its own object-list path; the derived declaration is asserted by parsing the register JSON.

- **WHEN** the `leadProduct` block is imported with `update` and `delete` verbs added
- **THEN** `pipelinq.leadProduct.update` allows correcting `quantity`, `unitPrice`, `discount`, `discountType`, or `notes` on a line, with `total` still materialised by OpenRegister and never writable
- **AND** `pipelinq.leadProduct.delete` removes a line and carries `destructiveHint: true`

#### Scenario: lead and ticket derived writes stay disabled

`@e2e exclude` static register-JSON assertion (absence of `create`/`update` verbs on two blocks) — no runtime surface.

- **WHEN** the `lead` and `ticket` schemas' blocks are imported
- **THEN** each declares `search` and `get` only, and the curated service tools remain the sole write path for those types

---

#### Scenario: client schema declares a read-only derived surface
@e2e exclude covered by McpSurfaceConformanceTest::testEverySchemaDeclaresExactlyItsVerbs and testDerivedToolsFollowTheReadWriteSplit (phpunit): the merged client block is enabled with exactly search, get, create and update (no delete), search and get are scope read and readOnlyHint, create and update are scoped create and update.
- **WHEN** the `client` schema's `x-openregister-mcp` is imported
- **THEN** it declares `enabled: true` with `search` and `get` tools scoped `read`
- **AND** it declares `create` and `update` scoped `create`/`update`, because client writes are plain object saves with no app-side invariant
- **AND** it declares no `delete` verb

#### Scenario: lead and ticket schemas declare derived reads while writes stay curated
@e2e exclude covered by McpSurfaceConformanceTest::testTicketSearchFiltersByItsSubtype, testEverySchemaDeclaresExactlyItsVerbs and testTheCuratedSetIsExactlyFourteenTools (phpunit): lead and ticket declare only search and get (scope read), no derived create or update, the ticket search filters are ticketType, status and client, and createLead/logContactmoment stay curated tools.
- **WHEN** the `lead` and `ticket` schemas' `x-openregister-mcp` are imported
- **THEN** each declares `enabled: true` with `search` and `get` tools scoped `read`
- **AND** the derived `create` verb is left disabled, because the curated `createLead`/`logContactmoment` service tools remain the write path
- **AND** the `ticket` search filters include the `ticketType` discriminator so the `request`/`contactmoment`/`complaint` subtypes stay addressable

#### Scenario: derived reads carry the declarative lead calculations
@e2e exclude covered by LeadDerivedReadCalculationsTest::testQualificationScoreIsMaterialisedAndTheOtherTwoAreEvaluatedOnRead (phpunit) and ::testTheDerivedLeadReadsAreBackedByTheDeclaredCalculations (phpunit): the lead schema carries the get and search tools and declares qualificationScore (materialised on save), weightedValue and winProbability (evaluated on the read); the values themselves are computed by OpenRegister and are not asserted here; seen red with winProbability materialised

- **WHEN** a derived lead read (`pipelinq.lead.get`/`pipelinq.lead.search`) resolves a lead
- **THEN** the returned object includes the schema's declarative `qualificationScore`, `weightedValue`, and `winProbability` calculated fields as OpenRegister gives them (`qualificationScore` materialised on save, the other two evaluated on the read)
- **AND** the provider does not recompute or alias any of them

### Requirement: Hand-written service tools take precedence over derived tools

`#[McpTool]`-attributed service methods (ADR-063 chain 3) SHALL take precedence over a schema-derived tool on tool-id collision, and SHALL
be self-suppressed on collision with any other provider's id. Pipelinq's
curated tools SHALL be declared only via `#[McpTool]` on public methods of the classes
in the `IMcpScannableServices::pipelinq` opt-in (`PipelinqScannableServices`: only
`LeadService` and `TicketService`). Pipelinq SHALL ship no
`IMcpToolProvider` implementation of its own.

**Feature tier**: V1

#### Scenario: The expanded curated set is attribute-scanned
@e2e exclude covered by McpSurfaceConformanceTest::testTheCuratedSetIsExactlyFourteenTools (phpunit): exactly fourteen #[McpTool] methods exist, the five named on LeadService and the nine on TicketService, each named after its method, and PipelinqScannableServices lists exactly those two classes.

- **WHEN** OpenRegister enumerates MCP tool providers
- **THEN** OpenRegister's `AttributeToolProvider`, reflecting over `LeadService` and `TicketService`, registers exactly fourteen curated ids
- **AND** on `LeadService` they are `pipelinq.createLead`, `pipelinq.updateLead`, `pipelinq.winLead`, `pipelinq.loseLead`, `pipelinq.pipelineForecast`
- **AND** on `TicketService` they are `pipelinq.logContactmoment`, `pipelinq.createTicket`, `pipelinq.updateTicket`, `pipelinq.startTicket`, `pipelinq.completeTicket`, `pipelinq.convertTicket`, `pipelinq.resolveTicket`, `pipelinq.rejectTicket`, `pipelinq.closeTicket`
- **AND** none collides with a derived `pipelinq.{schema}.{verb}` id, so the precedence rule remains a discovery-time safety net

---

#### Scenario: Retained tools are attribute-scanned, not hand-dispatched
@e2e exclude covered by PipelinqScannableServicesTest::testGetScannableServiceClassesDeclaresLeadAndTicketServices and McpSurfaceConformanceTest::testTheCuratedSetIsExactlyFourteenTools (phpunit): the scannable services are LeadService and TicketService, and createLead, pipelineForecast and logContactmoment carry #[McpTool] among the fourteen.

- **WHEN** OpenRegister enumerates MCP tool providers
- **THEN** it resolves `IMcpScannableServices::pipelinq` to `PipelinqScannableServices`,
  which declares `LeadService` and `TicketService` as scannable
- **AND** reflection finds `#[McpTool]` on `LeadService::createLead()`,
  `LeadService::pipelineForecast()`, and `TicketService::logContactmoment()`, registering
  `pipelinq.createLead`, `pipelinq.pipelineForecast`, and `pipelinq.logContactmoment`
- **AND** none of these three ids collides with a derived `pipelinq.{client,lead,ticket}.
  {search,get}` id, so the collision/precedence policy is a discovery-time safety net here,
  not an active behaviour

#### Scenario: No hand-written IMcpToolProvider remains

`@e2e exclude` a code-absence + DI-registration assertion, verified by inspection rather than by a browser: no `PipelinqToolProvider` class exists under `lib/` or `src/` (the name survives only in migration comments in `lib/Service/LeadService.php` and `lib/Service/TicketService.php`), and `lib/AppInfo/Application.php` contains no `IMcpToolProvider::pipelinq` registration at all — the string appears there only inside the block comment recording the retirement. The interface itself is referenced nowhere in `lib/` except that comment and a doc comment in `lib/Mcp/PipelinqScannableServices.php`; the remaining occurrences are the standalone-unit-test stub `tests/Stubs/Mcp/IMcpToolProvider.php` and the three test bootstraps that load it. Resolving (or failing to resolve) a DI alias inside another app produces no HTTP response and no rendered surface.

- **WHEN** OpenRegister looks up the `IMcpToolProvider::pipelinq` DI alias
- **THEN** it resolves nothing (the alias is not registered) — `PipelinqToolProvider` and
  its registration were deleted once every tool it served was either superseded by a
  derived read or migrated to an attributed service method

### Requirement: MCP provider exposes RBAC-guarded CRM write tools

Pipelinq SHALL expose `#[McpTool]`-attributed methods for every curated CRM write. Each
write SHALL go through the app's own OpenRegister write path (`LeadService` through
`ObjectService->saveObject`, `TicketService` through `TicketService::save()`) and SHALL
validate its arguments first, then authorize, then act (the decidesk `lib/Mcp/`
discipline). A denied write SHALL return `forbidden`, an invalid call
`invalid_arguments`, a missing object `not_found`; never a partial success.

**Feature tier**: V1

#### Scenario: Curated writes validate, then authorize, then act
@e2e exclude covered by TicketServiceTest (phpunit): testAnInvalidCuratedWriteIsRefusedBeforeAuthorizationIsAsked shows an invalid call answers invalid_arguments before authorization is asked and a valid but denied one answers forbidden, testCreateTicketRefusesAContactmoment limits createTicket to request and complaint, testUpdateTicketNotFoundAndNoFields answers not_found without writing, and no write happens in any refused case; and TicketWriteOrderTest (phpunit), over a register that refuses every write: testAnInvalidCreateIsInvalidArgumentsNotForbidden and testAnInvalidUpdateIsInvalidArgumentsNotForbidden still answer invalid_arguments, and testAValidCreateTheRegisterRefusesIsForbidden answers forbidden with nothing saved.

- **WHEN** a curated write tool is invoked
- **THEN** cheap argument validation (`McpArgumentValidator`-style) runs before authorization, and authorization before the write
- **AND** an invalid call returns `invalid_arguments`, a denied call `forbidden`, and an unknown object id `not_found`, each without writing
- **AND** `pipelinq.createTicket` accepts the subtypes `request` and `complaint` only, contactmomenten staying `pipelinq.logContactmoment`'s job

#### Scenario: Update lead maintains the stage-entry invariant
@e2e exclude covered by LeadServiceTest::testUpdateLeadStageChangeStampsStageEnteredAt (phpunit): updateLead with a changed stage saves through saveObject with the stage and stageEnteredAt set to the write time; testUpdateLeadWithoutStageChangeKeepsStageEnteredAt leaves stageEnteredAt untouched when the stage does not change.


- **WHEN** the assistant invokes `pipelinq.updateLead` with a lead `id` and a changed `stage`
- **THEN** `LeadService::updateLead()` writes through `ObjectService->saveObject` with RBAC enforced and sets `stageEnteredAt` to the write time
- **AND** an update that does not change `stage` SHALL NOT touch `stageEnteredAt`

#### Scenario: Create a request or complaint ticket

`@e2e exclude` MCP JSON-RPC write tool with no browser view; asserted by unit tests on `TicketService::createTicket()` (discriminator forced, dates normalised, `contactmoment` subtype rejected as `invalid_arguments`).

- **WHEN** the assistant invokes `pipelinq.createTicket` with `ticketType` `request` or `complaint`, a `title`, and optional `client`, `description`, `priority`, `queue`
- **THEN** `TicketService::createTicket()` writes the ticket via `TicketService::save()` with the discriminator forced and returns the created ticket UUID
- **AND** `ticketType` `contactmoment` SHALL be rejected with `invalid_arguments` pointing the caller at `pipelinq.logContactmoment`

#### Scenario: Create lead with required fields

`@e2e exclude` MCP JSON-RPC write tool — `pipelinq.createLead` is invoked in-process by OpenRegister's `AttributeToolProvider`; no entry in `appinfo/routes.php` targets `LeadService::createLead()` (the similarly named `prospect#createLead` route is `ProspectController::createLead`, a different method on the prospect-discovery path) and no control in any view calls it, so a browser cannot reach this tool (creating a lead THROUGH THE UI is a different code path, covered by the lead-management e2e specs). Asserted by tests/Unit/Service/LeadServiceTest.php (testCreateLeadWritesLeadAndReturnsMaterialisedCalculations — the write goes through `ObjectService->saveObject` on the configured lead schema and the returned lead carries the materialised `qualificationScore` / `winProbability` unaliased).

- **WHEN** the assistant invokes `pipelinq.createLead` with at least a `title` and
  optionally `client`, `value`, `source`, `assignee`
- **THEN** `LeadService::createLead()` writes a new `lead` object through
  `ObjectService->saveObject` on the configured lead schema with RBAC enforced
- **AND** returns the created lead including its server-computed `qualificationScore` and
  the declarative `winProbability`, unmodified by any Pipelinq-side alias

#### Scenario: Create lead missing required title

`@e2e exclude` argument-validation invariant on an MCP tool with no browser view — the assertion is the `invalid_arguments` envelope returned to the MCP caller plus the absence of a write, and no page can submit a blank title to this method (the UI's own lead form is a separate path with its own validation). Asserted by tests/Unit/Service/LeadServiceTest.php (testCreateLeadWithoutTitleReturnsInvalidArguments).

- **WHEN** `pipelinq.createLead` is invoked with a blank/missing `title`
- **THEN** `LeadService::createLead()` returns an `invalid_arguments` error envelope and
  writes nothing

#### Scenario: Log contactmoment as a ticket
@e2e exclude covered by TicketServiceTest::testLogContactmomentWritesTicketAndReturnsUuid (phpunit): logContactmoment saves a ticket with ticketType contactmoment, the client, channel, title, outcome and notes, and returns the saved ticket's uuid as ticketId.


- **WHEN** the assistant invokes `pipelinq.logContactmoment` with a `client`, `channel`,
  and `title`, and optional `outcome`/`notes`
- **THEN** `TicketService::logContactmoment()` writes a `ticket` with
  `ticketType=contactmoment` via `TicketService::save()`, so date-time fields are
  normalised and the discriminator is forced
- **AND** returns the created ticket UUID
@e2e exclude covered by TicketServiceTest::testLogContactmomentWritesTicketAndReturnsUuid (phpunit)

#### Scenario: Write denied by RBAC

`@e2e exclude` a denial path on an MCP tool with no browser view, and one that additionally needs a second Nextcloud account holding no `create` grant on the target schema — the CI instance provisions exactly one user (tests/e2e/ci-seed.sh creates none beyond the admin the workflow installs with), so the denial cannot be provoked from a session at all. Asserted by tests/Unit/Service/LeadServiceTest.php (testCreateLeadDeniedByRbacReturnsForbidden) and tests/Unit/Service/TicketServiceTest.php (testLogContactmomentDeniedByRbacReturnsForbidden).

- **WHEN** `pipelinq.createLead` or `pipelinq.logContactmoment` is invoked by a caller
  lacking `create` permission on the target schema
- **THEN** OpenRegister raises, and the attributed method maps it to a `forbidden` error
  envelope rather than reporting success

### Requirement: Every tool declares scope and reach for the grant matrix

Every Pipelinq MCP tool, derived and curated, SHALL declare both grant axes of hermiq's
per-agent grant model: a CRUD `scope` (`read`/`create`/`update`/`delete`) and a `reach`
(`self`/`user`/`instance`/`external`, per hermiq's `ToolReachResolver`). Derived tools
SHALL carry `reach` in their `x-openregister-mcp` entries and curated tools in their
`#[McpTool]` attributes. Read tools SHALL be free of side effects, so a `scope: read`
grant alone can never mutate CRM state.

**Feature tier**: V1

#### Scenario: Declarations match the read/write split
@e2e exclude covered by tests/Unit/Mcp/McpSurfaceConformanceTest.php::testDerivedToolsFollowTheReadWriteSplit (phpunit)


- **WHEN** the conformance test enumerates every `x-openregister-mcp` tool entry and every `#[McpTool]` attribute
- **THEN** every `scope: read` tool declares `reach: user` and `readOnlyHint: true`, and every `create`/`update`/`delete` tool declares `reach: instance`
- **AND** no tool declares `reach: self` or `reach: external`: a read changes nothing and discloses nothing beyond what the caller may already read, and a written object is visible to other users of the instance

#### Scenario: Declarations stay inert until the companion pass-through lands

`@e2e exclude` hermiq-side descriptor classification; no pipelinq surface.

- **GIVEN** the companion change `mcp-reach-annotation` (openregister) has not landed
- **WHEN** hermiq classifies Pipelinq's tools
- **THEN** it infers `user`/`instance` for the three-segment derived ids and resolves the undeclared two-segment curated ids to `external`, fail-closed, which is accepted as the interim classification and not worked around
- **AND** pipelinq builds no pass-through of its own

#### Scenario: Curated tools stop classifying as external once pass-through lands

`@e2e exclude` hermiq-side descriptor classification of an MCP registry — no pipelinq surface; verified against hermiq's `ToolReachResolver::resolve()` with the post-companion descriptor.

- **GIVEN** the companion `mcp-reach-annotation` is deployed
- **WHEN** hermiq resolves the reach of `pipelinq.createLead` or `pipelinq.winLead`
- **THEN** the declared `instance` reach is read from the descriptor, replacing the fail-closed `external` inference for two-segment ids
- **AND** an agent granted `create`-scope at `instance` reach can be offered the tool without an `external`-tier grant

---

### Requirement: Lifecycle transitions are curated tools, one per action

Every lifecycle transition the register declares (`x-openregister-lifecycle` in
`lib/Settings/pipelinq_register.json` and
`lib/Settings/register.d/99-unify-ticket-supertype.json`) SHALL be invocable as exactly
one curated tool, driving the same OpenRegister lifecycle path the manifest's
`lifecycleActions` uses. Lifecycle state SHALL NOT be writable any other way on the MCP
surface. A disallowed `from`-state SHALL return `conflict`, an authorization failure
`forbidden`.

**Feature tier**: V1

#### Scenario: One tool per declared transition


- **WHEN** the transition tools are enumerated
- **THEN** they are `pipelinq.winLead` (`open → won`) and `pipelinq.loseLead` (`open → lost`), authorized for the assignee or the `sales` group
- **AND** `pipelinq.startTicket` (`new → in_progress`) and `pipelinq.rejectTicket` (`new|in_progress → rejected`), authorized for the assignee or the `sales` group
- **AND** `pipelinq.completeTicket` (`in_progress → completed`), `pipelinq.convertTicket` (`in_progress → converted`), `pipelinq.resolveTicket` (`in_progress → resolved`) and `pipelinq.closeTicket` (`new|in_progress → closed`), authorized for the assignee (per-object RBAC)
- **AND** each is scope `update`, reach `instance`, `idempotentHint: true`, and `destructiveHint: true` where the target state is in the lifecycle's `final` set

#### Scenario: Close the deal as won from chat
@e2e exclude covered in part by tests/Unit/Service/LeadServiceTest.php::testWinAndLoseLeadRunTheDeclaredTransitions (phpunit), which drives `pipelinq.winLead` through the lead's declared `win` transition to `won`, and tests/Unit/Mcp/McpTransitionTest.php::testWrongFromStateIsConflict (phpunit), which answers `conflict` for a lead that is already won; who may close a lead (assignee or `sales`), the agent write grant and the approval gate belong to the register and hermiq and are not asserted here


- **GIVEN** an open lead and a caller who is the assignee or in the `sales` group, with an agent write grant covering `pipelinq.winLead`
- **WHEN** the user says "close the Acme deal as won" and the agent invokes `pipelinq.winLead` with the lead `id` (behind hermiq's approval gate)
- **THEN** the lead transitions `open → won` through the register's lifecycle path
- **AND** invoking `pipelinq.winLead` on the now-won lead returns `conflict`, not a second transition

#### Scenario: Ticket transition authorization comes from the register
@e2e exclude covered in part by tests/Unit/Mcp/McpTransitionTest.php::testNotAuthorizedIsForbidden (phpunit), which answers `forbidden` when the engine refuses a ticket `reject`, and tests/Unit/Service/TicketServiceTest.php::testEachTransitionToolRunsItsDeclaredTransition (phpunit), which runs `complete` and answers the ticket; the assignee and `sales` rule itself is the register's lifecycle and is not asserted here


- **WHEN** a caller who is neither the ticket's assignee nor in `sales` invokes `pipelinq.rejectTicket`
- **THEN** the tool returns `forbidden` without writing
- **AND** the same caller as assignee invoking `pipelinq.completeTicket` on an `in_progress` request-ticket succeeds

#### Scenario: Status is not writable through update tools

`@e2e exclude` argument-validation invariant on MCP tools with no browser surface; asserted by unit tests (`updateLead`/`updateTicket` reject a `status` argument).

- **WHEN** `pipelinq.updateLead` or `pipelinq.updateTicket` is invoked with a `status` argument
- **THEN** the tool rejects `status` with `invalid_arguments` naming the matching transition tools, and writes nothing

---

### Requirement: The CRM core action surface is chat-commandable

The tool surface SHALL cover the CRM core's user actions end to end, so a user can
command the app from chat, with every write behind hermiq's default-deny grant and
approval gate. Read flows SHALL be completable with `read`-scope grants alone; write
flows SHALL compose the read tools (to resolve names to ids) with exactly one write tool
per performed action.

**Feature tier**: V1

#### Scenario: Which of my leads went stale this month
@e2e exclude covered by tests/Unit/Mcp/LeadStaleReadSurfaceTest.php::testLeadSearchNeedsOnlyAReadGrantAndFiltersOnStatus (phpunit) and ::testLeadSchemaDeclaresTheCalculationsAndStalenessIsNotMaterialised (phpunit), which read the merged register: the lead search tool is read scope, user reach and read-only with a status filter, and the lead schema declares the five calculated fields with staleness computed on read; the grant check and the approval gate belong to hermiq and are not asserted here


- **GIVEN** an agent holding only `read`-scope grants for pipelinq
- **WHEN** the user asks "which of my leads went stale this month?" and the agent invokes `pipelinq.lead.search` filtered by `status: open`
- **THEN** the RBAC-scoped results carry the calculated `daysSinceActivity` field, letting the agent report the stale leads without any write grant or approval prompt
- **AND** the derived lead reads keep exposing the register's declarative `daysSinceActivity`, `daysInStage`, `weightedValue`, `winProbability` and `qualificationScore` as OpenRegister materialises them, so no new aggregation tool is needed

#### Scenario: Log a call and create a follow-up task


- **GIVEN** an agent granted `create` scope at `instance` reach for `pipelinq.logContactmoment` and `pipelinq.crmTask.create`
- **WHEN** the user says "log my call with Jansen BV and create a follow-up task for Friday" and the agent resolves the client via `pipelinq.client.search`, then invokes `pipelinq.logContactmoment` (channel `telefoon`) and `pipelinq.crmTask.create` (`type: followUpTask`, `deadline` set, `clientId` linked)
- **THEN** each write passes hermiq's approval gate individually and lands through the app's standard write paths
- **AND** the gate is hermiq policy, not the grant: an organisation guardrail policy that classifies the two tools `confirm` raises one approval per write; without such a policy a granted `instance`-reach write runs at once (hermiq's default, decision 176)
- **AND** an agent without those write grants can complete no part of the flow beyond the read

#### Scenario: Build a quote line from chat
@e2e exclude covered by LeadProductQuoteLineSurfaceTest::testTheCreateToolBuildsALineFromTheResolvedFieldsAndWarnsAgainstATotal and testTheTotalIsCalculatedByOpenRegisterAndNotWritable (phpunit): the lead line schema declares a create tool at instance reach for the lead, product, quantity and unit price, and its `total` is a materialised, read-only calculation over quantity and unit price, so a supplied total is not kept; the agent's search-then-create sequence runs in hermiq; seen red with the total no longer materialised

- **WHEN** the user says "put 10 seats of Product X on the Acme deal" and the agent invokes `pipelinq.product.search`, then `pipelinq.leadProduct.create` with the resolved `lead`, `product`, `quantity`, and the product's `unitPrice`
- **THEN** the line is created with `total` calculated by OpenRegister, and a supplied `total` would be overwritten per the existing block's description

---

### Requirement: Excluded surfaces are never agent-invocable

Only the `client`, `contact`, `lead`, `ticket`, `crmTask`, `product` and `leadProduct`
schemas SHALL carry an `x-openregister-mcp` block, and `#[McpTool]` attributes SHALL
exist only on `LeadService` and `TicketService`. Every other Pipelinq surface SHALL NOT
be exposed as an MCP tool, derived or curated. Conformance SHALL be asserted as an
allow-list, not a deny-list.

**Feature tier**: V1

#### Scenario: Statutory, fiscal and bulk-send surfaces stay off the tool surface
@e2e exclude covered by McpSurfaceConformanceTest::testOnlyAllowListedSchemasCarryAToolBlock (phpunit): only client, contact, lead, ticket, crmTask, product and leadProduct may carry an x-openregister-mcp block, so the BRP/BSN and POS schemas carry none; testNoCuratedToolOutsideTheTwoServices and testTheCuratedSetIsExactlyFourteenTools keep blast dispatch and portal administration off the curated set.


- **WHEN** the conformance test reads the register
- **THEN** the BRP/BSN schemas (`bsnValidatie`, `brpLookupVerzoek`, `brpPersoon`, `bsnAuditRecord`, `optOutVlag`; statutory personal-data processing under BRP audit obligations) carry no `x-openregister-mcp` block
- **AND** neither do the POS schemas (`posTransaction`, `posTransactionLine`, `posRefund`, `posRefundLine`, `posRole`, `posStaff`, `receiptTemplate`, `receiptPrintLog`, `refundReason`, `paymentProvider`; cash handling and fiscal records)
- **AND** marketing-blast dispatch (bulk external sends, `reach: external` by definition, with their own consent gating) and portal administration expose no tool

#### Scenario: A new schema cannot silently join the tool surface
@e2e exclude covered by McpSurfaceConformanceTest::testOnlyAllowListedSchemasCarryAToolBlock (phpunit): a tool block on a schema outside ALLOWED_SCHEMAS fails with the schema named in the diff; testNoCuratedToolOutsideTheTwoServices fails naming a #[McpTool] class outside LeadService and TicketService.


- **WHEN** a future change adds an `x-openregister-mcp` block to a schema outside the allow-list, or a `#[McpTool]` attribute outside the two scannable services
- **THEN** the conformance test SHALL fail naming the schema or class
- **AND** widening the tool surface SHALL require editing the allow-list in the same reviewed diff

## Notes

- **`winProbability`** is the lead schema's **declarative** `x-openregister-calculations`
  field — a recency-decayed calc (`materialise:false`) that OpenRegister materialises on
  read. It is NOT a tool-side alias of the raw `probability` input. _(Superseded by
  `mcp-provider-declarative-migration` / ADR-063, resolving pipelinq #381: the earlier
  `decorateLead` alias shadowed the declarative calc and is removed.)_ `qualificationScore`
  and `weightedValue` are likewise genuine backend calculations, read as materialised by
  OpenRegister rather than recomputed by the provider.
- **Migration complete (2026-07-13):** `plq-mcp-provider-surgery` executed Migration Plan
  steps 3–6 of `mcp-provider-declarative-migration` — the 8 derived-equivalent descriptors
  + handlers (`listClients`/`searchClients`/`getClient`/`listLeads`/`searchLeads`/`getLead`/
  `listRequests`/`getRequest`) and the `decorateLead()` `winProbability` alias are deleted;
  `createLead`/`logContactmoment`/`pipelineForecast` are `#[McpTool]`-attributed; and
  `PipelinqToolProvider` itself is deleted (it carried zero tools once the CRUD reads were
  gone) — Pipelinq's sole MCP-tool-provider seam is now the `IMcpScannableServices::pipelinq`
  opt-in. **Open (unchanged, not blocking):** whether to re-expose the `getClient` 360
  summary / `getRequest`/`getLead` activity timeline as dedicated `#[McpTool]` tools remains
  an open question (`mcp-provider-declarative-migration/design.md` OQ2) — deliberately out of
  scope for both migration changes; those summaries stay available via the app UI /
  `ActivityTimelineService`/`Customer360SummaryService`, not MCP.
