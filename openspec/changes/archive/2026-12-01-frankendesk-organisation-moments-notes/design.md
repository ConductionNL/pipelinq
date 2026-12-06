# Design

- **Generic.** The record-list feed's `pill`, `icon`, `limit`, `meta` and `headerLink` options already exist in
  nextcloud-vue; the set only configures them for this install. Notes use the generic example-set `notes` section
  (OpenRegister ExampleSetNotes), as Dossiq's frankendesk set does.
- **Channels.** `video` is new as a stored value for this set's video call; Pipelinq's ticket `channel` is a free
  string. The bundled feed's map does not list it, so an install without the set is unchanged.
- **Meta.** The board's meta line also names the medium and the contact person; the feed's templates have no
  reference resolution for `contact`, so the meta shows the date only (Decisions in the PR).
- **Dates** are offsets from the install day: -6 is 25 November when installed on 1 December, the board's "relatie
  sinds" day.
