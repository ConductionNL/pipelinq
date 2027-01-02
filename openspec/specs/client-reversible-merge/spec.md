# client-reversible-merge Specification

## Purpose
Two client or contact records can be merged through OpenRegister's merge engine
and the merge can be undone within thirty days, with every moved reference
returned. From pipelinq matrix row `clients-unmerge`.

## Requirements

### Requirement: Clients and contacts merge through OpenRegister's reversible merge (REQ-CRM-001)

The `client` and `contact` schemas SHALL declare `x-openregister-merge` with a
reversal window of thirty days. OpenRegister's steward surface SHALL offer
the merge and its preview. ClientDetail and ContactDetail SHALL show one line on a
merged-away record: "Samengevoegd met <name> (<number>) op <date>", with a link to
the surviving record. A merged-away record SHALL be read-only in pipelinq.

#### Scenario: An account manager merges a duplicate client
@e2e exclude covered in part by ClientMergeReferenceListenerTest::testAMergeMovesTheReferencesAndListsThem (phpunit): on a merge the survivor takes the merged-away client's lead, ticket and contact references, another client's lead stays put, and the moved rows are listed on the merged-away record. Not covered: the merge and its preview in OpenRegister's steward surface, and the "Samengevoegd met" line on the merged-away record, which need OpenRegister and a rendered ClientDetail.

- GIVEN two clients, Gemeente Utrecht and Gem. Utrecht, the second with one open lead
- WHEN the account manager merges Gem. Utrecht into Gemeente Utrecht in OpenRegister and confirms the preview
- THEN Gemeente Utrecht lists the open lead
- AND opening Gem. Utrecht in pipelinq shows the line "Samengevoegd met Gemeente Utrecht" and "Open het samengevoegde record"

### Requirement: Moved references return when a merge is undone (REQ-CRM-002)

On a merge the system SHALL move every pipelinq reference from the merged-away
record to the surviving record and SHALL record which rows it moved. On a
reversal it SHALL return exactly those rows. A row changed by hand after the
merge SHALL NOT be moved back and SHALL be listed in the reversal result.

#### Scenario: An account manager undoes a wrong merge the next week
@e2e exclude covered in part by ClientMergeReferenceListenerTest::testAReversalReturnsTheRowsAndSkipsOneChangedSince (phpunit): on a reversal the listed ticket, lead and contact rows go back to the merged-away client, its list is cleared and its card is unmarked; leaving a row on the survivor fails it. Not covered: pressing Undo in the Merges section and OpenRegister making the merged-away client active again, which need a running OpenRegister.

- GIVEN last week's merge of Bakker BV into Bakker Installatietechniek, which moved two tickets
- WHEN the account manager opens the Merges section of Bakker Installatietechniek and presses Undo
- THEN Bakker BV exists again as an active client
- AND its two tickets show Bakker BV as their client

#### Scenario: A reference edited after the merge stays put
@e2e exclude covered by PartyReferenceMoverCallsTest::testAReversalLeavesARowEditedByHand (phpunit): on a reversal a row that was pointed at another party after the merge is not patched and is listed under `skipped` (not moved back), while the untouched row is returned to the merged-away record; restoring every row without checking where it points fails it.

- GIVEN a merge that moved a lead, after which a colleague moved that lead to a third client
- WHEN the merge is undone
- THEN the lead stays with the third client
- AND the reversal result lists it as not moved back

### Requirement: A merge older than the window is final (REQ-CRM-003)

After the reversal window the Merges section SHALL show the date the merge
became final and SHALL NOT offer Undo.

#### Scenario: A merge from two months ago

@e2e exclude covered by tests/vitest/recordMergesSection.spec.js 'shows the date a merge from two months ago became final and no Undo' (vitest): a merge from sixty days back reads 'Final since <date>' and has no Undo
- GIVEN a merge executed sixty days ago
- WHEN an account manager opens the survivor's Merges section
- THEN the merge shows the date it became final and no Undo action
