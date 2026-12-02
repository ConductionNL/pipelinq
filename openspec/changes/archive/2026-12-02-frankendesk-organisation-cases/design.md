# Design

The master entity ref is a fixed value in both sets, as in the kvk sets (6b766b00-0000-4000-8000-0000 plus the KVK
number for a company). Freiburg has no KVK number, so it gets its own range 8002 with the organisation id's number
(ORG-2026-0087). No install order is needed: the ref is a literal, and the card reads Dossiq at request time.
