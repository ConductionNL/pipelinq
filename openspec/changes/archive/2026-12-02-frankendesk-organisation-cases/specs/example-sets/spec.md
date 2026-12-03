# Example sets

## ADDED Requirements

### Requirement: The La Frankendesk organisation page lists the organisation's cases
The frankendesk example set SHALL give client Stadt Freiburg the master entity ref Dossiq's frankendesk set gives the
same organisation, so the organisation page's Zaken card lists its cases.

#### Scenario: Inês opens Stadt Freiburg
- GIVEN Dossiq's and Pipelinq's frankendesk example sets are installed
- WHEN Inês opens the organisation page of Stadt Freiburg
- THEN the Zaken card lists 2026-0412, 2026-0401 and 2026-0420
