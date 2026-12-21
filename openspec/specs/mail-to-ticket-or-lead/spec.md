# mail-to-ticket-or-lead Specification

## Purpose

A mail in Nextcloud Mail becomes a ticket or a lead in pipelinq from OpenRegister's
Mail panel, with the mail and its attachments kept on the new record, in the same
way dossiq turns a mail into a case.

## Requirements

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
Each offered dialog SHALL carry the schema's name in the reader's language as its
`title`, which the panel uses to title the schema's section.

#### Scenario: A ticket from a known sender
- **GIVEN** a mail from anna@bakkerij-korenschoof.nl with subject "Vraag over mijn factuur", and Anna is a pipelinq contact of client Bakkerij de Korenschoof
- **WHEN** the person presses "New Ticket from this mail" and saves the dialog
- **THEN** a request ticket "Vraag over mijn factuur" with channel email MUST exist for contact Anna and client Bakkerij de Korenschoof
- **AND** the panel MUST list the ticket as connected to the mail

#### Scenario: A lead from a mail
- **GIVEN** a mail with subject "Offerte 40 taarten"
- **WHEN** the person presses "New Lead from this mail" and saves the dialog
- **THEN** an open lead "Offerte 40 taarten" with source email MUST exist in the default sales pipeline

#### Scenario: The sections read in the reader's language
- **GIVEN** a person whose Nextcloud language has a pipelinq translation for "Ticket" and "Lead"
- **WHEN** the person opens OpenRegister's panel on a mail
- **THEN** the ticket and lead sections MUST be titled with those translations, not the schemas' stored English titles

#### Scenario: The dialog is closed without saving
- **WHEN** the person closes the dialog without saving
- **THEN** no ticket or lead MUST be created and nothing MUST be connected

### Requirement: A connected mail is filed on the ticket or lead (REQ-MTL-003)

When a mail is connected to a ticket or a lead from OpenRegister's Mail panel,
whether the panel just created that record from the mail or the person picked an
existing one, pipelinq SHALL file the mail on it: the message as an `.eml` file
named after its subject (`mail-<id>.eml` without subject) and every attachment
under its own file name, in the record's files. A name already on the record SHALL
get a number. pipelinq SHALL read the mail as the person who connected it, from
their own Mail account only. When filing fails the connection SHALL stay and the
failure SHALL be logged.

#### Scenario: The mail and its attachment land on a new ticket
@e2e exclude covered by ConnectedMailFilerTest::testFilesTheMessageAndItsAttachments (phpunit): filing the mail 'Vraag over mijn factuur' with factuur-2026-114.pdf adds 'Vraag over mijn factuur.eml' and the PDF to the object's files; renaming the .eml fails it.
- **GIVEN** a mail with subject "Vraag over mijn factuur" and attachment `factuur-2026-114.pdf`
- **WHEN** a ticket is created from it in pipelinq's dialog
- **THEN** the ticket's files MUST hold `Vraag over mijn factuur.eml` and `factuur-2026-114.pdf`

#### Scenario: A mail connected to an existing lead
- **GIVEN** an open lead "Feestzaal De Linde" and a mail with subject "Offerte 40 taarten"
- **WHEN** the person finds the lead in the panel's Lead search and picks it
- **THEN** the lead's files MUST hold `Offerte 40 taarten.eml`
- **AND** the panel MUST list the lead as connected

#### Scenario: Another person's mail is not filed
@e2e exclude covered by ConnectedMailReaderCoverageTest::testReadReturnsNullWhenMessageBelongsToAnotherAccount and ConnectedMailFilerTest::testFilesNothingItCannotRead (phpunit): a message outside the named account reads as null, and the filer files nothing for a mail it cannot read
- **GIVEN** a mail link that names a Mail account of another user
- **WHEN** it is added to a ticket
- **THEN** nothing MUST be filed

#### Scenario: Filing fails
@e2e exclude covered by MailConnectedListenerTest::testAFailureDoesNotThrow and MailConnectedListenerTest::testANotFiledMailIsLoggedWithItsReason (phpunit): the listener runs after the ticket is saved; a filer that throws (mail unreadable, store refusing) or declines is logged and never thrown, so the saved mail connection stays
- **GIVEN** Mail cannot be read or the file store refuses the file
- **WHEN** a mail is connected to a ticket
- **THEN** the ticket MUST stay connected to the mail

### Requirement: Mail's page carries no pipelinq translations (REQ-MTL-004)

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
