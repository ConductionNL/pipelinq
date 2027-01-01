# Pages that the shared widgets already express are manifest config

The POS customer lookup settings on `/admin/pos-customer-link` were a routed
`type: "custom"` page (`PosCustomerSettings.vue`) that drew its own form in an
NcSettingsSection. The same form is the shared fields section
(CnSettingsFieldsSection): it reads GET and saves POST on
`/api/admin/pos-customer-settings` (values under `settings`), with a checkboxes
field for the search fields (at least one required), a select for the history
depth, two switches that default to on, and an action link to the till.

The page is now a `type: "settings"` page whose two sections mount the
registered sections `PosCustomerSettingsSection` and `PosTillNoteSection`. The
pos-lookup tab of the admin settings mounts the same section, still for
administrators only, so the form is declared once
(`src/views/admin/posCustomerSettingsSection.js`). `PosCustomerSettings.vue`,
its CSS and its two component specs are removed.

No behaviour of the endpoint changes. Story: ConductionNL/pipelinq#6508.
