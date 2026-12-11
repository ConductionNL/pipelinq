## ADDED Requirements

### Requirement: Example-set flows publish on install

Every flow an example set ships SHALL pass OpenRegister's flow publish gate, so installing the set writes the flow.

#### Scenario: The Zuiddrecht set installs its flows
- GIVEN a fresh install with OpenRegister main
- WHEN `occ openregister:example-set:install zuiddrecht` runs
- THEN each of the set's flows is published and no step config is refused
