# Tasks

- [x] WinChanceWeightedValue: stage chance as fallback for a missing score; stageChances/stageChanceOf
- [x] AnalyticsService open-pipeline forecast and RapportageService stage values pass the stage chance
- [x] lead.wonAt / lead.closedAt stamped by set-fields on win/lose, cleared on reopen (register.d lead-closed-at, lead 1.17.0)
- [x] repair step backfilling wonAt / closedAt of closed leads from stageEnteredAt (Repair\BackfillLeadCloseDates, after BackfillLeadRelations; falls back to @self.updated; never overwrites)
- [ ] lead.lostReason (enum + free text), asked when a lead is marked lost. Schema done: lostReason (price, competitor, timing, no_budget, no_decision, requirements, other) and lostReasonNote in register.d lead-closed-at, cleared by win and reopen in the same set-fields actions (lead 1.18.0). Left: the dialog on the lose transition, its strings in all 37 locales, the example set's lost lead carrying a reason.
- [ ] conduction example set: won/lost and stage data for the dashboard
