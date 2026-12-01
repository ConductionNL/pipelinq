## ADDED Requirements

### Requirement: The kvk story's call screen shows the entrepreneur and the company
The kvk example set's manifest delta SHALL title the call screen's caller card Ondernemer and its client card Onderneming, the latter showing KVK-nummer, Vestigingsnummer, Activiteit (SBI) and Bezoekadres with an Open link to the organisation page, while every other side card stays as the base manifest declares it.

#### Scenario: The seeded call shows Onderneming
- GIVEN the kvk set is installed
- WHEN the agent opens contact moment KC-2026-2231
- THEN the side column shows Ondernemer and Onderneming, with KVK-nummer 90390827
- AND Open leads to the organisation page of Klusbedrijf Tim Bos

#### Scenario: Other stories keep their cards
- GIVEN an install without the kvk set
- THEN the call screen's side cards read Caller and Client as before
