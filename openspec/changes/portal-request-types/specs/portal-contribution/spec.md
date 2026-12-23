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
