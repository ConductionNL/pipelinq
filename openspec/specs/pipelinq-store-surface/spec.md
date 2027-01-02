# pipelinq-store-surface Specification

## Purpose
Pipelinq browses a remote OpenRegister registry for shareable commercial
configuration and installs it locally, using the engine's discovery client
rather than one of its own.

## Requirements

### Requirement: REQ-PLQ-STORE-001 Discovery goes through the engine

The system SHALL reach the remote registry only through OpenRegister's
`GenericStoreService`, injected as a constructor type-hint.

Pipelinq SHALL NOT build or fetch an `/apps/openregister/api/objects/` URL of
its own. The SSRF guard, the redirect refusal, the timeout bounds and the token
handling exist once, in the app that owns the protocol.

The dependency SHALL be composition, never `extends`. A cross-app base class is
resolved by the autoloader rather than the container, and Nextcloud's router
reflects every controller during route matching, so an absent OpenRegister
would return 500 on every route in this app rather than only the store's.

@e2e exclude Structural, not behavioural. That the controller INJECTS GenericStoreService rather than extending it, and that no file builds an OpenRegister objects-API URL, are properties of the source tree, proven by StoreControllerTest over the descriptor the engine is called with. A browser cannot see which class a response came from.

#### Scenario: The controller injects the engine client
@e2e exclude covered by StoreControllerTest::testEngineClientIsComposedNotExtended (phpunit): reflection on StoreController finds GenericStoreService among its constructor parameter types and a parent class outside the OCA\OpenRegister namespace; extending an OpenRegister class or dropping the parameter fails it.

- **GIVEN** `StoreController`
- **THEN** it MUST take `GenericStoreService` as a constructor parameter
- **AND** it MUST NOT extend any class from the `OCA\OpenRegister` namespace

#### Scenario: No app-local discovery

- **GIVEN** pipelinq's `lib/` tree
- **THEN** no file MUST both name the OpenRegister objects-API path and use an
  HTTP client to fetch it

### Requirement: REQ-PLQ-STORE-002 No registry means no network call

With no `registry_url` configured, the marketplace surface SHALL report
`not_configured`, render the app's built-in templates, and make no outbound
request.

A local-only card grid is a Templates page. It may only be labelled "Marketplace"
because the registry path exists and is merely unconfigured.

