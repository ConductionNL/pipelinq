# sla-engine-and-escalation Delta: sla-policy-admin

**Status**: draft
**Scope**: an admin reads and edits the SLA policies and their history on the Algemeen tab (board PqAdmin, section SLA-beleid).

## ADDED Requirements

### Requirement: A policy keeps the history of its changes

Every create or update of an SLA policy through `POST /api/sla/policies` or `PUT /api/sla/policies/{id}` SHALL append one entry to the policy's `history` property: `at` (ISO 8601), `actor` (user id), `actorName` (display name), `justification` and `changes`, a list of what changed: the name (`field: name`), each target duration by its kind (`field: <kind>`, with `from` and `to`), and each escalation step added or removed (`field: escalation`, with `to` or `from` the step's notify and triggerAt). The server SHALL write the entry; a `history` or `justification` the client sends SHALL NOT be stored as such. Only the newest 50 entries SHALL be kept.

#### Scenario: An update records what changed and why
- **GIVEN** policy "Standaard" has a resolution target of `PT40H`
- **WHEN** Anouk Bakker saves it with a resolution target of `PT32H` and justification "Nieuwe servicenormen"
- **THEN** the saved policy's newest history entry MUST hold actor and display name of Anouk Bakker, the justification, and the change `{field: resolution, from: PT40H, to: PT32H}`
- **AND** the policy MUST NOT carry a `justification` property

#### Scenario: A client cannot write the history
- **WHEN** a save request carries its own `history` list
- **THEN** the saved history MUST be the previous history plus the one entry the server wrote

### Requirement: An admin keeps the SLA policies on the admin page

The admin page's Algemeen tab SHALL show an SLA-beleid section (board PqAdmin), between Schattingsschalen and Feestdagenkalender, listing the active policies with name, reaction time (the first-response target, else the acknowledgement target), resolution time and escalation chain in words: a duration under a business-hours calendar in working hours or days, otherwise in hours, days or weeks; an escalation step as who is told and at which share of the target ("teamleider bij 80%"). Bewerken SHALL open a form for the reaction and resolution time that names the change before it is saved ("Je wijzigt Standaard: oplossing van 40 naar 32 werkuren.") and SHALL NOT save without a reason ("Een reden is verplicht om het SLA-beleid te wijzigen"). The section SHALL list the history of all policies below the table, newest first, as date, who, policy and change, and the reason.

#### Scenario: The policies are listed in words
- **GIVEN** policy "Urgent" has a first-response target `PT1H` and a resolution target `PT8H` on business hours, and escalation steps team-lead at 0.5 and manager at 0.8
- **WHEN** the admin opens the Algemeen tab
- **THEN** the row MUST read Urgent, 1 werkuur, 8 werkuren, teamleider bij 50%, manager bij 80%

#### Scenario: A reason is required to save
- **GIVEN** the admin changed the resolution time of "Standaard" from 40 to 32 hours
- **WHEN** they press Opslaan without a reason
- **THEN** nothing MUST be sent and the form MUST say "Een reden is verplicht om het SLA-beleid te wijzigen"

#### Scenario: A saved change shows in the history
- **WHEN** the admin saves the change with a reason
- **THEN** the history MUST show, first, today's date, the admin's name, "Standaard: oplossing van 40 naar 32 werkuren" and the reason
