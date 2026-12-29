## ADDED Requirements

### Requirement: A contact linked to a portal account keeps its portal subject reference

Pipelinq MUST write `portalSubject` on a contact when portaliq reports that a portal account was
linked to it, and MUST clear it when portaliq reports the link removed. A subject reference MUST
never be held by two contacts.

#### Scenario: Linking a portal account stores its subject on the contact
@e2e exclude covered by PortalSubjectLinkListenerTest::testLinkWritesTheSubjectOnTheContact (phpunit): a portaliq link event writes the subject on the contact; an event-driven rule with no screen of its own

- GIVEN a contact with no `portalSubject`
- WHEN portaliq reports subject `sub-1` linked to that contact
- THEN the contact's `portalSubject` MUST be `sub-1`

#### Scenario: Unlinking clears the subject
@e2e exclude covered by PortalSubjectLinkListenerTest::testUnlinkClearsTheSubject and testStaleUnlinkChangesNothing (phpunit): a portaliq unlink event clears the subject while the contact holds it; no screen of its own

- GIVEN a contact whose `portalSubject` is `sub-1`
- WHEN portaliq reports `sub-1` unlinked from that contact
- THEN the contact's `portalSubject` MUST be empty

#### Scenario: A subject another contact holds is not written twice
@e2e exclude covered by PortalSubjectLinkListenerTest::testLinkRefusesASubjectAnotherContactHolds (phpunit): a subject held by another contact is not written and a warning is logged; no screen of its own

- GIVEN contact A holds `portalSubject` `sub-1`
- WHEN portaliq reports `sub-1` linked to contact B
- THEN contact B MUST NOT be changed
- AND a warning MUST be logged
