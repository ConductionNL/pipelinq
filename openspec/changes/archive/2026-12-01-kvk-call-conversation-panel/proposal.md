# The kvk story's call screen files the conversation under two subjects

## Why
Board kvk/PqContactMoment draws the running call's Gesprek panel as two subject selects in a row (Onderwerp, Tweede onderwerp), the question of the entrepreneur and the answer and agreement, followed by the quick-add chips. The live page showed Contact details and one empty Gespreksnotities field with an outcome select.

## What changes
- nextcloud-vue #2623 (merged on main) gives the generic record-notes widget `content.pickers`: selects above the text, each saving its own field on choice. Until pipelinq's lock carries a release with it, the pickers are ignored and the rest of the panel renders.
- Configuration only in pipelinq, in the kvk example set's `manifest_delta` (page `TicketDetail`, widgets keyed by id):
  - `contact-overview` sections become Gesprek (`contact-question`), Antwoord en afspraak (`contact-notes`) and Over dit verzoek (`contact-request`).
  - New `contact-question`: record-notes on `description` labelled Vraag van de ondernemer, with pickers on `category` (Onderwerp) and `disposition_subject` (Tweede onderwerp), options the story's request categories.
  - `contact-notes` keeps its field and outcome, labelled Antwoord en afspraak.
- The seeded call KC-2026-2231 carries both subjects, the question in `description` and the answer in `notes`.

Base manifest and the Zuiddrecht story unchanged.
