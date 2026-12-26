# segment-estimate-note-title Specification

## Purpose
How the audience estimate note in the segment dialog is titled.

## Requirements

### Requirement: The segment estimate note titles as a Dq dialog note

The estimate note in the segment builder SHALL title its count 14px bold on a 1.5 line height, 12px after its icon.

#### Scenario: PqSegmentBuilder
@e2e exclude covered by segmentEstimateNoteTitle.spec.js::is 14px bold on a 1.5 line, 12px after the icon (vitest): the stylesheet rule of the estimate count holds 14px, weight 700, line height 1.5 and a 12px gap after the icon, which is the computed style the board draws; seen failing with the size turned to 15px.


- **GIVEN** a segment whose rules are complete
- **THEN** "Geschat aantal leden: 412" is 14px bold on a 21px line, 12px after the people icon
