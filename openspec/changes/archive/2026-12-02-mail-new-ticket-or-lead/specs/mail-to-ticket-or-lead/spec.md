# mail-to-ticket-or-lead Specification (delta)

## Purpose

A mail in Nextcloud Mail becomes a ticket or a lead in pipelinq from OpenRegister's
Mail panel, with the mail and its attachments kept on the new record, in the same
way dossiq turns a mail into a case.

## ADDED Requirements

### Requirement: The Mail panel offers a ticket and a lead (REQ-MTL-001)

The ticket schema SHALL list `mail` among its linked types and SHALL carry a
`mailObjectTemplate` that makes a request ticket with channel `email`, the mail's
subject as title and the start of the mail as description. The lead schema SHALL
keep its `mailObjectTemplate`. OpenRegister's Mail panel SHALL then offer both
"New Ticket from this mail" and "New Lead from this mail", and SHALL let a mail be
connected to an existing ticket or lead.

#### Scenario: Both buttons show on a mail
- **GIVEN** pipelinq and Nextcloud Mail are installed and a mail is open in Mail
- **WHEN** the person opens OpenRegister's panel on the mail
- **THEN** the panel MUST show "New Ticket from this mail" and "New Lead from this mail"

### Requirement: pipelinq's own dialog opens from the mail (REQ-MTL-002)

pipelinq SHALL offer its own create dialog for the ticket and the lead to the
Mail panel through `window.OCA.OpenRegister.mailCreateDialogs`, loaded on Mail's
page only for a signed-in user. The dialog SHALL open with the mail's values
filled in. When the sender's address belongs to a pipelinq contact the dialog
SHALL pick that contact and its client. A lead SHALL be put in the default sales
pipeline. The person SHALL be able to change every filled-in value before saving.

#### Scenario: A ticket from a known sender
- **GIVEN** a mail from anna@bakkerij-korenschoof.nl with subject "Vraag over mijn factuur", and Anna is a pipelinq contact of client Bakkerij de Korenschoof
- **WHEN** the person presses "New Ticket from this mail" and saves the dialog
- **THEN** a request ticket "Vraag over mijn factuur" with channel email MUST exist for contact Anna and client Bakkerij de Korenschoof
- **AND** the panel MUST list the ticket as connected to the mail

#### Scenario: A lead from a mail
- **GIVEN** a mail with subject "Offerte 40 taarten"
- **WHEN** the person presses "New Lead from this mail" and saves the dialog
- **THEN** an open lead "Offerte 40 taarten" with source email MUST exist in the default sales pipeline

#### Scenario: The dialog is closed without saving
- **WHEN** the person closes the dialog without saving
- **THEN** no ticket or lead MUST be created and nothing MUST be connected

### Requirement: The new record keeps the mail and its attachments (REQ-MTL-003)

When the dialog opened from a mail creates a ticket or a lead, pipelinq SHALL file
that mail on it before handing it back to the panel: the message as an `.eml` file
named after its subject (`mail-<id>.eml` without subject) and every attachment
under its own file name, through OpenRegister's file upload for the object.
pipelinq SHALL read the mail through Nextcloud Mail's own API as the signed-in
user. When filing fails the record SHALL stay, the panel SHALL still connect the
mail, and the person SHALL be told the mail could not be saved on it.

#### Scenario: The mail and its attachment land on the ticket
- **GIVEN** a mail with subject "Vraag over mijn factuur" and attachment `factuur-2026-114.pdf`
- **WHEN** a ticket is created from it in pipelinq's dialog
- **THEN** the ticket's files MUST hold `Vraag over mijn factuur.eml` and `factuur-2026-114.pdf`

#### Scenario: Filing fails
- **GIVEN** the upload of the mail's files is refused
- **WHEN** a ticket is created from the mail
- **THEN** the ticket MUST stay created and connected to the mail
- **AND** the person MUST be told that the mail could not be saved on the ticket
