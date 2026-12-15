## ADDED Requirements

### Requirement: Pipelinq answers keepiq's contact search as the searching user

Pipelinq MUST answer keepiq's `LinkShareContactsRequestedEvent` with at most 20 contact persons whose data match the search text, each as `{name, email, phone?}`. It MUST read them through OpenRegister with RBAC and multitenancy applied for the signed-in user, and MUST answer no rows when keepiq asks for another user, when the register or contact schema is not configured, or when the read fails. A contact without a name or e-mail address MUST be left out, and no other contact field MAY be returned.

#### Scenario: A staff member searches for a client's contact person
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/LinkShareContactsListenerTest.php
- **GIVEN** Jules may read the contact person Fatima el Idrissi in pipelinq
- **WHEN** keepiq asks for Jules with the search text "fatima"
- **THEN** pipelinq answers Fatima's name, e-mail address and phone number, and nothing else of her record

#### Scenario: A question for someone else
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/LinkShareContactsListenerTest.php
- **GIVEN** Jules is signed in
- **WHEN** keepiq asks for another user
- **THEN** pipelinq answers no rows and reads nothing
