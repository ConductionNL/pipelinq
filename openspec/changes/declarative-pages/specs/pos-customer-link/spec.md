## ADDED Requirements

### Requirement: The customer lookup settings page is manifest config (REQ-PCL-006a)

The customer lookup settings on `/admin/pos-customer-link` SHALL be a manifest page of type `settings` whose sections mount the shared fields section, and the admin settings tab SHALL mount the same section.

#### Scenario: The page is a settings page with a fields section
@e2e exclude covered by tests/vitest/posCustomerSettingsSection.spec.js: the manifest declares the page as type settings with the two registered sections, and the section reads GET and saves POST on /api/admin/pos-customer-settings

- **GIVEN** the page `PosCustomerSettings` on `/admin/pos-customer-link`
- **WHEN** it loads
- **THEN** the manifest declares it as a settings page (CnSettingsPage) with a fields section: the search fields, the history depth select and two switches
- **AND** `PosCustomerSettings.vue` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable with the same rights check
@e2e exclude covered by tests/vitest/posCustomerSettingsSection.spec.js and tests/vitest/adminSettingsTabs.spec.js: the pos-lookup admin tab mounts the same section only for an administrator, the till note keeps its link, and the endpoint keeps its admin check

- **GIVEN** any function the old page offered: the search fields with at least one required, the history depth, the consent sync, the on-account invariant and the link to the till
- **WHEN** the new page is live
- **THEN** each is still reachable from the page, and the pos-lookup admin tab shows the same form to administrators only
