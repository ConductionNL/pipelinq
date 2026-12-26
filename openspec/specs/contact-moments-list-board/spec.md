# contact-moments-list-board Specification

## Purpose
The contact moments list: logging a contact from the list, and how each contact moment row reads.

## Requirements

### Requirement: The contact moments list logs a contact

The tickets list opened as contact moments SHALL offer Log contact as its primary header button, opening the ticket
form for a contact moment. The requests list SHALL keep its own buttons and Actions menu.

#### Scenario: Board PqContactMoments
@e2e exclude covered by tests/vitest/contactMomentsListBoard.spec.js ("has Log contact as its primary button, a contact moment form", vitest over the list config): the contact moments preset's primary header button is the log-contact action that opens the ticket form for an interaction, labelled "Contact vastleggen" in Dutch; renaming the action fails it. Seeing the button on the rendered page stays a browser concern.

- **WHEN** an agent opens Contactmomenten
- **THEN** the primary button reads "Contact vastleggen" and opens the contact moment form

### Requirement: A contact moment row reads as the board draws it

A row SHALL show the subject with its reference beneath it, the channel with its direction in words, and when it
happened as a day and a time; subject, client and outcome SHALL wrap rather than be cut off.

#### Scenario: A phone call this morning
@e2e exclude covered by tests/vitest/contactMomentsListBoard.spec.js ("shows the subject with its reference", "reads the channel with its direction, in words" and "reads when as a day and a time", vitest over the list config): the row shows the reference under the subject, the channel as `{channel} · {direction}` with the Dutch words for telefoon and inkomend, and the time as a relative day and time; changing the channel template fails it. The relative-time rendering itself belongs to the library's formatter.

- **GIVEN** an inbound phone contact moment PQ-2026-0423 at 09:12 today
- **THEN** its row reads "PQ-2026-0423" under the subject, "Telefoon · inkomend" and "vandaag, 09.12"
