# Design: Leads as a declared index page

Every function `src/views/leads/LeadList.vue` offers today, and the manifest key that takes it over. The page becomes
`type: "index"` on `/leads` with `register: pipelinq`, `schema: lead`.

| Today in LeadList.vue | Declared as |
|---|---|
| Columns with board widths, `secondary` line, badge, currency, progress, score, close date, priority, owner avatar | `config.columns`, copied as they are (labels are English source keys; the page translates them) |
| Quick-filter chips Open (default), Call first, Mine, Closes this month, Out of date, Won, Lost, with counts, 7 visible | `config.quickFilters` and `config.quickFilterMaxVisible: 7`; Call first keeps its `sort` |
| Out of date filter `@self[updated][lt]: @today-{threshold}d` | `"@today-{@config.lead_stale_threshold_days}d"`; the value comes from `LeadListConfig` in the `config` initial state |
| Opens on Call first unless the address has `_order` (`setCallFirst` on mount) | `config.defaultOrder: [{ key: qualificationScore, order: desc }, { key: "@self.updated", order: asc }]` |
| Default pipeline filter `pipeline: @config.defaultPipeline?`, pipeline chosen in the browser from up to 500 leads | `config.defaultFilters` as today; `defaultPipeline` comes from `LeadPipelineDefault::openingPipelineId()` through `LeadListConfig` |
| Overdue row accent (`rowClassFor`, `isLeadOverdue`) | `config.rowClass: [{ when: [{ field: expectedCloseDate, op: lt, value: "@today" }, { field: status, op: eq, value: open }], class: "lead-overdue" }]`; the CSS moves to the app stylesheet as an inset box-shadow. A lead on a closed stage while still `open` loses the accent; that state is not reachable through the UI (closing a stage sets won or lost) |
| Count line with pipeline value and weighted forecast | `config.countText` and `config.countValues` as today |
| Footer note naming the threshold `{days}` | `config.footerNote` with `@config.lead_stale_threshold_days` in a new translation key (en and nl), the old `{days}` key removed |
| Header buttons Download, New lead; create dialog `LeadCreateDialog` | `config.headerButtons`, `config.createModal: "LeadCreateDialog"` |
| View switch table, cards, board (link to Pipeline), map | `config.viewSwitch`, `config.viewSwitchLinks` |
| Row click and View open LeadDetail, modified click opens a new tab | `rowClickToView` with the `view` action navigating to `LeadDetail` (the library's row target handles the modified click) |
| Mass import and export dialogs | Built into the index page, on by default |
| Sidebar with metadata, `extend: [client, calculations]` | `config.sidebar`, `config.extend` |

Library prerequisites: ConductionNL/nextcloud-vue#3841 (CnAppRoot provides the `config` initial state as
`cnAppConfig`). Check on a stack whether `defaultFilters` validates in the manifest schema; if the closed config
refuses it, add it to the schema in nextcloud-vue first.

Tests to move to manifest assertions: leadScoreBadge, leadCallFirstToggle, leadWinProbabilitySurfaces,
leadListDefaultPipeline, leadListBehaviour, leadBoardLook, leadListOverdueRow, leadsBoardLine (tests/vitest).
