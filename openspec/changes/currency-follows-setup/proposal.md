# Every money amount follows the setup currency

The setup wizard asks for a reporting currency, and the commercial and operational dashboards already format their amounts in it. Nine places still named `EUR` literally: the loyalty reporting dashboard, the open and won lead value on the client page, and the POS refund, transaction, cash shift and till-audit pages. An instance that chose another currency saw those amounts in euros next to its own currency. Story: ConductionNL/pipelinq#5770.

## What changes

- The nine literal `EUR` codes in `src/manifest.json` and `src/manifest.d/70-loyalty-program.json` become `@config.currency`.
- Dashboard and detail widgets resolve that token themselves. A table cell (an object-list column, an index page column) formats money without the app config and so fell back to EUR, so `seedPageAppConfig` now fills the configured code into every page before render (`resolveCurrencyTokens` in `src/utils/pageAppConfig.js`). Without a valid code the token stays and the library's own EUR fallback applies.
- The POS amounts follow the setting too: a till counts in the instance's own currency, so no POS amount needs to stay in euros.

## Out of scope

Records that carry their own currency (a lead or a contract with a `currency` field) keep showing it; this change is about amounts that have none.
