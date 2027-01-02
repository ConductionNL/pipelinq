## MODIFIED Requirements

### Requirement: Contact Deletion Handling [V1]

#### Scenario: UID mismatch is handled gracefully
- GIVEN a Pipelinq client has a `contactsUid` that no longer exists in any Nextcloud addressbook
- WHEN the user saves the client
- THEN a new vCard is created in a writable addressbook under a fresh UID
- AND the new UID is stored back on the client, replacing the stale one

#### Scenario: An existing card keeps its UID
- GIVEN a client whose `contactsUid` points at a card that exists
- WHEN the client is saved
- THEN the card is updated in place and `contactsUid` is unchanged

#### Scenario: A failed store-back does not block the save
- GIVEN the new card is created but storing the new UID on the client fails
- WHEN the save finishes
- THEN the save succeeds and the failure is logged with the client id
- AND the next save finds the card again and makes no second card
