# Design: frankendesk-organisation-page

The delta merges by key (`mergeManifestDelta`): `pages` by id, `widgets` by id, `sideColumn` by id; plain objects
merge, other arrays replace. So the entry patches only what differs:

- `statusPill` sets `countFrom` and `countLabel` to null so the base count pill gives way to `lifecycleStage`
  (`customer` reads In onboarding, as the Onboardings menu entry already treats customers as onboarding).
- `band` (not keyed) is replaced by the merged-away and locked notices only: the board has no KPI tiles.
- `client-panels` tabs (not keyed) are replaced; every tab keeps an existing widget.
- Side cards that are objects are removed with `$op: remove`; bare string entries cannot be removed by key and stay.

Every label is the board's Dutch text, as the navigation part of the same delta does.
