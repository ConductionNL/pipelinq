# Tasks: dashboard-widgets-on-demand

- [x] 1.1 Entries register a loader; `src/mountDashboardWidget.js` imports nothing heavy; `src/dashboardWidgetApp.js` mounts and links the stylesheet
- [x] 1.2 `AbstractPipelinqWidget::load()` adds only the widget entry and its stylesheet
- [x] 1.3 Tests (`tests/vitest/dashboardWidgetEntries.spec.js`, `tests/Unit/Dashboard/DashboardWidgetLoadTest.php`)
- [x] 2.1 Live: core Dashboard before/after on the sandbox reference stack, and a pipelinq widget renders (PR #4408 body)
