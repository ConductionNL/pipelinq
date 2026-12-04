# Proposal: dashboard-widgets-translations-on-demand

## Why

`Util::addScript()` adds the app's translation catalogue with every script it
adds, unless the file name holds "l10n". The six widget registrars are added on
every Nextcloud Dashboard, drawn or not, so every Dashboard of every reader
whose language is not English loaded pipelinq's whole catalogue for them
(`l10n/nl.js`, 0.94 MB), which the registrars do not use. Measured on the
sandbox reference stack (Dutch reader, no pipelinq widget on the layout, with
dossiq's catalogue the same way): the core Dashboard took 674 ms pooled,
637 ms with both catalogues left out.

## What

Each registrar is written and added as `pipelinq-<entry>-l10nOnDemand.js`
(`AbstractPipelinqWidget::SCRIPT_SUFFIX`), so core adds no catalogue with it.
When the Dashboard draws a pipelinq widget, `registerDashboardWidget` loads the
catalogue in the page's language (`apps/pipelinq/l10n/<lang>.js`, next to the
entry script, with its cache key and CSP nonce) together with the widget app
and component, and mounts when all are in. A catalogue the page already holds
is not asked again; one that does not load leaves the widget in English.
