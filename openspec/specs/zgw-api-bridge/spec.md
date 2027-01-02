# zgw-api-bridge Specification

## Purpose

A REST bridge from pipelinq to the ZGW APIs (Zaken, Documenten, Besluiten, Catalogi, Autorisaties, Notificaties), with JWT authentication, notification subscriptions, optimistic concurrency, role mapping and coexistence with the StUF adapter. Synced from the archived change `2026-06-14-zgw-api-bridge`.

## Requirements

### Requirement: OAuth2 / JWT client authentication (REQ-ZGW-001)

The bridge MUST mint per-request JWTs following the VNG-API-Common authentication profile: HS256 signed, issued by clientId, with claims `client_id`, `iss=clientId`, `user_id`, `user_representation`, `iat`, and a leeway of at most 60 seconds vs. the receiving component's clock. Tokens MUST be re-minted per request (no caching) per the VNG profile, unless the endpoint advertises `Authorization: Bearer` reuse via a documented override on the ZgwEndpoint.

#### Scenario: JWT minted with required claims
@e2e exclude covered by ZgwApiClientTest::testMintJwtCarriesAllRequiredClaims (phpunit): the minted HS256 JWT carries client_id and iss pipelinq-zoetermeer, user_id, user_representation, an iat within 60s of now, and verifies with the configured secret only.

- GIVEN `ZgwClient` "zgw-client-zoetermeer" with secret retrieved from the vault
- WHEN the bridge issues GET /zaken/api/v1/zaken/3f9a-...-c1 against ZRC
- THEN the Authorization header MUST be "Bearer <JWT>" AND the JWT payload MUST contain `client_id="pipelinq-zoetermeer"`, `iss="pipelinq-zoetermeer"`, `user_id="pipelinq"`, `user_representation="Pipelinq backend (Conduction)"`, `iat` within 60s of wall clock, and HS256 signature verifiable with the configured secret

#### Scenario: clock-skew rejection surfaces clearly
@e2e exclude covered in part by ZgwApiClientTest::testLooksLikeClockSkewMatchesVngFaultStrings and ClockSkewExceptionTest (phpunit): the VNG fault strings are recognised and the exception carries the local time it was raised at.

- GIVEN the pipelinq host clock is 5 minutes ahead of the ZRC host
- WHEN the bridge calls GET /zaken/api/v1/zaken/3f9a-...-c1
- THEN the 401 or 403 with VNG fault text "JWT verlopen" or "JWT nog niet geldig" MUST be caught AND a ClockSkewException MUST be raised whose message names the URL and the status AND whose `observedTime` is the local Unix time (the server time is not read from the response, so `serverTime` is 0) AND no automatic retry MUST be performed

### Requirement: Zaken API (ZRC) resource client (REQ-ZGW-002)

The bridge MUST implement typed clients for the ZRC resources it reads and reports on: a zaak (GET, with its ETag refreshed onto the ZgwResourceMapping), statussen (POST and GET) and rollen (idempotent initiator link). Creating and updating a zaak, a document or a besluit in the ZGW component is not done by this app: those writes are routed through the OpenConnector ZGW connector (ADR-085, a national-standard surface belongs in OpenConnector, not in a leaf; see `lib/Settings/register.d/80-zgw-api-bridge.json`).

#### Scenario: addStatus appends to zaak
@e2e exclude covered by ZrcClientReadAndStatusTest::testAddStatusPostsToStatussenAndReturnsTheLocation and testAddStatusFallsBackToTheBodyUrlThenEmpty (phpunit): the status is POSTed to /statussen of the ZRC with the zaak URL first and the URL of the created status is returned (the Location header, else the body url).

- GIVEN an existing ZgwResourceMapping for the zaak
- WHEN `bridge.addStatus({zaak: <url>, statustype: <statustype-url>, datumStatusGezet: "2026-05-21T09:00:00+02:00", statustoelichting: "Aanvraag ontvangen via pipelinq"})` is invoked
- THEN POST /zaken/api/v1/statussen MUST be sent with the zaak URL of the mapping AND the URL of the created status MUST be returned to the caller

### Requirement: Documenten API (DRC) writes are delivered by OpenConnector (REQ-ZGW-003)

Uploading a document to the DRC (inline for a small file, the multipart protocol for a large one) and linking it to a zaak is not done by this app. The OpenConnector ZGW connector delivers it (ADR-085); pipelinq holds no DRC client and no `createEnkelvoudigInformatieobject`.

### Requirement: Besluiten API (BRC) writes are delivered by OpenConnector (REQ-ZGW-004)

Creating a besluit in the BRC and linking its informatieobject is not done by this app. The OpenConnector ZGW connector delivers it (ADR-085); pipelinq holds no BRC client. What pipelinq keeps is the pre-flight lookup of a besluittype in the ZTC cache (REQ-ZGW-005).

### Requirement: Catalogi API (ZTC) consumption and caching (REQ-ZGW-005)

The bridge MUST consume the ZTC to resolve zaaktypen, statustypen, roltypen, resultaattypen and besluittypen by omschrijving + zaaktype-version, returning URLs that are then used in ZRC/BRC calls. The bridge MUST cache ZTC responses keyed by omschrijving + geldigheid window with a default TTL of 1 hour and MUST invalidate the cache when a NRC notification on the "catalogi" kanaal is received.

