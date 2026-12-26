## Tasks

- [x] Ship `website-contact` and `website-partner` with the lead destination and submitter mapping
- [x] Add `submitterPhone` to the lead and keep it on a contact made from the lead
- [x] Fix the default lead pipeline at submit time (`LeadFormWrites`)
- [x] Repair step `MoveWebsiteFormsToLeads`, only for untouched shipped forms
- [x] Unit tests: pipeline, customised forms, repeat run, shipped seed contract
- [x] Live NC35 submit of each form (contact, partner, support): contact and partner create a lead with pipeline, contact (phone kept) and client; a second visitor with the same email reuses them; a replayed Idempotency-Key answers the first lead; support creates a ticket
- [ ] Beta release (coordinator). Left open on purpose: the release is the coordinator's, and the code, tests and seed forms were already on main when the change was archived (26 Dec 2026).