#### Scenario: An unconfigured instance stays offline
@e2e exclude covered by StoreControllerTest::testAnUnconfiguredRegistryAnswersNotConfigured (phpunit): the engine's not_configured answer reaches the page as outcome not_configured with no cards and the registry is not noted as checked; seen failing when the outcome was forced to ok and when every search was marked checked. The no-request half is the engine's (OpenRegister's GenericStoreService returns not_configured before any HTTP call); pipelinq's controller makes no request of its own.

- **GIVEN** an instance with no `registry_url` set
- **WHEN** the marketplace surface is opened
- **THEN** the response outcome MUST be `not_configured`
- **AND** no outbound HTTP request MUST be made

#### Scenario: The page still renders

- **GIVEN** the same unconfigured instance
- **THEN** the Marketplace page MUST render pipelinq's built-in templates rather than
  an error

### Requirement: REQ-PLQ-STORE-003 Install accepts configuration and refuses records

The install action SHALL write only components whose schema slug is on the
configuration allowlist: `pipeline`, `queue`, `skill`, `product`,
`productCategory`, `billingCategory`, `posRole`, `posTenderType`,
`receiptTemplate`, `refundReason`, `loyaltyProgramme`, `pointsRule`,
`berichtenboxTemplate`.

A component naming any other schema SHALL be refused and reported, and the
remaining components SHALL still install.

Without this the install path is a remote write primitive against live
commercial records. The allowlist is the boundary between installing
configuration and accepting data. `client`, `contact`, `lead`, `ticket`,
`task`, `contract` and `posTransaction` are absent from it deliberately: those
hold a customer's file and a company's money.

@e2e exclude The install allowlist is a server-side boundary. Proven by StoreControllerTest with a negative control: widening INSTALLABLE_SLUGS to include `lead` and `client` makes the refusal and mixed-item tests fail, so the assertions are known to bind. A browser can see that an install reported a refusal but not which schema a write would have gone to, which is the property that matters.

#### Scenario: A configuration component installs

- **GIVEN** a marketplace item carrying one `pipeline` component
- **WHEN** it is installed
- **THEN** the pipeline MUST be written through the app's configured register
- **AND** the result MUST report that component as installed
@e2e exclude covered by StoreControllerTest::testConfigurationComponentInstalls (phpunit): the pipeline component is saved once through the configured register (18) and pipeline schema (51) and reported installed

#### Scenario: A record component is refused

- **GIVEN** a marketplace item carrying one `lead` component
- **WHEN** it is installed
- **THEN** nothing MUST be written for that component
- **AND** the result MUST name it as refused
@e2e exclude covered by StoreControllerTest::testRecordComponentIsRefused (phpunit): a lead component is never saved and is reported refused

#### Scenario: A mixed item installs the half it may

- **GIVEN** a marketplace item carrying a `pipeline` and a `client`
- **WHEN** it is installed
- **THEN** the pipeline MUST be written and the client MUST be refused
@e2e exclude covered by StoreControllerTest::testMixedItemInstallsOnlyConfiguration (phpunit): of a pipeline and a client, one save happens, the pipeline is installed and the client refused

### Requirement: REQ-PLQ-STORE-004 The registry token is write-only

Reading the marketplace settings SHALL expose whether a token is set, never its
value.

Saving an empty token SHALL leave the stored token unchanged, so an
administrator editing the registry URL does not silently clear the credential.

@e2e exclude The token never reaches the browser, which is the whole requirement, so the browser is the one place it cannot be observed. Proven by StoreControllerTest over the serialised settings body, because a leak under a different key would pass a per-key check, plus a positive control that a supplied token IS written.

#### Scenario: A read never returns the token

- **GIVEN** a configured registry with a token
- **WHEN** the marketplace settings are read
- **THEN** the response MUST carry `registryTokenSet: true`
- **AND** the response MUST NOT carry the token value under any key
@e2e exclude covered by StoreControllerTest::testSettingsNeverReturnTheToken (phpunit): the serialised settings body never contains the stored token and registryTokenSet is true

#### Scenario: An empty token preserves the stored one

- **GIVEN** a stored token
- **WHEN** the settings are saved with an empty token field
- **THEN** the stored token MUST be unchanged
@e2e exclude covered by StoreControllerEdgeTest::testSaveSettingsKeepsTheTokenWhenLeftEmpty (phpunit): saving with an empty registryToken leaves registry_token 'secret' as stored

### Requirement: REQ-PLQ-STORE-005 Browsing is authenticated, installing is administrative

Search SHALL require an authenticated user. Install and the marketplace settings
SHALL require administrator authorization.

Installing writes the pipelines, queues and catalogues every salesperson and
agent then works against, which is an administrative act even though browsing
is not.

@e2e exclude Auth posture is enforced by Nextcloud middleware from the controller attributes. The anonymous-401 path is proven by StoreControllerTest; the admin guard is the `AuthorizedAdminSetting` attribute, which gate-5 and gate-7 read statically. Driving it in a browser would need a second, non-admin fixture user this suite does not provision.

#### Scenario: An anonymous caller cannot search

- **GIVEN** no signed-in user
- **WHEN** search is called
- **THEN** the response status MUST be 401
@e2e exclude covered by StoreControllerTest::testAnonymousSearchIsRefused (phpunit): search without a signed-in user answers 401 with no cards

#### Scenario: Install is admin-guarded

- **GIVEN** `StoreController::install()`
- **THEN** it MUST declare an administrator authorization attribute
@e2e exclude covered by StoreControllerTest::testInstallIsAdminGuarded (phpunit): StoreController::install carries #[AuthorizedAdminSetting(AdminSettings::class)]

### Requirement: REQ-PLQ-STORE-006 The menu entry names the concept

The store menu entry SHALL be labelled `Marketplace`, in Dutch "Marktplaats", and
render the `StoreOutline` icon, in the footer section between Documentation and
Reports.

The icon SHALL be registered in `src/icons.js`. An unregistered name renders NO
icon in the navigation rather than a fallback glyph, so the entry would ship
blank.

#### Scenario: The entry carries the Tier A glyph
@e2e exclude covered by tests/vitest/storeSurfaceGlyph.spec.js 'declares the StoreOutline glyph in the footer, between Documentation and Reports' (vitest): the Marketplace menu entry has icon StoreOutline, section footer and an order above Documentation's and below Reports'.

- **GIVEN** the pipelinq manifest
- **THEN** the entry labelled `Marketplace` MUST declare `icon: "StoreOutline"`
- **AND** it MUST sit in the `footer` section with an order between
  Documentation and Reports

#### Scenario: The glyph resolves
@e2e exclude covered by tests/vitest/storeSurfaceGlyph.spec.js 'resolves the glyph from src/icons.js' (vitest): src/icons.js imports StoreOutline from vue-material-design-icons and exports it in its icon map.

- **GIVEN** `src/icons.js`
- **THEN** it MUST export `StoreOutline`

### Requirement: REQ-PLQ-STORE-007 An install creates, and can never replace

The install action SHALL strip every identity key the remote payload carries
(`id`, `uuid`, `@self`) before writing, so an installed component is always a
NEW local object.

OpenRegister resolves the object it writes from the payload itself:
`saveObject` reads `@self.id` first and `id` second, and treats a match as the
uuid to UPDATE. The write is PUT-semantic, so keys the payload omits are nulled
rather than left alone. A marketplace item carrying the uuid of a live pipeline would
therefore not merely change it, it would gut it.

The schema allowlist does NOT cover this. It governs which schema a component
may write, never whether the write creates or replaces, so a component naming a
perfectly legitimate configuration schema is the attack.

Identity is not a remote registry's to supply. If install ever needs to be
idempotent it SHALL key on something pipelinq controls.

@e2e exclude Server-side, and the property is the ABSENCE of an addressed object. A browser sees an install succeed either way; only the payload handed to the write reveals which object it addressed. Proven by StoreControllerTest with a negative control: removing the strip makes the assertion fail.

#### Scenario: A component carrying an id installs as a new object

- **GIVEN** a marketplace item whose component object carries `id`, `uuid` and `@self`
- **WHEN** it is installed
- **THEN** none of those keys MUST reach the write
- **AND** the rest of the component MUST still install
@e2e exclude covered by StoreControllerTest::testInstallCreatesAndNeverReplaces (phpunit): id, uuid and @self are stripped before saveObject and the rest of the component is written

### Requirement: REQ-PLQ-STORE-008 An unconfigured schema fails loudly

Where the allowlisted slug has no schema id configured on this instance, the
component SHALL be reported as an error and SHALL NOT be written.

A missing app-config key reads as an empty string. Passing that to `saveObject`
as the schema writes the object into nothing and returns without complaint, so
the install would report success while having stored nothing.

@e2e exclude The failure mode is a silent success, which a browser cannot distinguish from a real one. Proven by StoreControllerTest asserting that an unconfigured schema id produces an error report and NO call to saveObject.

#### Scenario: A missing schema id is reported, not written

- **GIVEN** an allowlisted component whose `<slug>_schema` config key is unset
- **WHEN** it is installed
- **THEN** no write MUST be attempted for that component
- **AND** the result MUST report it as an error
@e2e exclude covered by StoreControllerTest::testUnconfiguredSchemaErrorsRatherThanWriting (phpunit): an unset <slug>_schema means no saveObject call and an error result for the component

### Requirement: The store knows what this instance installed

After an install that wrote every component, pipelinq MUST record the item's slug and version. A marketplace search MUST mark each card as installed or not. For an installed card it MUST give the installed version, whether the registry's version is newer, and where an item of that kind is used. It MUST also return when the registry last answered.

#### Scenario: an installed item with an update


- GIVEN Routering voor de servicedesk installed at 2.0.1 and the registry offering 2.1.0
- WHEN the marketplace page searches
- THEN that card is installed, with installed version 2.0.1 and an update available
@e2e exclude covered by StoreInstallLedgerTest::testANewerRegistryVersionIsAnUpdate (phpunit): service-desk-routing recorded at 2.0.1 with the registry at 2.1.0 annotates as installed, installedVersion 2.0.1, updateAvailable true

#### Scenario: a refused install is not recorded


- GIVEN a marketplace item whose only component is a lead
- WHEN an administrator installs it
- THEN nothing is written and the item is not recorded as installed
@e2e exclude covered by StoreControllerTest::testARefusedInstallIsNotRecorded (phpunit): an install of a lead-only item reports success false and the install ledger is never asked to record it

### Requirement: An administrator publishes a template from local configuration

Pipelinq MUST list the local configuration objects a marketplace item of a kind may carry. It MUST publish an item whose components are copies of the chosen objects without their identity, to the configured registry, and only for a user OpenRegister's `canPublish()` admits. An object outside the kind, or one that is not on this instance, MUST refuse the publish.

#### Scenario: publish the Woo pipeline
@e2e exclude covered by StoreControllerTest::testPublishSendsTheItemWithTheAssembledComponents and StoreTemplateAssemblerTest::testTheChosenObjectsBecomeComponentsWithoutTheirIdentity (phpunit): the Woo item is sent to the engine's publish with the chosen pipeline as its one component, and the assembler drops id, owner and the other identity keys; seen failing with the identity strip removed.


- GIVEN the pipeline "Woo-vragen" on this instance and the store's registry is `local`
- WHEN an administrator publishes "Pipeline voor Woo-vragen" 1.0.0 of kind pipeline with that pipeline chosen
- THEN the registry holds a commercial-template "Pipeline voor Woo-vragen" whose one component is the pipeline without its id or owner

#### Scenario: someone who may not publish
@e2e exclude covered by StoreControllerTest::testPublishRefusesAUserWhoMayNotPublish (phpunit): when canPublish is false publish() answers 403 and GenericStoreService::publish is never called


- GIVEN a user who is not an administrator
- WHEN they publish
- THEN the answer is 403 and nothing is sent
