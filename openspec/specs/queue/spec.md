# queue Specification

## Purpose
The queue in the simple profile is worked from the top: rows without column heads, a tile counting the tickets still within their deadline, and Take it on and View in each row.

## Requirements

### Requirement: The queue list draws rows without column heads

In the simple profile the queue SHALL draw its rows without column heads, and SHALL keep its kind lenses above the list
card with the channel strip under them, as DqTeamQueue draws its lenses.

#### Scenario: Board PqQueue rows without column heads

@e2e exclude covered by tests/vitest/queueListCardBoard.spec.js 'keeps the lenses above the card as DqTeamQueue does, the channel strip under them' and 'draws rows without column heads' (vitest): the lenses keep their default place above the card, the channel strip is the filter strip on channel, and the table header is hidden; the Dutch lens labels are not asserted here

- **WHEN** an agent opens the queue
- **THEN** the lenses "Alle · Verzoeken · Klachten · Contactmomenten" sit above the list card, the channel strip under them
- **AND** the card holds rows without column heads

### Requirement: The queue counts the tickets within their deadline

In the simple profile the queue's third tile SHALL read "Within the deadline" with the open unassigned tickets not past
their deadline out of all open unassigned tickets, captioned "take the red ones first".

#### Scenario: Board PqQueue deadline count

- **WHEN** 14 tickets wait and 3 are past their deadline
- **THEN** the tiles read Niet toegewezen 14, Langst wachtend, Binnen de termijn "11 van 14" with "pak de rode eerst"
@e2e exclude covered by tests/vitest/queueListCardBoard.spec.js 'reads Unassigned, Longest waiting, Within the deadline' and 'counts the waiting tickets not past their deadline, out of all waiting ones' and 'has its caption in English and Dutch' (vitest): the three tiles in order, Within the deadline computed as waiting minus past slaDeadline shown 'of' all waiting, captioned 'pak de rode eerst' in Dutch

### Requirement: The queue list picks rows up in the row

In the simple profile the queue SHALL show Take it on and View in each row, View as an eye, with no row menu, and SHALL
offer no search field, no add button and no column filters.

#### Scenario: Board PqQueue pick up in the row

@e2e exclude partly covered by tests/vitest/queueRowsBoard.spec.js 'shows Take it on and View in the row, View as an eye' and 'has no search field, no add button and no column filters' (vitest): two inline row actions with View as an icon-only eye, and search, add button and column filters switched off in the built simple profile; the Dutch button texts are not asserted

- **WHEN** an agent opens the queue
- **THEN** each row ends in "In behandeling nemen" and an eye named "Bekijken"
- **AND** the list has no search field and no "Ticket toevoegen"

### Requirement: The queue has no Filter and no pager on one page

In the simple profile the queue SHALL draw no Filter button, and while its tickets fit on one page the list card SHALL
end in its note alone, without a count and without page links.

#### Scenario: Board PqQueue no Filter and no pager

@e2e exclude partly covered by tests/vitest/queueNoFilterNoPager.spec.js 'has no filter sidebar, so the toolbar draws no Filter button' and 'ends the card in its note while the queue fits on one page' (vitest): the filter sidebar is disabled, the pager is off on one page and the footer note is set; the exact note text is not asserted

- **WHEN** the agent opens Wachtrij with nine waiting tickets
- **THEN** the lenses have no Filter button beside them
- **AND** the card ends in "Oudste eerst. Een ticket verlaat de wachtrij zodra iemand het in behandeling neemt."
