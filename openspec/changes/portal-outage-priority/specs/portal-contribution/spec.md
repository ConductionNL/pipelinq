## ADDED Requirements

### Requirement: An outage reported on the portal is stored as a P1

A request ticket whose `requestType` is `storing` SHALL be stored with priority `urgent`. A client SHALL NOT be able to set the priority herself.

#### Scenario: An outage reported on the portal is a P1
@e2e exclude covered by tests/Unit/Listener/OutagePriorityCreatingListenerTest.php::testOutageRequestBecomesUrgent (phpunit): the pre-save hook stamps `urgent` on a new request of type `storing`; the organisation scope is the existing createRequest behaviour

- GIVEN a client who may report a P1
- WHEN she submits the portal's `createRequest` with `requestType: storing`
- THEN the new client request has priority `urgent` and is scoped to her organisation

#### Scenario: Another type keeps the normal priority
@e2e exclude covered by tests/Unit/Listener/OutagePriorityCreatingListenerTest.php::testOtherTypesKeepTheirPriority (phpunit): no other request type is given a priority by the hook

- GIVEN a portal request of type `vraag` or `bug`
- WHEN it is submitted
- THEN its priority is the default the request had before this change

#### Scenario: The client cannot set priority herself
@e2e exclude covered by tests/Unit/Listener/OutagePriorityCreatingListenerTest.php::testAClientCannotRaiseHerOwnPriority (phpunit): `priority` is not among the portal intake fields and the hook adds none to a `vraag`

- GIVEN a portal request whose body carries `priority: urgent` and type `vraag`
- WHEN it is submitted
- THEN the priority field is dropped as before and the request keeps the default priority
