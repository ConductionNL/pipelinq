# pos-audit-record-side-card Specification

## Purpose
An opened entry in the cash register audit log shows as the side card the board draws, beside the list and as tall as its content.

## Requirements

### Requirement: An opened audit entry is the side card the board draws
The cash register audit log MUST open an entry in a 360px pane beside the list, and each section of the entry MUST be
as tall as its content.

#### Scenario: A handler opens an audit row
@e2e exclude covered by posAuditRecordSideCard.spec.js::opens the record in a 360px pane and posAuditRecordSideCard.spec.js::sizes every section of the record to its content (vitest): the audit list's split view is the 360px pane and every section of the entry sizes to its content, so the verification text is not cut off; seen failing with the pane turned to 380px. The 1440px render of the 7 Oct entry itself is left to the Playwright walk.

- **GIVEN** the cash register audit log at 1440px
- **WHEN** the handler opens the entry of 7 Oct 09:47
- **THEN** the entry MUST show in a 360px pane beside the list
- **AND** its verification text MUST show in full
