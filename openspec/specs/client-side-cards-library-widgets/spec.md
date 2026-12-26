# client-side-cards-library-widgets Specification

## Purpose
How the cards in the side column of the client page are built from the shared library widgets.

## Requirements

### Requirement: The client side cards are library widgets

The client page's "Contact channels" card SHALL be the library `field-groups` widget over `emails`, `phones` and `socialProfiles`, with one Add menu in the card's title row, the plain `email` and `phone` kept in step with the primary entry, and the change written back to Nextcloud Contacts after each save. The "Relationships" card SHALL be the library `object-links` widget over the `relationship` schema from this client, writing and removing the inverse relationship with it. pipelinq SHALL register no app component for either card.

#### Scenario: A resident's channels as the board draws them
@e2e exclude covered by tests/vitest/clientSideCardsLibraryWidgets.spec.js ("draws the channels as field groups with one Add menu in the title row" and "words the rows as the board does", vitest over the client page config and the Dutch catalogue): the card is the field-groups widget over emails, phones and social profiles with one Add in the title row offering the e-mail address, phone number and social profile, and the row words are "E-mail, privé", "Telefoon, mobiel" and "Sociaal" with "Nog geen"; changing the widget, its groups or a Dutch word fails it. The library draws the rows; rendering stays a browser concern.
- **GIVEN** a client with a private e-mail address, a mobile number and no social profile
- **THEN** the card reads "E-mail, privé" beside the address, "Telefoon, mobiel" beside the number and "Sociaal" beside "Nog geen"
- **AND** its title row has one "Toevoegen" with "E-mailadres", "Telefoonnummer" and "Sociaal profiel"

#### Scenario: Adding a relationship writes both sides
@e2e exclude covered by tests/vitest/clientSideCardsLibraryWidgets.spec.js ("draws the relationships as object links from this client, the inverse kept in step", vitest over the client page config and the Dutch catalogue): the Relationships card is the object-links widget over the relationship schema, from this client, with `pair: true` so the library writes the inverse, and "Partner van" is a type whose inverse is partner; turning pairing off or changing the type fails it. That the library then writes both rows is the library's own test, not this repository's.
- **WHEN** the user adds "Partner van" to a contact person
- **THEN** a relationship from the client to the contact person and its inverse from the contact person to the client are written
