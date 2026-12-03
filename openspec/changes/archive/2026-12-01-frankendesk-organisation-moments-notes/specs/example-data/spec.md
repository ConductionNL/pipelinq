# example-data (delta)

## ADDED Requirements

### Requirement: The frankendesk example set gives the organisation its contact moments and notes as board PqOrganisation draws them

The `frankendesk` example set MUST seed six contact moments for Stadt Freiburg, each with a contact person and a
channel the organisation page's feed maps, and two notes on the organisation. Its `manifest_delta` MUST show the newest
four moments with the channel as a pill, and MUST NOT change the page for an install without the set.

#### Scenario: Inês reads the contact moments of Stadt Freiburg

- GIVEN the `frankendesk` example set is installed
- WHEN Inês opens Stadt Freiburg
- THEN the Contactmomenten tab counts 6
- AND the overview's Contactmomenten card lists the newest four, with the pills Chat, E-mail, Gesprek and Telefoon
- AND the card has a link Alles to the Contactmomenten tab

#### Scenario: Inês reads the notes on Stadt Freiburg

- GIVEN the `frankendesk` example set is installed
- WHEN Inês opens Stadt Freiburg
- THEN the Notities card shows her note of yesterday 16:40 and Sofia Oliveira's note of day -5

#### Scenario: Another install keeps its feed

- GIVEN an install without the `frankendesk` example set
- THEN the client page's contact moments feed is as before
