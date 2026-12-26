## ADDED Requirements

### Requirement: Pipelinq answers keepiq's client list as the staff member

Pipelinq MUST answer keepiq's `ClientOrganisationsRequestedEvent` with one row `{id, name}` per client the staff member may open, read through OpenRegister with RBAC and multitenancy applied for the signed-in user, `id` being the client object's uuid. A client without an id or a name MUST be left out; no other client field MAY be returned. Rows MUST be sorted by name.

#### Scenario: Noor is offered Gemeente Zuiddrecht
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/ClientOrganisationsListenerTest.php
- **GIVEN** staff member Noor de Vries may read the client Gemeente Zuiddrecht in pipelinq
- **WHEN** keepiq asks the client organisations for Noor
- **THEN** pipelinq answers Gemeente Zuiddrecht with its uuid as `id`, and nothing else of its record

### Requirement: Pipelinq answers no rows when it cannot answer as the staff member

Pipelinq MUST answer no rows when keepiq asks for another user than the signed-in one, when the register or client schema is not configured, or when the read fails.

#### Scenario: A question for someone else
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/ClientOrganisationsListenerTest.php
- **GIVEN** Noor is signed in
- **WHEN** keepiq asks the client organisations for another user
- **THEN** pipelinq answers no rows and reads nothing
