# request-management Delta: edit-ticket-selects-in-words

**Scope**: Edit ticket (board PqEditTicket) picks the category and the required skill by their words.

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
