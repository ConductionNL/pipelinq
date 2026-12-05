# kvk-example-set Specification

## Purpose
The `kvk` example set: the KvK demo's clients, contact persons and contact moments, which Pipelinq shares with Dossiq's `kvk` set so each app lists the other's work for the same company or person.

## Requirements

### Requirement: KvK clients share their master entity with Dossiq's parties

Every client of the `kvk` example set SHALL carry a `masterEntityRef` equal to the one Dossiq's `kvk` set gives the
same company or person, so the company page lists the party's Dossiq cases.

#### Scenario: The company page lists its cases
- **GIVEN** the `kvk` example sets of Dossiq and Pipelinq are installed
- **WHEN** an agent opens Groenwerk Van Dijk B.V. in Pipelinq
- **THEN** `GET /api/clients/{id}/cases` SHALL return the cases Groenwerk Van Dijk B.V. requested in Dossiq

### Requirement: The kvk story's call screen shows a Gesprek panel
The kvk example set's manifest delta SHALL give the ticket page, for a ticket of type `interaction`, a Gesprek section with the selects Onderwerp (`category`) and Tweede onderwerp (`disposition_subject`) over the story's request categories and the field Vraag van de ondernemer (`description`), followed by an Antwoord en afspraak section on `notes`, without changing the base manifest.

#### Scenario: The seeded call shows its subjects, question and answer
- **GIVEN** the kvk set is installed
- **WHEN** the agent opens contact moment KC-2026-2231
- **THEN** Onderwerp shows Uitschrijven en ontbinden and Tweede onderwerp shows Afscherming adres
- **AND** Vraag van de ondernemer and Antwoord en afspraak show the seeded texts

#### Scenario: A changed subject is saved at once
- **WHEN** the agent picks another Tweede onderwerp
- **THEN** only `disposition_subject` is written to the contact moment

#### Scenario: Other stories keep their panel
- **GIVEN** an install without the kvk set
- **WHEN** a contact moment opens
- **THEN** the Overview shows Contact details, Conversation notes and About this request as before

### Requirement: The kvk story's running call shows its call actions in the header
The kvk example set's manifest delta SHALL give the ticket page, for a ticket of type `interaction` with status `in_progress`, the header buttons Doorverbinden and Terugbelverzoek, and Contactmoment afronden as the primary action, without changing the base manifest's header actions.

#### Scenario: A running call shows the three actions
- **GIVEN** the kvk set is installed
- **AND** a ticket with ticketType `interaction` and status `in_progress`
- **WHEN** its page opens
- **THEN** Doorverbinden and Terugbelverzoek render as header buttons
- **AND** Contactmoment afronden renders as the primary button

#### Scenario: Afronden closes the contact moment through its lifecycle
- **WHEN** the agent clicks Contactmoment afronden
- **THEN** the ticket takes the lifecycle move `close` and its status becomes `closed`

#### Scenario: Terugbelverzoek creates a callback task for the call
- **WHEN** the agent saves the Terugbelverzoek form
- **THEN** a crmTask of type `callbackRequest` is created with the contact moment and its client

#### Scenario: Other tickets and other stories keep their header
- **GIVEN** a request ticket, or an install without the kvk set
- **WHEN** its page opens
- **THEN** none of the three call actions render

### Requirement: The kvk story's call screen shows the entrepreneur and the company
The kvk example set's manifest delta SHALL title the call screen's caller card Ondernemer and its client card Onderneming, the latter showing KVK-nummer, Vestigingsnummer, Activiteit (SBI) and Bezoekadres with an Open link to the organisation page, while every other side card stays as the base manifest declares it.

#### Scenario: The seeded call shows Onderneming
- **GIVEN** the kvk set is installed
- **WHEN** the agent opens contact moment KC-2026-2231
- **THEN** the side column shows Ondernemer and Onderneming, with KVK-nummer 90390827
- **AND** Open leads to the organisation page of Klusbedrijf Tim Bos

#### Scenario: Other stories keep their cards
- **GIVEN** an install without the kvk set
- **THEN** the call screen's side cards read Caller and Client as before

### Requirement: The kvk set books today's counter appointments in Utrecht
The kvk example set MUST hold nine appointment bookings that start on the install day at the Utrecht counters, three
of them for an inschrijving, all with day offsets. Sanne Verhoeven MUST be the assignee of exactly one: Fenna Roelofs
at 11:00 at balie 2.

#### Scenario: The team lead's band
- **GIVEN** the kvk set installed with --daily
- **WHEN** Ruud Hofstede opens the team page
- **THEN** "afspraken balie vandaag" reads 9

#### Scenario: Sanne's day
- **GIVEN** the kvk set installed
- **WHEN** Sanne's bookings for today are listed
- **THEN** there is one, Fenna Roelofs at 11:00 at balie 2

### Requirement: The kvk set gives the registratie colleague her open KCC questions
The kvk example set MUST assign three open KCC questions to Sanne Verhoeven, one of them in progress with a deadline
today, all with day offsets.

#### Scenario: Sanne's start page
- GIVEN the kvk set installed
- WHEN Sanne opens her start page
- THEN "vragen van het KCC" counts 3 and "Vandaag eerst" lists Tim Bos's question due today
