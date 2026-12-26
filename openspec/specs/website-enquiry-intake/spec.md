# website-enquiry-intake Specification

## Purpose
Gives an anonymous website visitor a way to reach the CRM that cannot be used to write CRM state. An enquiry records what someone typed and nothing more; turning it into a client, a contact and a lead is a decision a person in the sales group makes afterwards.

## Requirements

### Requirement: The enquiry schema is wired into the settings import

`webForm` SHALL appear in `SettingsLoadService::SCHEMA_SLUGS`, so the import writes its schema id to the `webForm_schema` app-config key. `enquiry` SHALL stay in the list until the drain reports zero pending, because the drain reads `enquiry_schema` to find what is still held.

#### Scenario: The schema ids reach app config
- **GIVEN** `SettingsLoadService::SCHEMA_SLUGS`
- **WHEN** it is read
- **THEN** it SHALL contain `webForm` and `enquiry`

#### Scenario: The schema id reaches app config
@e2e exclude covered by SchemaConfigKeysAreWrittenTest::testEveryKeyAServiceReadsIsWrittenByTheInstallOrListedWithAReason (phpunit): WebFormFinder reads webForm_schema, and the test fails unless SettingsLoadService::SCHEMA_SLUGS lists webForm so the import writes that key (removing webForm from the list turns it red)
- **GIVEN** `SettingsLoadService::SCHEMA_SLUGS`
- **WHEN** it is read
- **THEN** it SHALL contain `webForm`, whose id the import writes to `webForm_schema`


### Requirement: The intake endpoint accepts an anonymous submission

