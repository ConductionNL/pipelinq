# Tasks

- [x] WinChanceWeightedValue: stage chance as fallback for a missing score; stageChances/stageChanceOf
- [x] AnalyticsService open-pipeline forecast and RapportageService stage values pass the stage chance
- [x] lead.wonAt / lead.closedAt stamped by set-fields on win/lose, cleared on reopen (register.d lead-closed-at, lead 1.17.0)
- [x] repair step backfilling wonAt / closedAt of closed leads from stageEnteredAt (Repair\BackfillLeadCloseDates, after BackfillLeadRelations; falls back to @self.updated; never overwrites)
- [ ] lead.lostReason (enum + free text), asked when a lead is marked lost
- [ ] conduction example set: won/lost and stage data for the dashboard
