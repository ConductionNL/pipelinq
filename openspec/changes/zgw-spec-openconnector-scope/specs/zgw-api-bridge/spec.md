## MODIFIED Requirements

### Requirement: Zaken API (ZRC) resource client (REQ-ZGW-002)

The bridge MUST implement typed clients for the ZRC resources it reads and reports on: a zaak (GET, with its ETag refreshed onto the ZgwResourceMapping), statussen (POST and GET) and rollen (idempotent initiator link). Creating and updating a zaak, a document or a besluit in the ZGW component is not done by this app: those writes are routed through the OpenConnector ZGW connector (ADR-085).

#### Scenario: addStatus appends to zaak
@e2e exclude covered by ZrcClientReadAndStatusTest::testAddStatusPostsToStatussenAndReturnsTheLocation (phpunit)
- **GIVEN** an existing ZgwResourceMapping for the zaak
- **WHEN** `bridge.addStatus` is invoked
- **THEN** POST /statussen is sent with the zaak URL of the mapping and the URL of the created status is returned

### Requirement: Documenten API (DRC) writes are delivered by OpenConnector (REQ-ZGW-003)

Uploading a document to the DRC and linking it to a zaak is delivered by the OpenConnector ZGW connector (ADR-085), not by this app.

### Requirement: Besluiten API (BRC) writes are delivered by OpenConnector (REQ-ZGW-004)

Creating a besluit in the BRC is delivered by the OpenConnector ZGW connector (ADR-085), not by this app.

### Requirement: ETags on read (REQ-ZGW-009)

The bridge MUST capture the ETag of a zaak it reads and keep it on the ZgwResourceMapping. PATCH with If-Match and the 412 handling belong to the OpenConnector ZGW connector.

#### Scenario: a read refreshes the cached ETag
@e2e exclude covered by ZrcClientReadAndStatusTest::testGetZaakSavesTheEtagOnTheMappingBySelfUuid (phpunit)
- **GIVEN** a ZgwResourceMapping for zaak URL X
- **WHEN** the bridge GETs X and the ZRC answers with an ETag
- **THEN** the ETag is saved on the mapping

## REMOVED Requirements

### Requirement: createZaak persists URL mapping
**Reason**: zaak creation is delivered by the OpenConnector ZGW connector (ADR-085); the scenarios "createZaak persists URL mapping", "small PDF uploaded inline and linked", "large file uses multipart protocol", "vergunning verleend creates besluit with document", "PATCH zaak preserves ETag" and "412 surfaces with both versions" go with it.