#### Scenario: zaaktype URL resolved from omschrijving
@e2e exclude covered by ZtcClientTest::testResolveZaaktypeCachesUrl (phpunit): resolveZaaktype('Evenementenvergunning') returns the ZTC zaaktype URL and a second call within the TTL is answered from the cache without another ZTC call.

- GIVEN ZTC contains a published zaaktype with `omschrijving="Evenementenvergunning"` and currently-valid geldigheid
- WHEN `bridge.resolveZaaktype("Evenementenvergunning")` is invoked
- THEN GET /catalogi/api/v1/zaaktypen?omschrijving=Evenementenvergunning MUST return the zaaktype AND the URL MUST be cached for 1 hour AND subsequent resolveZaaktype calls within the TTL MUST NOT hit the ZTC

#### Scenario: NRC catalogi notification invalidates cache
@e2e exclude covered by NrcNotificationListenerTest::testCatalogiNotificationInvalidatesZtcCache (phpunit): a catalogi-kanaal notification invalidates the ZTC cache once; ZtcClientTest::testInvalidateCacheClearsBucket shows the next resolve re-fetches.

- GIVEN a cached zaaktype URL for "Evenementenvergunning"
- WHEN a NRC notification with `kanaal="catalogi"`, `resource="zaaktype"`, `actie="update"` arrives
- THEN the affected cache entry MUST be invalidated AND the next resolveZaaktype call MUST re-fetch from the ZTC

#### Scenario: besluittype not in catalogus raises pre-flight
@e2e exclude covered by ZtcLookupGoldenTest and BesluittypeNotInCatalogusExceptionTest (phpunit): resolveBesluittype finds nothing for an omschrijving and raises BesluittypeNotInCatalogusException.

- GIVEN an omschrijving that no besluittype in the ZTC catalogus matches
- WHEN `ZtcClient::resolveBesluittype` is invoked
- THEN BesluittypeNotInCatalogusException MUST be raised, so the caller can stop before any write is sent

### Requirement: Autorisaties API (AC) consumption (REQ-ZGW-006)

The bridge MUST query the AC on startup and on a configurable refresh interval (default 15 minutes) to discover which scopes the configured ZgwClient holds per zaaktype/informatieobjecttype/besluittype/component. Operations MUST be guarded client-side: an attempt to createZaak on a zaaktype for which the client lacks `zaken.aanmaken` scope MUST fail before the HTTP call.

#### Scenario: missing scope blocks createZaak
@e2e exclude covered by AcClientScopeScenarioTest::testAMissingScopeIsNamedInTheRefusal (phpunit): with only zaken.lezen granted, require() raises InsufficientScopeException naming zaken.aanmaken and the zaaktype before any ZRC call is made.

- GIVEN the AC reports that pipelinq-zoetermeer holds {zaken.lezen} on zaaktype "Evenementenvergunning" but not zaken.aanmaken
- WHEN `bridge.createZaak` is invoked for that zaaktype
- THEN an InsufficientScopeException MUST be raised AND no HTTP POST to ZRC MUST be sent AND the error message MUST list the missing scope by name

#### Scenario: scope refresh picks up newly granted permission
@e2e exclude covered by AcClientScopeScenarioTest::testARefreshPicksUpANewlyGrantedScope (phpunit): after the refresh interval the AC is read again and the newly granted zaken.aanmaken permits the call.

- GIVEN the AC initially reports {zaken.lezen} only AND a beheerder grants zaken.aanmaken AND the 15-minute refresh elapses
- WHEN `bridge.createZaak` is invoked
- THEN the refreshed scope cache MUST permit the call AND the POST to ZRC MUST proceed

### Requirement: Notificaties (NRC) subscription lifecycle (REQ-ZGW-007)

The bridge MUST register an NrcAbonnement on first activation of a ZgwEndpoint and keep it in sync with the configured kanalen + filters. Inbound notifications POSTed to the callbackUrl MUST be authenticated via a Bearer token unique per abonnement, then dispatched to per-kanaal handlers that update the corresponding ZgwResourceMapping and trigger pipelinq workflows.

#### Scenario: first activation registers abonnement
@e2e exclude covered by NrcSubscriptionServiceCharacterisationTest::testRegistrationPostsAndStores (phpunit): registration POSTs /abonnement with callbackUrl, a Bearer secret and the kanalen, and saves the NrcAbonnement record.

- GIVEN endpoint `zgw-ep-zoetermeer-openzaak` is configured with `kanalen=[zaken filtered by bronorganisatie=002564440, besluiten]`
- WHEN the endpoint is set `actief=true`
- THEN POST /api/v1/abonnement MUST be sent to the NRC AND the returned URL + the chosen callback bearer secret MUST be persisted on a new NrcAbonnement

#### Scenario: inbound zaak.statusGewijzigd updates pipelinq Request
@e2e exclude covered by NrcNotificationListenerTest::testStatusCreatedUpdatesRequestStatus (phpunit): a zaken/status/create notification for a mapped zaak GETs the status, resolves its statustype omschrijving and saves it as the linked Request's status.

