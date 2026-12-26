---
status: done
---
# Link Share Contacts Specification

## Purpose

Pipelinq answers keepiq's contact search with contact persons the signed-in user may read, so a secret can be shared by link with someone who has no portal account.

## Requirements

### Requirement: Pipelinq answers keepiq's contact search as the searching user

Pipelinq MUST answer keepiq's `LinkShareContactsRequestedEvent` with at most 20 contact persons matching the search text, each as `{name, email, phone?}`, read through OpenRegister with RBAC and multitenancy applied for the signed-in user. A contact without a name or e-mail address MUST be left out; no other contact field MAY be returned.

#### Scenario: A staff member searches for a client's contact person
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/LinkShareContactsListenerTest.php
- **GIVEN** Jules may read the contact person Fatima el Idrissi in pipelinq
- **WHEN** keepiq asks for Jules with the search text "fatima"
- **THEN** pipelinq answers Fatima's name, e-mail address and phone number, and nothing else of her record

### Requirement: Pipelinq answers no rows when it cannot answer as the asker

Pipelinq MUST answer no rows when keepiq asks for another user than the signed-in one, when the register or contact schema is not configured, or when the read fails.

#### Scenario: A question for someone else
@e2e exclude event round trip without UI of its own; covered by tests/Unit/Listener/LinkShareContactsListenerTest.php
- **GIVEN** Jules is signed in
- **WHEN** keepiq asks for another user
- **THEN** pipelinq answers no rows and reads nothing
