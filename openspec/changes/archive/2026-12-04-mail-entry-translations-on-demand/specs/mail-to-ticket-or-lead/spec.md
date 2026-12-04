# Delta: mail-to-ticket-or-lead

## ADDED Requirements

### Requirement: Mail's page carries no pipelinq translations

The script pipelinq adds to Mail's page SHALL be added without pipelinq's
translation catalogue. The page SHALL carry the ticket and lead section titles
in the reader's language; a New ticket or New lead dialog SHALL load the
catalogue when it opens, before it renders.

#### Scenario: A Dutch reader opens Mail

- **GIVEN** a Dutch reader
- **WHEN** Mail's page loads
- **THEN** `apps/pipelinq/l10n/nl.js` is not requested and the panel's sections carry their Dutch titles

#### Scenario: New ticket from a mail

- **WHEN** the reader presses "New Ticket from this mail"
- **THEN** `apps/pipelinq/l10n/nl.js` loads once, before the dialog renders in Dutch
