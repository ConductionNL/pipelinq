# contact-relationship-mapping Delta: relationship-types-admin

**Status**: draft
**Scope**: the relationship types become configuration an admin edits on the Algemeen tab (board PqAdmin, section Relatietypen).

## MODIFIED Requirements

### Requirement: Relationship types [V1]
The system MUST provide configurable relationship types with defined inverse labels, organized by category. The types SHALL be stored as one app-config value `relationship_types` (a JSON list; each type has `value`, `label`, `inverse`, `category`, `symmetric` and the party kind it accepts at each end, `from` and `to`, `naturalPerson` or `organization`). An empty value SHALL mean the shipped defaults. The contact and client relationship picker and the server's end-kind check SHALL read the same list.

#### Scenario: Default relationship types
- GIVEN the system is freshly installed
- THEN the following relationship types MUST be available by default:

| Type | Inverse | Category | Symmetric |
|------|---------|----------|-----------|
| partner | partner | Familie | yes |
| ouder | kind | Familie | no |
| kind | ouder | Familie | no |
| broer/zus | broer/zus | Familie | yes |
| werkgever | werknemer | Professioneel | no |
| werknemer | werkgever | Professioneel | no |
| collega | collega | Professioneel | yes |
| contactpersoon | organisatie | Professioneel | no |
| moederorganisatie | dochterorganisatie | Organisatie | no |
| dochterorganisatie | moederorganisatie | Organisatie | no |
| beslisser | - | CRM Rol | no |
| beinvloeder | - | CRM Rol | no |
| gatekeeper | - | CRM Rol | no |
| mentor | mentee | Professioneel | no |

#### Scenario: Custom relationship types
- GIVEN a Pipelinq admin on the Algemeen tab, section Relatietypen
- WHEN they enter a type "adviseur van", an inverse "klant van" and Tussen "Persoon en organisatie" and press Toevoegen
- THEN both the type and its inverse MUST appear in the relationship picker
- AND a relationship of that type from an organisation to a person MUST be refused by the end-kind check

#### Scenario: Edit relationship type
- GIVEN an existing relationship type "mentor/mentee"
- WHEN the admin edits the labels to "coach/coachee"
- THEN all existing relationships of this type MUST display the updated labels
- AND the type identifier in the data MUST remain unchanged (label is display-only)

#### Scenario: Delete relationship type
- GIVEN a relationship type with 0 existing relationships
- WHEN the admin deletes the type
- THEN the type and its inverse MUST be removed from the available types
- AND a type with existing relationships MUST NOT be deletable (the section says how many relationships use it)

#### Scenario: A malformed list is refused
- WHEN an admin saves a `relationship_types` value that is not a JSON list of types with a `value`
- THEN the save MUST be refused with HTTP 400 and the stored list stays as it was
