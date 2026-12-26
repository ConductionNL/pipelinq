## ADDED Requirements

### Requirement: An outage reported on the portal is stored as a P1

A request ticket whose `requestType` is `storing` SHALL be stored with priority `urgent`. A client SHALL NOT be able to set the priority herself.

#### Scenario: An outage reported on the portal is a P1
- GIVEN a client who may report a P1
- WHEN she submits the portal's `createRequest` with `requestType: storing`
- THEN the new client request has priority `urgent` and is scoped to her organisation

#### Scenario: Another type keeps the normal priority
- GIVEN a portal request of type `vraag` or `bug`
- WHEN it is submitted
- THEN its priority is the default the request had before this change

#### Scenario: The client cannot set priority herself
- GIVEN a portal request whose body carries `priority: urgent` and type `vraag`
- WHEN it is submitted
- THEN the priority field is dropped as before and the request keeps the default priority