`POST /api/enquiry` (the address conduction-website posts to, its `source` being the form's key) and `POST /api/web-forms/{key}/submit` SHALL be reachable without authentication, without a CSRF token, and SHALL be rate-limited per anonymous caller. They SHALL accept `application/x-www-form-urlencoded` so a cross-origin browser POST is a CORS simple request and needs no preflight, and SHALL reflect the request Origin on the response so the submitting page can read the result. An `Idempotency-Key` header SHALL make a repeated submit answer the first one.

#### Scenario: An anonymous visitor can submit an enquiry
@e2e exclude covered by WebFormControllerTest::testActionsArePublicAndRateLimited, WebFormControllerTest::testSubmitBySourceCreatesAndAnswers201 and WebFormIntakeServiceTest::testNoEnquiryIsWritten (phpunit): both submit actions are public, CSRF-free and rate-limited; a POST with source website-support and a message answers 201 with id, reference and receivedAt; no write targets the enquiry schema
- **GIVEN** no authenticated session
- **WHEN** `POST /api/enquiry` is called with a `message` and `source: "website-support"`
- **THEN** the response SHALL be HTTP 201 with the destination's `id`, `reference` and `receivedAt`
- **AND** no `enquiry` object SHALL be created

#### Scenario: The submitted contact details are readable afterwards
- **GIVEN** a support form submit with `contactName`, `contactEmail` and `organisation`
- **WHEN** the created ticket is read back
- **THEN** `reporterName`, `reporterEmail` and `reporterOrganisation` SHALL hold those three values, unchanged

@e2e exclude the endpoint is an HTTP contract with no pipelinq screen. Asserted by PHPUnit (WebFormControllerTest)

### Requirement: The endpoint decides state, the submitter does not

Only the fields the form maps SHALL reach the destination object, and the form's fixed values (for example `channel`, `status`, `ticketType`) SHALL be set whatever the submitter sent. A field sent as a nested shape SHALL be treated as absent; a list of plain values (a multiple-choice answer) SHALL be kept. A blank field the form lists in `fieldFallbacks` SHALL be filled from the first filled field it names.

#### Scenario: A submitted status is discarded
- **GIVEN** a submit carrying `status: "converted"` on a form that does not map `status`
- **WHEN** it is accepted
- **THEN** the created object's `status` SHALL be the form's fixed value

#### Scenario: A submitted conversion link is discarded
- **GIVEN** a submit carrying `lead` set to an existing lead's uuid, on a form that does not map `lead`
- **WHEN** it is accepted
- **THEN** the created object SHALL have no `lead` set

#### Scenario: A submitted handler is discarded
- **GIVEN** a submit carrying `assignee: "admin"`, on a form that does not map `assignee`
- **WHEN** it is accepted
- **THEN** the created object SHALL have no `assignee` set

#### Scenario: A field sent as an array is treated as absent
@e2e exclude covered by WebFormIntakeServiceTest::testFallbackFillsTheTitleAndNestedShapesAreDropped (phpunit): a submit with contactPhone as a nested shape is accepted and the payload handed to the destination carries no contactPhone
- **GIVEN** a submit carrying `contactPhone` as a nested shape
- **WHEN** it is accepted
- **THEN** the created object SHALL have no phone set, and the request SHALL NOT error

#### Scenario: Framework route parameters are not stored
- **GIVEN** a submit whose request params include Nextcloud's own `_route`
- **WHEN** it is accepted
- **THEN** the created object SHALL have no `_route`, because no form maps it

#### Scenario: A blank title is filled from the organisation
- **GIVEN** a submit without a title, with `organisation: "Acme BV"`, on a form whose `fieldFallbacks.title` lists `organisation`
- **WHEN** it is accepted
- **THEN** the submitted title SHALL be `Acme BV`

@e2e exclude a discarded field is not observable in any screen. Asserted by PHPUnit (WebFormIntakeServiceTest)

### Requirement: The source is refused unless it is on the allowlist

The endpoint SHALL refuse a submit whose key names no published form, with HTTP 400 and nothing stored. A draft or unpublished form SHALL NOT take submits. Adding a form is an admin publishing a `webForm`, checked against its destination, not a code change.

#### Scenario: An unknown source is refused
@e2e exclude covered by WebFormIntakeServiceTest::testUnknownOrDraftKeyIsRefused and WebFormControllerTest::testRefusalsKeepTheirStatusAndFindings (phpunit): an unpublished, draft or empty key throws a 400 refusal and nothing is submitted; the endpoint answers it with 400
- **GIVEN** a submit with `source: "not-a-real-form"`
- **WHEN** it is posted
- **THEN** the response SHALL be HTTP 400 and nothing SHALL be stored

#### Scenario: A known source is accepted
@e2e exclude covered by WebFormControllerTest::testSubmitTakesTheKeyFromTheRoute and WebFormIntakeServiceTest::testLeadFormCreatesALead (phpunit): a submit for website-partner answers 201, and a published partner form is submitted into its destination
- **GIVEN** a submit with `source: "website-partner"`, a published form
- **WHEN** it is posted
- **THEN** the response SHALL be HTTP 201
@e2e exclude covered by WebFormControllerTest::testSubmitBySourceCreatesAndAnswers201 (phpunit): a submit for a published form answers 201 with id, reference and receivedAt (mutation-checked on the status); the form key in the test is website-support


### Requirement: An empty submission is refused

The endpoint SHALL refuse a submit that fills none of the fields its form lists in `requireAnyOf` (the seeded website forms: `message` or `contactEmail`), or, without that list, none of its mapped fields, with HTTP 400 and nothing stored. An answer longer than 20,000 characters SHALL be refused whole, never cut.

#### Scenario: A submission with nothing to act on is refused
@e2e exclude covered by WebFormIntakeServiceTest::testEmptySubmitIsRefused (phpunit): a submit with only contactName and source (and one with a blank message) is refused with 400 and nothing is submitted
- **GIVEN** a submit with only `contactName` and `source`
- **WHEN** it is posted
- **THEN** the response SHALL be HTTP 400 and nothing SHALL be stored


### Requirement: A filled honeypot is refused

The endpoint SHALL accept optional fields a human never fills (`website`, and OpenRegister's `_hp`). When one arrives non-empty, or as a list, the submit SHALL be refused with HTTP 400 and nothing stored.

#### Scenario: A bot that fills every field is refused
@e2e exclude covered by WebFormIntakeServiceTest::testFilledHoneypotStoresNothing (phpunit): a filled website honeypot is refused with 400 and nothing is submitted
- **GIVEN** a submit with the honeypot field set to any non-empty value
- **WHEN** it is posted
- **THEN** the response SHALL be HTTP 400 and nothing SHALL be stored

#### Scenario: A honeypot sent as an array is refused, not read as empty
- **GIVEN** a submit with the honeypot field sent as `["x"]`
- **WHEN** it is posted
- **THEN** the response SHALL be HTTP 400 and nothing SHALL be stored

@e2e exclude the honeypot is hidden from humans by design. Asserted by PHPUnit (WebFormIntakeServiceTest)

### Requirement: The addressbook identity is resolved, never minted

`client` and `contact` both require `contactsUid`, whose own declaration says it is resolved or created via ContactVcardService and never minted locally. The flow SHALL obtain that identity through a pipelinq node that calls `ContactVcardService`, and SHALL NOT write a value of its own devising.

The node SHALL refuse, rather than continue, when an identity cannot be provisioned. It SHALL pass only the fields its configuration names, so provisioning an organisation does not reach for a person's email address.

#### Scenario: A client and a contact from one enquiry get different identities

- **GIVEN** an enquiry with both an organisation and a person's email
- **WHEN** it is converted
- **THEN** the client's `contactsUid` and the contact's `contactsUid` SHALL differ

#### Scenario: An unavailable addressbook refuses rather than inventing a uid

- **GIVEN** a Contacts backend that cannot provision
- **WHEN** the node runs
- **THEN** it SHALL throw, and no object SHALL be written with a locally minted uid

@e2e exclude both are properties of a PHP flow node with no UI surface; asserted by PHPUnit (ProvisionContactIdentityNodeTest), including the conflation regression found on a live rig where both uids came back identical

### Requirement: A website form submits into the destination it names

Each published website form SHALL name its destination: a `ticket`, a `lead`, a `contact` or another pipelinq object (decision 181). There SHALL be no fixed default. A form is a `webForm` object in the pipelinq register: a `key` the website sends, a `status`, a `destination` (register and schema) with a `mapping` of fields onto that schema's properties, or several `writes` that are created all or none. The website endpoint SHALL submit into that destination through OpenRegister's submit service, and SHALL answer with its reference and `receivedAt`. The honeypot, rate limit, `source` allowlist and empty-message checks SHALL run before the submit. A form without a destination SHALL NOT be published. The write SHALL run as pipelinq's disabled system account, so a destination that grants create only to signed-in users is not opened to anonymous creates; the form's mapping is the list of what a visitor may set.

The three forms conduction-website ships SHALL be seeded as published forms with the form's key as `source`: `website-support` into `ticket`, with `ticketType: request`, `channel: website` and `status: new`, and `website-contact` and `website-partner` into `lead` (see the requirement on the contact and partner forms below). An admin MAY point each one at another destination; a re-import does not overwrite that choice.

#### Scenario: The support form creates a ticket
@e2e exclude covered by WebFormIntakeServiceTest::testSupportFormCreatesATicket (phpunit): the website-support submit writes only a ticket (channel website, no enquiry) and answers its reference TICKET-1.
@e2e exclude covered by WebFormIntakeServiceTest::testSupportFormCreatesATicket and WebFormIntakeServiceTest::testNoEnquiryIsWritten (phpunit): the support form submits one ticket write with channel website and ticketType request and answers its reference TICKET-1; no write targets enquiry
- **GIVEN** the support form on the website, whose destination is `ticket`
- **WHEN** a visitor submits a message with an email address
- **THEN** a ticket with channel `website` exists before the response returns
- **AND** the response carries its reference
- **AND** no `enquiry` object is written

#### Scenario: The partner form creates a lead
@e2e exclude covered by WebFormIntakeServiceTest::testLeadFormCreatesALead (phpunit): the partner-programme submit writes only a lead and answers its reference LEAD-1.
- **GIVEN** a website form whose destination is `lead`
- **WHEN** a visitor submits it
- **THEN** a lead exists before the response returns and no ticket or enquiry is written

#### Scenario: A filled honeypot stores nothing
@e2e exclude covered by WebFormIntakeServiceTest::testFilledHoneypotStoresNothing (phpunit): a submit with the honeypot field filled is refused with 400 and the submitter is never called, so nothing is stored
- **GIVEN** a submit with the honeypot field filled
- **WHEN** it arrives
- **THEN** no object exists and the answer carries no reference

#### Scenario: A refused payload names each property
@e2e exclude covered by WebFormIntakeServiceTest::testRefusedPayloadKeepsItsFindings (phpunit): an OpenRegister refusal of the email format surfaces as a 422 WebFormSubmitException carrying the per-property findings.
@e2e exclude covered by WebFormIntakeServiceTest::testRefusedPayloadKeepsItsFindings and WebFormControllerTest::testRefusalsKeepTheirStatusAndFindings (phpunit): an email the destination refuses surfaces as 422 with OpenRegister's per-property findings, and the endpoint answers 422 with those findings
- **GIVEN** a submit whose email address the destination's `format: email` refuses
- **WHEN** it arrives
- **THEN** the response is HTTP 422 with OpenRegister's findings, and nothing is stored

#### Scenario: A destination that is down answers try again later
- **GIVEN** the destination cannot be written
- **WHEN** a submit arrives
- **THEN** the response is HTTP 503 "try again later", nothing is stored, and no queue holds the submit

@e2e exclude an HTTP contract with no pipelinq screen: the only browser that posts to it is the conduction-website form. Asserted by PHPUnit (WebFormIntakeServiceTest, WebFormControllerTest); the live submit is owed in the live pass (decision 139)

### Requirement: Held website messages are drained into the destination their form names

`occ pipelinq:enquiry:drain` SHALL submit every open `enquiry` (status `new`) into the destination of the published website form whose key equals the enquiry's `source`, through the same intake a visitor's submit uses, and SHALL report each one as delivered (with the destination's reference), refused (with the finding codes) or unmapped (no published form for its source). An unmapped enquiry SHALL NOT be guessed into a destination. Without `--apply` the command SHALL write nothing. With `--apply` a delivered enquiry SHALL be deleted once its destination exists. The command SHALL exit 0 only when nothing is pending. `--include-intake-submissions` SHALL drain legacy `intakeSubmission` objects the same way, by their `source`.

#### Scenario: An enquiry from the support form becomes a ticket
@e2e exclude covered by HeldObjectDrainTest::testApplyDeliversAndRemoves and EnquiryDrainCommandTest::testApplyAtZeroPendingExitsZero (phpunit): with apply, the website-support enquiry is submitted with the form's fixed channel website, deleted afterwards, and reported with reference TICKET-1; the command prints 'delivered e-1 (website-support) into ticket T-1'
- **GIVEN** an open enquiry with `source: website-support`
- **WHEN** `occ pipelinq:enquiry:drain --apply` runs
- **THEN** a ticket with channel `website` exists, the enquiry is deleted, and the report names the ticket's reference

#### Scenario: An enquiry whose source has no form is reported, not guessed
@e2e exclude covered by HeldObjectDrainTest::testDryRunWritesNothing, HeldObjectDrainTest::testApplyDeliversAndRemoves and EnquiryDrainCommandTest::testDefaultRunIsReadOnlyAndReports (phpunit): the website-careers enquiry is reported unmapped and stays pending after an apply, and the command names it and exits 1 while anything is pending
- **GIVEN** an open enquiry with `source: website-careers` and no published form with that key
- **WHEN** the drain runs
- **THEN** it is reported unmapped, stays held, and the command exits 1

#### Scenario: The default run changes nothing
- **WHEN** `occ pipelinq:enquiry:drain` runs without `--apply`
- **THEN** no object is written or deleted, and the report says where each open enquiry would go

@e2e exclude an occ command with no screen. Asserted by PHPUnit (HeldObjectDrainTest, EnquiryDrainCommandTest); the drain on a real instance is owed in the live pass (decision 139)

### Requirement: The contact and partner website forms create a lead with its contact and client

The shipped `website-contact` and `website-partner` forms SHALL name `lead` as their destination and map the visitor onto the lead's submitter properties (`submitterName`, `submitterEmail`, `submitterPhone`, `submitterOrganisation`), so the lead listener matches or creates the contact by email address and the client by organisation name. The default lead pipeline SHALL be fixed on the lead when the form fixes none. The shipped `website-support` form SHALL keep creating a ticket.

#### Scenario: A contact form creates a lead with its contact
- **WHEN** a visitor submits `website-contact` with a name, an email address, an organisation and a message
- **THEN** a lead is created with status `open`, source `website-contact`, the message as description and the default lead pipeline
- **AND** the lead names the contact with that email address (matched, or created when none matches) and the client with that organisation name

#### Scenario: A support form still creates a ticket
@e2e exclude covered by tests/Unit/Service/WebForm/WebFormIntakeServiceTest.php::testSupportFormCreatesATicket (phpunit, run green locally)
- **WHEN** a visitor submits `website-support`
- **THEN** a ticket is created with the reporter fields, as before

#### Scenario: A repeated submit is the same submit
- **WHEN** a submit is sent twice with the same Idempotency-Key
- **THEN** one lead exists and the second answer is the first one's

### Requirement: Only untouched shipped forms move from a ticket to a lead

The repair step SHALL change a published `website-contact` or `website-partner` form to the lead destination only while its destination, mapping, fixed values, fallbacks and required-one-of list still equal the ticket form that shipped. A form that differs in any of them SHALL be left as it is, and a second run SHALL change nothing.

#### Scenario: A customised form is left alone
@e2e exclude covered by tests/Unit/Service/WebForm/WebFormLeadFormsTest.php::testACustomisedFormIsLeftAlone (phpunit, data set 'another fixed value' among others; run green locally)
- **WHEN** an administrator added a fixed value to `website-contact` before the upgrade
- **THEN** the repair step does not change that form
