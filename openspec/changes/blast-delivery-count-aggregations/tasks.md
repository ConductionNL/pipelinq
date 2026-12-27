# Tasks

- [x] Open an OpenSpec change that resolves the follow-up named in `openspec/specs/marketing-email-tracking/spec.md`
- [x] Declare the eight counts on the Blast schema (register fragment 97-blast-delivery-count-aggregations.json)
- [ ] Bump the register and schema version
- [ ] Point the frontend readers of `totals` (for example `src/services/abTest.js`, `src/services/blastNote.js`) at the aggregations
- [ ] Reduce `BlastService::updateBlastTotals()` to the sending outcome, reading the counts it needs, and update its callers and tests
- [ ] Decide what happens to the stored `totals` property (drop it, or keep it read-only for one release) and record the decision in design.md (decided: keep it read-only for one release)
