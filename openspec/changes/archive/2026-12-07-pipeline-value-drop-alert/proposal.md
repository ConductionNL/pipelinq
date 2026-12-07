---
kind: code
depends_on: []
---

# Proposal: pipeline-value-drop-alert

Board PqAdmin (design-system `preview/screens/boards/PqAdmin.html`) draws a **Waarschuwingsdrempels** section on the Algemeen tab: "Wanneer pipelinq beheerders waarschuwt op basis van de Prometheus-metrieken", with two thresholds and a sample of the notification. `prometheus-metrics` already requires it ("Requirement: Alerting Threshold Configuration", scenarios Error rate threshold notification / Pipeline value drop alert) and its status lists "Not implemented -- alerting thresholds". The live-pipelinq-5 pixel pass (7 Dec) lists it under Open: "PqAdmin Algemeen ... Waarschuwingsdrempels ... none is built".

## What changes

1. **The drop threshold is configuration.** App-config key `alert_pipeline_drop_percent`: a whole percentage from 1 to 100; empty (the default) means no alert. Anything else is refused on save and the stored value stays.
2. **A daily check.** An hourly background job compares the open pipeline value (the summed `value` of the open leads, the figure the `leads_value_total` gauge reports) with yesterday's, once per calendar day, and keeps today's value in `alert_pipeline_value_snapshot`. When it fell by the threshold or more, every member of the admin group gets one Nextcloud notification naming the percentage and both values, as the board's sample: "Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro)." It opens the pipeline page.
3. **Waarschuwingsdrempels on Algemeen** (board PqAdmin): a declared settings section with the field "Daling pijplijnwaarde dag op dag (%)", its hint, and "Zo leest de melding" with the sample notification, for administrators only.

## Out of scope

The board's first field, "Foutpercentage over 5 minuten (%)": pipelinq counts no requests or errors yet ("Requirement: API Latency and Request Tracking" is not implemented), so an error-rate threshold would have nothing to compare against. It follows once the request counters exist, as its own change.

## Rollback

Clear `alert_pipeline_drop_percent`; the job then reads and sends nothing.
