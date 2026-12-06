# mail-to-ticket-or-lead Specification (delta)

## MODIFIED Requirements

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
- **GIVEN** a mail with subject "Vraag over mijn factuur" and attachment `factuur-2026-114.pdf`
- **WHEN** a ticket is created from it in pipelinq's dialog
- **THEN** the ticket's files MUST hold `Vraag over mijn factuur.eml` and `factuur-2026-114.pdf`

#### Scenario: A mail connected to an existing lead
- **GIVEN** an open lead "Feestzaal De Linde" and a mail with subject "Offerte 40 taarten"
- **WHEN** the person finds the lead in the panel's Lead search and picks it
- **THEN** the lead's files MUST hold `Offerte 40 taarten.eml`
- **AND** the panel MUST list the lead as connected

#### Scenario: Another person's mail is not filed
- **GIVEN** a mail link that names a Mail account of another user
- **WHEN** it is added to a ticket
- **THEN** nothing MUST be filed

#### Scenario: Filing fails
- **GIVEN** Mail cannot be read or the file store refuses the file
- **WHEN** a mail is connected to a ticket
- **THEN** the ticket MUST stay connected to the mail
