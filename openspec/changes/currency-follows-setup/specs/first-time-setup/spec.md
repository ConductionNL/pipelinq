## MODIFIED Requirements

### Requirement: REQ-SETUP-PIP-002 — Configured Currency Drives Reporting

pipelinq SHALL source the dashboard/report currency from the `currency` app-config value (exposed via initial-state) instead of a hard-coded literal, so commercial `stat`/`chart` widgets format amounts in the chosen currency. No money format in `src/manifest.json` or `src/manifest.d/` SHALL name a literal currency code; every page, table columns and index pages included, SHALL format amounts without a currency of their own in the configured currency.

#### Scenario: Dashboard formats amounts in the chosen currency

- **GIVEN** an admin set `currency` to a non-EUR value
- **WHEN** the commercial dashboard renders revenue/forecast widgets
- **THEN** the amounts SHALL be formatted in the configured currency

#### Scenario: Loyalty reporting follows the currency
@e2e exclude covered by tests/vitest/manifestCurrencyFromConfig.spec.js (vitest, over the merged manifest the page renders from): the loyalty reporting dashboard names `@config.currency` and no literal code, and seeding the page config with a non-EUR currency leaves no other code on any page.

- **GIVEN** an admin set `currency` to a non-EUR value
- **WHEN** the loyalty reporting dashboard renders its amounts
- **THEN** they SHALL be formatted in the configured currency, as the commercial dashboard's are

#### Scenario: Summaries on detail pages follow the currency
@e2e exclude covered by tests/vitest/manifestCurrencyFromConfig.spec.js and tests/vitest/pageAppConfig.spec.js (vitest): the client page's lead values and the POS refund, transaction, cash shift and till-audit pages name `@config.currency`, and resolveCurrencyTokens fills the configured code into table columns and index pages, which format money without the app config.

- **GIVEN** the same setting
- **WHEN** a client page shows its open and won lead value, or a POS shift and transaction page shows its amounts
- **THEN** those amounts SHALL use the configured currency
