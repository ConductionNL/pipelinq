---
kind: code
depends_on: []
---

# Proposal: sla-policy-admin

Board PqAdmin draws an **SLA-beleid** section on the admin page's Algemeen tab, between Schattingsschalen and Feestdagenkalender: "De doelen waar het dashboard en de rapportages op meten. Per beleid een reactietijd, een oplostijd en een escalatieketen." A table (Beleid, Reactie, Oplossing, Escalatie, Bewerken), an edit that names what changes ("Je wijzigt Standaard: oplossing van 40 naar 32 werkuren.") and refuses to save without a reason ("Een reden is verplicht om het SLA-beleid te wijzigen"), and a "Geschiedenis van het beleid" list (date, who, what, reason). The SLA engine, the policy schema and the justification-gated `POST/PUT /api/sla/policies` exist, but nothing on the admin page shows or edits a policy, and the audit only goes to the server log, so no history can be shown (live-pipelinq-5 pixel pass, Open: "PqAdmin Algemeen ... SLA-beleid ... none is built").

## What changes

1. **The policy keeps its history.** `slaPolicy` gains a `history` property. Every save through `POST/PUT /api/sla/policies` appends one entry, written by the server only: when, who (user id and display name), the reason, and what changed (name, each target's duration, escalation steps added or removed). A history a client sends is ignored; the policy's `justification` keeps the latest reason, as today. The newest 50 entries are kept.
2. **SLA-beleid on Algemeen** (board PqAdmin): the active policies with their reaction time (first response, else acknowledgement), resolution time and escalation chain, in words ("4 werkuren", "teamleider bij 80%"). Bewerken opens a form for the reaction and resolution time; the form names the change before saving and Opslaan stays refused until a reason is given. Below the table, the history of every policy, newest first.

## Not in this change

The board's two goal fields "Doel first-call resolution" and "Doel gemiddelde antwoordtijd" need the dashboard and reports to read them first; they are a follow-up. Editing the escalation chain stays with the API.

## Rollback

Remove the section from the Algemeen tab; the `history` property is optional and the engine never reads it.
