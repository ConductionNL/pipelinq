# Proposal: kvk-balie-bookings-today

## Why
Board kvk/LpTeamLead's band tile "afspraken balie vandaag" reads 9 (3 of them inschrijvingen). launchpad#3040 counts
Pipelinq `appointmentBooking`s that start today with status confirmed, pending-deposit or completed; the kvk example
set has no bookings, so the tile reads 0. Board kvk/LpStart gives Sanne Verhoeven one counter appointment: Fenna
Roelofs at 11:00 at balie 2, inschrijving eenmanszaak.

## What
Configuration only, in `lib/Settings/example-sets/kvk.json`: three counters (Balie 1-3, KVK-kantoor Utrecht), three
counter services (inschrijving, wijziging, uitschrijving) and nine bookings today with day offsets, three of them
inschrijvingen. Sanne has exactly one (Fenna, 11:00, balie 2); the others are Yusuf Demir's and Lotte de Graaf's. No
code changes.
