# marketing-ui

## ADDED Requirements

### Requirement: The segment form is declared in the manifest

The Segments page SHALL open a segment form declared in the app manifest,
not an app-owned dialog component. The form's `rules` field SHALL be nc-vue's
condition-group field over pipelinq's fields and operators, and the form SHALL
save through `POST /api/segments` and `PATCH /api/segments/{id}`, so the rule
tree is validated and the privilege is checked exactly as before.

#### Scenario: A segment is created through the declared form

- **GIVEN** a privileged marketer on the Segments page
- **WHEN** the marketer clicks New segment, names it, builds "Place equals Zuiddrecht" and a group, and clicks Create segment
- **THEN** one `POST /api/segments` stores the tree, inner group included
- **AND** no pipelinq-owned dialog component is mounted

#### Scenario: A refused tree shows its reason on the rules field

- **GIVEN** the form open with a tree the endpoint refuses
- **WHEN** the marketer saves
- **THEN** the endpoint's message shows on the rules field and nothing is stored
