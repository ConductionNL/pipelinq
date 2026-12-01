## ADDED Requirements

### Requirement: pipelinq ships its part of the frankendesk example set

pipelinq MUST ship a `frankendesk` fragment whose objects all name a schema of the pipelinq register and quote their
people and organisation from OpenRegister's cast.

#### Scenario: Stadt Freiburg is a client with four contacts

- GIVEN OpenRegister ships the `frankendesk` cast
- WHEN the set `frankendesk` is installed
- THEN pipelinq holds the client Stadt Freiburg with customer number ORG-2026-0087 owned by `ines`
- AND four contacts of that client, with Mathilde Lefèvre as main contact
- AND four inbound contact moments of that client
