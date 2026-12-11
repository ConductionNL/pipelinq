---
kind: code
depends_on: []
---

# Proposal: holiday-calendar-admin

Board PqAdmin draws a **Feestdagenkalender** section on the admin page's Algemeen tab: "Termijnen slaan deze dagen over, net als het weekend", a Nationale kalender select (Nederland, officiële feestdagen / Geen), the coming days with their kind (nationaal / eigen sluitingsdag) and Sluitingsdag toevoegen. The SLA engine already skips holidays and reads tenant closures from `sla_tenant_holiday_overrides`, but an admin can only set them by hand-editing app config, and a closure applies only to the calendar it is keyed under (live-pipelinq-5 pixel pass, Open: "PqAdmin Algemeen ... Feestdagenkalender ... none is built").

## What changes

1. **Own closing days apply to every calendar.** Entries under the key `*` in `sla_tenant_holiday_overrides` are skipped by every holiday calendar except `none` (a 24x7 policy). Entries keyed by a calendar name keep working as today.
2. **The coming days.** `GET /api/settings/holidays` (admin) lists the next twelve months of the instance's default calendar (`sla_default_holiday_calendar`) with names, and the own closing days, each marked `national` or `own`.
3. **Feestdagenkalender on Algemeen** (board PqAdmin): the Nationale kalender select writes `sla_default_holiday_calendar`; Sluitingsdag toevoegen adds a dated closing day under `*`; Verwijderen removes an own day. National days cannot be removed here.

## Rollback

Remove the `*` key from `sla_tenant_holiday_overrides`; deadlines go back to the per-calendar overrides.
