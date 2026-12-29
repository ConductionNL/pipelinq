## ADDED Requirements

### Requirement: A contact linked to a portal account keeps its portal subject reference

Pipelinq MUST write `portalSubject` on a contact when portaliq reports that a portal account was
linked to it, and MUST clear it when portaliq reports the link removed. A subject reference MUST
never be held by two contacts.

#### Scenario: Linking a portal account stores its subject on the contact

- GIVEN a contact with no `portalSubject`
- WHEN portaliq reports subject `sub-1` linked to that contact
- THEN the contact's `portalSubject` MUST be `sub-1`

#### Scenario: Unlinking clears the subject

- GIVEN a contact whose `portalSubject` is `sub-1`
- WHEN portaliq reports `sub-1` unlinked from that contact
- THEN the contact's `portalSubject` MUST be empty

#### Scenario: A subject another contact holds is not written twice

- GIVEN contact A holds `portalSubject` `sub-1`
- WHEN portaliq reports `sub-1` linked to contact B
- THEN contact B MUST NOT be changed
- AND a warning MUST be logged
