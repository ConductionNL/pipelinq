# Delta: admin-settings

## MODIFIED Requirements

### Requirement: The admin page splits into tabs
The Pipelinq admin page MUST draw a tab strip with the tabs Algemeen, Koppelingen, Integraties, Kassa, Marketing en gegevens and Klantportaal, MUST mount only the open tab's sections, and MUST keep every section the page had on one of the tabs. The open tab MUST be in the address fragment (`#<id>`, ADR-004 Settings), a link written as `?tab=<id>` MUST still open that tab, and the title and the path MUST name it. Each tab MUST be drawn by its own component, and a tab's reads (such as the xWiki status check on Koppelingen) MUST start only when that tab is open.

#### Scenario: An admin opens the Kassa tab
@e2e exclude Asserted in tests/vitest/adminSettingsTabs.spec.js; the pixel check against board PqBeheerKassa covers the drawn page.
- **GIVEN** an administrator on /settings/admin/pipelinq
- **WHEN** they open the Kassa tab
- **THEN** the address MUST read `#pos`
- **AND** the page MUST show the payment providers, the tender types, the VAT rates, the till roles, the till staff and a link to the till's customer lookup
- **AND** the sections of the other tabs MUST NOT be mounted

#### Scenario: A link opens a tab
@e2e exclude Asserted in tests/vitest/adminSettingsTabs.spec.js.
- **GIVEN** the address /settings/admin/pipelinq#portal
- **WHEN** the page loads
- **THEN** the title MUST read Klantportaal and the path MUST end in Klantportaal

#### Scenario: An old tab link still opens its tab and section
@e2e tests/e2e/admin-tab-in-fragment.spec.ts
- **GIVEN** the address /settings/admin/pipelinq?tab=connections#section-cti
- **WHEN** the page loads
- **THEN** the address MUST read /settings/admin/pipelinq#connections
- **AND** the Koppelingen tab MUST be open and the page MUST scroll to the telephony section once it renders

#### Scenario: Algemeen does not check xWiki
@e2e exclude Asserted in tests/vitest/adminSettingsMounted.spec.js (a lazy shell that draws only Algemeen) and tests/vitest/adminSettingsLogic.spec.js.
- **GIVEN** an administrator on /settings/admin/pipelinq
- **WHEN** the page opens on Algemeen
- **THEN** the page MUST NOT request /apps/pipelinq/api/xwiki/status
- **AND** opening Koppelingen MUST check xWiki once and show whether it is reachable
