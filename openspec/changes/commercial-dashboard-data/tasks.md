# Tasks

- [x] WinChanceWeightedValue: stage chance as fallback for a missing score; stageChances/stageChanceOf
- [x] AnalyticsService open-pipeline forecast and RapportageService stage values pass the stage chance
- [x] lead.wonAt / lead.closedAt stamped by set-fields on win/lose, cleared on reopen (register.d lead-closed-at, lead 1.17.0)
- [x] repair step backfilling wonAt / closedAt of closed leads from stageEnteredAt (Repair\BackfillLeadCloseDates, after BackfillLeadRelations; falls back to @self.updated; never overwrites)
- [x] lead.lostReason (enum + free text), asked when a lead is marked lost: lostReason (price, competitor, timing, no_budget, no_decision, requirements, other) and lostReasonNote in register.d lead-closed-at, cleared by win and reopen (lead 1.18.0); the lose transition declares both as optional inputs and Close as lost is a transition action that opens the dialog; strings in en, nl, de, es, fr, it; the example set's lost lead carries a reason
- [x] conduction example set: won/lost and stage data for the dashboard (conduction.d/20-closed-leads.json, #5254; its lost lead carries a reason)
