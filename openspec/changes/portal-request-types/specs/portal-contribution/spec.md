## ADDED Requirements

### Requirement: A client request names its type and the fields of that type

The client `createRequest` action SHALL let a client name the request type: `bug`, `storing`, `vraag` or `aanvraag` (App of omgeving aanvragen). It SHALL offer, besides the environment, the fields of those types: the affected app for a bug or an outage, the topic for a question and the app to install for an application. Every choice list of those fields SHALL end with Anders and N.v.t. The ticket SHALL store them as `requestType`, `affectedApp`, `topic` and `appToInstall`.

#### Scenario: The request form offers the four types
@e2e exclude covered by PortalRequestTypesTest::testTheRequestActionOffersTheFourTypes (phpunit): the client createRequest action whitelists requestType and offers bug, storing, vraag and aanvraag

- **GIVEN** a client signed in to the customer portal
- **WHEN** the portal reads pipelinq's client manifest
- **THEN** the `createRequest` action whitelists `requestType` with the options Bug, Storing, Vraag and App of omgeving aanvragen

#### Scenario: Every per-type choice list ends with Anders and N.v.t.
@e2e exclude covered by PortalRequestTypesTest::testEveryChoiceListEndsWithAndersAndNvt (phpunit): affectedApp, topic and appToInstall end with anders and nvt

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the options of `affectedApp`, `topic` and `appToInstall`
- **THEN** each list ends with Anders and N.v.t.

#### Scenario: A type's own fields show only for that type
@e2e exclude covered by PortalRequestTypesTest::testATypeFieldShowsOnlyForItsTypes (phpunit): affectedApp, topic and appToInstall carry a visibleWhen on requestType; environment and requestType carry none

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the field configs of `affectedApp`, `topic` and `appToInstall`
- **THEN** each declares `visibleWhen` `{field: requestType, op: in, value: [...]}` with the types that ask for it (`affectedApp`: bug and storing; `topic`: vraag; `appToInstall`: aanvraag)
- **AND** `environment`, which every type asks for, has no condition and always shows

#### Scenario: The type is a card group and the per-type lists are pills
@e2e exclude covered by PortalRequestTypesTest::testTheTypeIsACardGroupAndTheListsArePills (phpunit): requestType declares widget choices; environment, affectedApp, topic and appToInstall declare widget pills

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the field configs of the request type fields
- **THEN** `requestType` declares `widget: choices` (a radio card group)
- **AND** `environment`, `affectedApp`, `topic` and `appToInstall` declare `widget: pills` (choice pills), which a portal without that widget drops for its default select

#### Scenario: A bug or outage asks when and how many; an application asks the wanted start
@e2e exclude covered by PortalRequestTypesTest::testABugAsksWhenAndHowManyAndAnApplicationItsStart (phpunit): noticedAt and impactScope show for bug and storing, desiredStart for aanvraag; the impact list ends with nvt

- **GIVEN** the client `createRequest` action (board conduction/PtTicketNew)
- **WHEN** the portal reads the field configs of `noticedAt`, `impactScope` and `desiredStart`
- **THEN** `noticedAt` ("Wanneer zag je het?", input datetime) and `impactScope` ("Hoeveel mensen last?", pills: Alleen ik, Een paar collega's, Iedereen, N.v.t.) show only for bug and storing
- **AND** `desiredStart` ("Gewenste start", input date) shows only for aanvraag
- **AND** the ticket stores them as `noticedAt`, `impactScope` and `desiredStart`

#### Scenario: The request runs in three steps with attachments as files
@e2e exclude covered by PortalRequestStepsTest::testTheRequestRunsInThreeSteps, testEveryFieldSitsInOneStep and testTheAttachmentsAreAFileField (phpunit): steps Soort en details / Bijlagen / Verstuur (review); attachmentIds is a multiple file field

- **GIVEN** the client `createRequest` action (board conduction/PtTicketNew)
- **WHEN** the portal reads its `steps`
- **THEN** the form runs "Soort en details" (the type, its fields, subject and description), "Bijlagen" (the ticket's `attachmentIds` as a multiple file field of at most 20 MB per file) and a review step "Verstuur"
- **AND** every whitelisted field sits in exactly one step
- **AND** the portal uploads attachments after the ticket is made and never writes `attachmentIds` from the request body
