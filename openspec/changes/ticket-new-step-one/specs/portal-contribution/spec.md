## MODIFIED Requirements

### Requirement: The environment and app of a request come from the client's own environments
The client `createRequest` action SHALL declare `optionsFrom` on stackiq `clientEnvironments` for `environment`
(value `id`, label `host`) and for `affectedApp` (the `apps` list of the environment chosen in `environment`,
value and label `name`), each with Anders and N.v.t. as extra options after the client's own. The ticket's
`environment` SHALL hold a stackiq object id or `anders` or `nvt`, and pipelinq SHALL read no environment for
those two. The static app list SHALL stay declared as the fallback.

#### Scenario: The environment is one of the client's own, or Anders or N.v.t.
@e2e exclude covered by PortalRequestTypesTest::testTheEnvironmentComesFromTheClientsEnvironments (phpunit): environment declares optionsFrom on clientEnvironments with extra anders and nvt
- GIVEN the client `createRequest` action
- THEN `environment` declares `optionsFrom` with app `stackiq`, collection `clientEnvironments`, value `id` and label `host`
- AND its extra options are Anders and N.v.t., in that order

#### Scenario: The app follows the chosen environment
@e2e exclude covered by PortalRequestTypesTest::testTheAppFollowsTheChosenEnvironment (phpunit): affectedApp lists the chosen environment's apps, then anders and nvt
- GIVEN the client `createRequest` action
- THEN `affectedApp` declares `optionsFrom` with list `apps`, dependsOn `environment`, value and label `name`
- AND its extra options are Anders and N.v.t., in that order

#### Scenario: Anders or N.v.t. names no environment
@e2e exclude covered by TicketRelationsListenerTest::testAndersAndNvtNameNoEnvironment (phpunit): a ticket whose environment is anders or nvt gets no environment relation
- GIVEN a client ticket whose `environment` is `anders` or `nvt`
- WHEN it is saved
- THEN pipelinq reads no stackiq environment for it and writes no environment relation

## ADDED Requirements

### Requirement: The first step of a client request asks in the words of board PtTicketNew
The client `createRequest` action SHALL label `requestType` "Soort ticket", `environment` "Waar gebeurde het?" and
`affectedApp` "In welke app?", and SHALL declare for `description` a `labelWhen` "Wat ging er mis?" while the type is
bug or storing; for the other types it stays "Omschrijving". Each request type SHALL be offered as a card with the
board's label and a line under it.

#### Scenario: The fields ask in the board's words
@e2e exclude covered by PortalRequestTypesTest::testTheFieldsAskInTheBoardsWords (phpunit): the three labels of the first step
- GIVEN the client `createRequest` action (board conduction/PtTicketNew)
- WHEN the portal reads the field configs of `requestType`, `environment` and `affectedApp`
- THEN their labels are "Soort ticket", "Waar gebeurde het?" and "In welke app?"
- AND `description` declares `labelWhen` "Wat ging er mis?" for `requestType` in bug and storing

#### Scenario: Each type is a card with its line
@e2e exclude covered by PortalRequestTypesTest::testEachTypeIsACardWithItsLine (phpunit): the four type options carry the board's labels and descriptions
- GIVEN the client `createRequest` action (board conduction/PtTicketNew)
- WHEN the portal reads the options of `requestType`
- THEN they are "Bug melden", "Storing melden", "Vraag stellen" and "App of omgeving aanvragen"
- AND each has its line, such as "Iets werkt anders dan het hoort." under "Bug melden"
