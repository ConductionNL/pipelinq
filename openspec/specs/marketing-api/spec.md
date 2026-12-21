---
status: in-progress
---

# marketing-api Specification

**OpenSpec changes**: [marketing-segments-ui-repair](../../changes/marketing-segments-ui-repair/) _(in progress)_ — fixes pipelinq#773 (`SegmentService::resolveSchemaProperties()` calling a removed `SchemaMapper::find()` parameter), removes the `@e2e exclude` this blocked, and adds `PATCH /api/segments/{id}` and `POST /api/segments/preview`.

## Purpose
Exposes the REST API for marketing blasts, segments, and campaign templates with standard CRUD, pagination, and filtering. It derives user identity from the server session rather than trusting the request body, validates segment rule trees and template compliance before saving, and returns generic error messages that do not leak internal details.
## Requirements
### Requirement: API Endpoints CRUD and Query

All Blast, Segment, CampaignTemplate API endpoints SHALL support standard
CRUD operations with proper authorization and error handling. User identity
SHALL be derived from `IUserSession`, never trusted from the frontend.

#### Scenario: GET /api/blasts returns paginated list with filters

- **GIVEN** a current user with Pipelinq access
- **WHEN** they GET `/api/blasts?status=sent&page=1&limit=20`
- **THEN** the response SHALL be HTTP 200 with a `data[]` array and a `pagination` object
- **AND** filtering by status SHALL return only matching blasts

#### Scenario: POST /api/blasts creates new blast in draft

- **GIVEN** a valid Segment, Template, and connector source
- **WHEN** POST `/api/blasts` with name/segmentId/templateId/channel/connectorSourceId
- **THEN** the response SHALL be HTTP 201 with a new Blast object in draft status

#### Scenario: Error responses use generic messages
@e2e exclude covered by BlastControllerTest::testCreateWithAnInvalidSegmentIsAGeneric400 (phpunit): an unknown segmentId answers HTTP 400 with exactly {error: 'Invalid segment'} and the object store is unchanged.

- **GIVEN** an invalid segmentId in the POST body
- **WHEN** POST `/api/blasts`
- **THEN** the response SHALL be HTTP 400 with a generic message ("Invalid segment") that does NOT expose internal details

#### Scenario: User identity from IUserSession only
@e2e exclude covered by BlastControllerTest::testCreateAnswers201WithADraftBlastStampedWithTheSessionUser (phpunit): a body carrying createdBy 'admin-user-id' yields a Blast whose createdBy is the signed-in user's uid.

- **GIVEN** a POST that includes `"createdBy": "admin-user-id"` in the body
- **WHEN** the controller processes the request
- **THEN** it SHALL ignore the body value and set createdBy from `IUserSession.getUser().getUID()`

#### Scenario: Segment create validates rule tree

`SegmentService::resolveSchemaProperties()` no longer passes the `published` named argument OpenRegister's `SchemaMapper::find()` removed (commit `ea99a5004`), so the schema lookup this scenario depends on no longer throws (marketing-segments-ui-repair, pipelinq#773). Exercised end to end by `tests/e2e/spec-coverage/marketing.spec.ts` ("POST /api/segments validates the rule tree before saving") against the app's real `contact` schema fields.

- **GIVEN** a POST `/api/segments` with a rule tree
- **WHEN** the controller processes it
- **THEN** it SHALL call `SegmentService.validateRules()` before save and reject invalid trees with field-level errors

#### Scenario: Template create validates compliance

- **GIVEN** a POST `/api/templates` for an email channel
- **WHEN** the controller processes it
- **THEN** it SHALL call `ComplianceService.validateTemplate()` and reject templates missing the unsubscribe token or physical address

#### Scenario: Template update keeps the fields the request leaves out

- **GIVEN** an existing CampaignTemplate
- **WHEN** PATCH `/api/templates/{id}` carries only some of its fields
- **THEN** only those fields SHALL change, the others SHALL keep their stored values, and the result SHALL be re-validated before it is saved

@e2e exclude covered by tests/Unit/Controller/TemplateControllerTest.php::testPartialUpdateKeepsTheFieldsItLeavesOut (phpunit): a PATCH with only the name keeps bodyHtml, footerOverride and replyTo; tests/Unit/Service/ComplianceTemplatesTest.php::testPatchTemplateRevalidates asserts the merged template is re-validated and an invalid result is not saved

#### Scenario: A stored template can be validated without saving

- **GIVEN** an existing CampaignTemplate
- **WHEN** POST `/api/templates/{id}/validate`, optionally with a `channel`
- **THEN** the response SHALL be HTTP 200 with `{valid, error}` from `ComplianceService.validateTemplate()` on the requested channel, or the template's own when none is given, and nothing SHALL be saved
- **AND** an unknown id SHALL answer HTTP 404

@e2e exclude covered by tests/Unit/Controller/TemplateControllerTest.php::testValidateUsesTheRequestedChannelOverTheTemplatesOwn (phpunit): HTTP 200 {valid, error} on the requested channel, else the template's own, nothing saved; testValidateReturnsNotFoundForAnUnknownTemplate asserts the 404

### Requirement: Segment Update and Unsaved-Tree Preview

`SegmentController` SHALL expose `PATCH /api/segments/{id}` to update an
existing Segment's name, description, audience or rule tree, re-validating
the rule tree with `SegmentService.validateRules()` before persisting exactly
as `POST /api/segments` does. It SHALL also expose `POST /api/segments/preview`
to validate and estimate a rule tree that has not been persisted yet — the
call the segment form's live-validation and debounced size-estimate need before
a Segment has an id to call `POST /api/segments/{id}/size` against.

#### Scenario: PATCH updates a Segment after re-validation
@e2e exclude covered by SegmentControllerTest::testUpdateRecomputesEstimatedSizeThroughRealService (phpunit): HTTP 200 with the updated Segment and a recomputed, persisted estimatedSize; testUpdateReturns400ForInvalidRuleTree asserts the 400, and SegmentServiceTest::testUpdateSegmentRejectsInvalidRuleTree that an invalid tree is refused before any write.

- **GIVEN** an existing Segment and an edited rule tree
- **WHEN** PATCH `/api/segments/{id}` is called with the edited tree
- **THEN** the response SHALL be HTTP 200 with the updated Segment and a freshly recomputed `estimatedSize`
- **AND** an invalid edited tree SHALL be rejected with HTTP 400 and the existing Segment SHALL remain unchanged

#### Scenario: PATCH on an unknown Segment id is a generic 404
@e2e exclude covered by SegmentControllerTest::testUpdateReturns404ForUnknownSegment (phpunit): HTTP 404 with only the generic {error: 'Segment not found'} body.

- **GIVEN** a Segment id that does not exist
- **WHEN** PATCH `/api/segments/{id}` is called
- **THEN** the response SHALL be HTTP 404 with a generic message

#### Scenario: POST /api/segments/preview validates and estimates an unsaved tree
@e2e exclude covered by SegmentControllerTest::testPreviewReturnsServiceResult (phpunit): HTTP 200 with {valid, error, estimatedSize}, createSegment and updateSegment never called; SegmentServiceCoverageTest::testPreviewRulePayload asserts an invalid tree reports valid false with estimatedSize 0 and a valid one counts its matches.

- **GIVEN** an entityType and a rule tree that has not been saved
- **WHEN** POST `/api/segments/preview` is called
- **THEN** the response SHALL be HTTP 200 with `{valid, error, estimatedSize}`, counting matches only when `valid` is true
- **AND** no Segment object SHALL be persisted by this call

