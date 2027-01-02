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

### Requirement: A contract caps the priority of an outage

A sales contract MAY carry `highestReportPriority`. An outage reported by a client whose running contracts all set one SHALL be stored at the lower of `urgent` and the highest cap among them; a client with no running contract, or with a running contract that sets none, keeps `urgent`.

#### Scenario: The contract caps the priority
@e2e exclude covered by tests/Unit/Service/ContractReportPriorityCapTest.php::testTheContractCapsThePriority and tests/Unit/Listener/OutagePriorityCreatingListenerTest.php::testTheClientsContractCapsTheOutagePriority (phpunit): the pre-save hook files the outage at the contract's ceiling

- GIVEN a client whose active contract says `highestReportPriority: high`
- WHEN the portal files a request of type `storing` for that client
- THEN the ticket is stored with priority `high`, not `urgent`

#### Scenario: No cap keeps urgent
@e2e exclude covered by tests/Unit/Service/ContractReportPriorityCapTest.php::testNoCapKeepsUrgent (phpunit): no cap, no running contract and no client all leave `urgent`

- GIVEN a client whose contract does not set `highestReportPriority`, or who has no active contract
- WHEN an outage is filed
- THEN the ticket is stored with `urgent`

#### Scenario: An employee sets the cap
@e2e exclude the contract detail page renders its fields from the register schema, where `highestReportPriority` is an enum labelled Low, Normal, High and Urgent and empty by default (lib/Settings/register.d/99-zzz...-sales-contract-highest-report-priority.json)

- GIVEN the contract detail page
- WHEN an employee edits the contract
- THEN `highestReportPriority` is a choice of the ticket priorities, empty by default
