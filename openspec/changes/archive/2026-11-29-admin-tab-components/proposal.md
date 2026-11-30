# Proposal: admin-tab-components

## Why

Hydra change `admin-settings-tabs` (ADR-004 Settings, row 3 for pipelinq) asks every fleet admin page for a tab component per tab, and names pipelinq's remaining work: "move the 27 one-level sections that still sit outside a tab component under their tab". `src/views/settings/Settings.vue` drew all seven tabs inline (1,150 lines) and kept every tab's state on the root, so the root also probed xWiki on every load, even when Algemeen was the open tab and Koppelingen, where xWiki lives, was not mounted (`lazyTabs`).

## What changes

- One component per tab under `src/views/settings/tabs/`: `GeneralTab` (Algemeen), `ConnectionsTab` (Koppelingen), `IntegrationsTab` (Integraties), `PosTab` (Kassa), `MarketingTab` (Marketing en gegevens). Kassa's customer lookup and Klantportaal already are one component each (`PosCustomerSettings`, `PortalSettings`).
- Each tab owns its state and reads: the lead sources and request channels (Algemeen), the xWiki fields, status check and save (Koppelingen), the Shillinq detection (Koppelingen), the label rename address (Marketing), the integriq address and connection kinds (Integraties).
- The root keeps the shell, the tab table, the address handling, the one settings read and the re-import; it hands the configuration to the open tab (`config`, `isAdmin`, `isConfigured`) and takes back what a tab saved (`configChange`, `sectionSaved`).
- The xWiki status check runs when Koppelingen opens for an administrator, no longer on every load.
- The tabs, their ids, their sections and the drawn page stay as they are (boards PqAdmin*).

## Not in this change

- Folding `pos-lookup` into `pos` (the hydra table: "if the board agrees"): board PqPointOfSaleCustomerSearch still draws it as its own tab.
