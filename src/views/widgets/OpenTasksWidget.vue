<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  - @visual exclude Nextcloud Dashboard widget: drawn on Nextcloud's own Dashboard (OCA.Dashboard.register) only after a user picks it under Customize, not on a pipelinq page, so the app's visual suite has no route to it; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js covers its rows, figures and links
-->
<script>
import WorklistListWidget from './WorklistListWidget.vue'
import { toText } from '../../utils/widgetText.js'
import { taskDueText } from './worklistWidget.js'

/**
 * "Open tasks" on the Nextcloud Dashboard (board PqDashboardWidgets): the
 * signed-in user's open tasks that have a deadline, overdue at the top, read
 * from My work's own source. Tasks without a deadline are not listed.
 */
export default {
	name: 'OpenTasksWidget',
	extends: WorklistListWidget,

	data() {
		return {
			lens: 'tasks',
			listPath: '/apps/pipelinq/tasks',
			detailPath: '/apps/pipelinq/tasks/',
			emptyText: this.t('pipelinq', 'No open tasks with a deadline'),
			footerText: this.t('pipelinq', 'All my tasks'),
		}
	},

	methods: {
		/**
		 * @param {object} item A task.
		 * @return {boolean} True when it has a deadline.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		keep(item) {
			return toText(item.dueAt) !== ''
		},

		/**
		 * @param {object} item A task.
		 * @return {{mainText: string, subText: string}} Its row.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		rowOf(item) {
			return {
				mainText: toText(item.title) || this.t('pipelinq', 'Untitled task'),
				subText: taskDueText(item.dueAt),
			}
		},
	},
}
</script>
