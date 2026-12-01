## ADDED Requirements

### Requirement: The kvk story's call screen shows a Gesprek panel
The kvk example set's manifest delta SHALL give the ticket page, for a ticket of type `interaction`, a Gesprek section with the selects Onderwerp (`category`) and Tweede onderwerp (`disposition_subject`) over the story's request categories and the field Vraag van de ondernemer (`description`), followed by an Antwoord en afspraak section on `notes`, without changing the base manifest.

#### Scenario: The seeded call shows its subjects, question and answer
- GIVEN the kvk set is installed
- WHEN the agent opens contact moment KC-2026-2231
- THEN Onderwerp shows Uitschrijven en ontbinden and Tweede onderwerp shows Afscherming adres
- AND Vraag van de ondernemer and Antwoord en afspraak show the seeded texts

#### Scenario: A changed subject is saved at once
- WHEN the agent picks another Tweede onderwerp
- THEN only `disposition_subject` is written to the contact moment

#### Scenario: Other stories keep their panel
- GIVEN an install without the kvk set
- WHEN a contact moment opens
- THEN the Overview shows Contact details, Conversation notes and About this request as before
