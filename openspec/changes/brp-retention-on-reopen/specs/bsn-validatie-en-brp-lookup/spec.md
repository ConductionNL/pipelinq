## ADDED Requirements

### Requirement: Configureerbare retentie en Right-to-be-forgotten (REQ-BSN-008)

#### Scenario: Heropenen stopt de retentieklok (REQ-BSN-008-04)
- **GIVEN** een gesloten verzoek waarvan de BrpPersoon een retentiedatum heeft, geteld vanaf het sluiten
- **WHEN** het verzoek wordt heropend
- **THEN** wordt `retentionTo` van de personen van zijn lookups gewist
- **AND** sluiten van het verzoek opnieuw start de retentieperiode vanaf het nieuwe sluitmoment
