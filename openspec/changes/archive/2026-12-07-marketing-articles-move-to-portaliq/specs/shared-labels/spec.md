## MODIFIED Requirements

### Requirement: Labels are one shared list for articles, leads and customers

Pipelinq MUST keep its labels as `itemLabel` objects in its register, each with a unique `name` (case-insensitive). The lead and client forms MUST offer that list when a user labels an item, and MUST NOT accept a value that is not on it. An item MUST store the label's name. Articles live in portaliq (marketing-articles-move-to-portaliq) and keep the tags they carried; a rename in this list does not rewrite them.

#### Scenario: A colleague labels a lead
- **GIVEN** the labels afval, duurzaam, parkeren, ondernemers and evenementen
- **WHEN** Pieter labels a lead
- **THEN** he picks from those five, and cannot type "ondernemer"
