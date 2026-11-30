# Proposal: dashboard-widgets-on-demand

## Why

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page, whether the user shows the widget or not. Each of pipelinq's six widgets
added the shared vendor chunk, the shared nextcloud-vue chunk and the library
stylesheet next to its own entry, and each entry imported its SFC (and with it
nextcloud-vue), Vue and pinia, so every Dashboard load of every user paid for
pipelinq's widgets. Same lever as dossiq#7480 (nextcloud-vue#2563 documents it).

## What

`load()` adds only the widget's entry (and the small widget stylesheet). Each
entry registers its widget id with a loader. Vue, pinia, the widget SFC (with
nextcloud-vue) and nextcloud-vue's stylesheet load when the Dashboard draws
the widget (`src/dashboardWidgetApp.js`).