- GIVEN an NrcAbonnement is active AND a ZgwResourceMapping exists for zaak URL X linked to req-2026-evenement-zoetermeer-0456
- WHEN POST /api/zgw/notificaties/inbox arrives with Bearer matching the abonnement secret AND body {kanaal: "zaken", hoofdObject: X, resource: "status", actie: "create", resourceUrl: <status-url>}
- THEN the bridge MUST GET the status URL, resolve its statustype omschrijving from the ZTC cache, and update the pipelinq Request.status field within 5s of inbox arrival

### Requirement: Coexistence with stuf-zkn-bg-adapter (REQ-ZGW-008)

For a given gemeente, exactly one of (stuf-zkn-bg-adapter endpoint, zgw-api-bridge endpoint) MUST be marked as the active write path for a given zaaktype domain at any time. Read-only consumption of both MAY coexist during a migration. The bridge MUST detect a double-registration attempt (same pipelinq Request resulting in both a StUF zaak and a ZGW zaak) and raise an error before the second registration is committed.

#### Scenario: gemeente in migration uses both for read, ZGW for write

- GIVEN gemeente Zoetermeer has both a StufEndpoint (legacy Centric, marked write="off", read="on") and a ZgwEndpoint (Open Zaak, marked write="on", read="on")
- WHEN a new pipelinq Request is created
- THEN `bridge.createZaak` MUST be invoked AND `adapter.creeerZaak` MUST NOT be invoked AND any inbound notifications from either backend MUST be merged into the same Request via the per-endpoint ZaaksysteemMapping/ZgwResourceMapping rows

#### Scenario: misconfiguration with both write=on is rejected
@e2e exclude covered by ZgwCoexistenceValidatorTest::testBothWritePathsActiveRaises (phpunit): a StUF and a ZGW endpoint both with write on for one gemeente raise DoubleWritePathException before any call; testTheRefusalIsExact pins the message.

- GIVEN both endpoints for Zoetermeer are accidentally set to `write="on"`
- WHEN the pipelinq routing service tries to register a new Request
- THEN a DoubleWritePathException MUST be raised before any external call AND the needs-input event MUST instruct the beheerder to disable one write path

### Requirement: ETags on read (REQ-ZGW-009)

The bridge MUST capture the ETag of a zaak it reads and keep it on the ZgwResourceMapping. PATCH with If-Match against the ZRC and DRC, and the handling of a 412 Precondition Failed, belong to the OpenConnector ZGW connector that performs the writes (ADR-085); pipelinq has no `updateZaak`.

#### Scenario: a read refreshes the cached ETag
@e2e exclude covered by ZrcClientReadAndStatusTest::testGetZaakSavesTheEtagOnTheMappingBySelfUuid and testGetZaakSavesTheEtagOnTheMappingById (phpunit): GET of the zaak saves the response ETag on the mapping found by its own uuid or by id, and writes nothing without an ETag or a mapping identity.

- GIVEN a ZgwResourceMapping for zaak URL X
- WHEN the bridge GETs X and the ZRC answers with an ETag
- THEN the ETag MUST be saved on the mapping

### Requirement: Rol mapping pipelinq Contact ↔ ZGW rol (REQ-ZGW-010)

The bridge MUST register pipelinq Contact entities as rollen on the zaak using the appropriate roltype (typically "Initiator"). For natuurlijke personen the betrokkeneIdentificatie MUST carry inpBsn; for niet-natuurlijke personen the innNnpId (RSIN/KvK). The bridge MUST avoid duplicate rol creation by querying GET /rollen?zaak=<url>&betrokkeneType=natuurlijk_persoon before posting.

#### Scenario: initiator rol created once
@e2e exclude covered by ZrcClientLinkInitiatorGoldenTest::testScenario (phpunit): linkInitiator GETs /rollen for the zaak first and, without a match, POSTs one rol with the roltype, betrokkeneIdentificatie and roltoelichting.

- GIVEN a Contact "Jeroen van der Velde" (BSN 123456789) linked to req-2026-evenement-zoetermeer-0456 AND the zaak just created AND roltype "Initiator" resolved from ZTC
- WHEN `bridge.linkInitiator` is invoked
- THEN GET /rollen?zaak=<url>&betrokkeneType=natuurlijk_persoon MUST be sent first; on empty results POST /rollen MUST include `betrokkeneType="natuurlijk_persoon"`, `betrokkeneIdentificatie={inpBsn: "123456789"}`, `roltype=<url>`, `roltoelichting="Aanvrager evenementenvergunning"`

#### Scenario: idempotent re-link skips POST
@e2e exclude covered by ZrcClientTest::testLinkInitiatorIdempotentSkipsPost (phpunit): with a rol for BSN 123456789 already on the zaak, linkInitiator makes only the GET and returns the existing rol URL.

- GIVEN the same setup but a rol for BSN 123456789 already exists on the zaak
- WHEN `bridge.linkInitiator` is invoked a second time
- THEN no POST MUST be sent AND the existing rol URL MUST be returned to the caller (treated as success)

