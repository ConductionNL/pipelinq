# request-management Delta: edit-ticket-selects-in-words

**Scope**: Edit ticket (board PqEditTicket) picks the category, the required skill and the stage by their words.

## ADDED Requirements

### Requirement: Edit ticket picks category and required skill by their words (REQ-ETS-001)

The Edit ticket form MUST offer the category as a select of the tenant's active ticket categories by name, storing the category's key, and MUST offer the required skill as a select of the active skills by title. A stored value the list does not name MUST stay selectable, so saving never drops it. While the tenant keeps no ticket categories, the category MUST stay a free-text field.

#### Scenario: Agent changes a ticket's category by name

- **GIVEN** the tenant keeps the ticket category "Vergunningen" (key `vergunningen`)
- **WHEN** an agent opens Edit ticket and picks "Vergunningen" under Categorie
- **THEN** the ticket stores category `vergunningen`

#### Scenario: Agent picks the required skill

- **GIVEN** the active skill "Evenementen en vergunningen"
- **WHEN** an agent opens Edit ticket
- **THEN** Required skill offers "Evenementen en vergunningen"

### Requirement: Edit ticket picks the stage from the chosen pipeline (REQ-ETS-002)

The Edit ticket form MUST offer Fase (`stage`) as a select of the stages of the pipeline the form has chosen, by name and in the pipeline's order, storing the stage's name and writing its order to `stageOrder`. When the form picks another pipeline, the list MUST follow it. A stored stage the pipeline does not name MUST stay selectable. Without a pipeline, or with one that has no stages, Fase MUST stay a free-text field.

#### Scenario: Agent moves a ticket to another stage of its pipeline

- **GIVEN** a ticket in pipeline "Vergunningen" whose stages are Nieuw (1), In behandeling (2) and Afgerond (3)
- **WHEN** an agent opens Edit ticket and picks "In behandeling" under Fase
- **THEN** the ticket stores stage `In behandeling` and stageOrder `2`

#### Scenario: The stage list follows the chosen pipeline

- **GIVEN** an agent on Edit ticket
- **WHEN** the agent picks another pipeline
- **THEN** Fase offers that pipeline's stages
