# kvk-example-set Specification

## Purpose
The `kvk` example set: the KvK demo's clients, contact persons and contact moments, which Pipelinq shares with Dossiq's `kvk` set so each app lists the other's work for the same company or person.

## Requirements

### Requirement: KvK clients share their master entity with Dossiq's parties

Every client of the `kvk` example set SHALL carry a `masterEntityRef` equal to the one Dossiq's `kvk` set gives the
same company or person, so the company page lists the party's Dossiq cases.

#### Scenario: The company page lists its cases
- **GIVEN** the `kvk` example sets of Dossiq and Pipelinq are installed
- **WHEN** an agent opens Groenwerk Van Dijk B.V. in Pipelinq
- **THEN** `GET /api/clients/{id}/cases` SHALL return the cases Groenwerk Van Dijk B.V. requested in Dossiq
