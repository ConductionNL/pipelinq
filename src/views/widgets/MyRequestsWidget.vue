<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  - @visual exclude Nextcloud Dashboard widget: drawn on Nextcloud's own Dashboard (OCA.Dashboard.register) only after a user picks it under Customize, not on a pipelinq page, so the app's visual suite has no route to it; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js covers its rows, figures and links
-->
<script>
import WorklistListWidget from './WorklistListWidget.vue'
import { toText } from '../../utils/widgetText.js'
import { requestDueText } from './worklistWidget.js'

/**
 * "My requests" on the Nextcloud Dashboard (board PqDashboardWidgets): the
 * open requests the signed-in user handles, by deadline, read from My work's
 * own source. A row names the request, its number and client, and how its
 * deadline stands; a request converted to a case says it lives in dossiq.
 */
export default {
	name: 'MyRequestsWidget',
	extends: WorklistListWidget,

	data() {
		return {
			lens: 'tickets',
			listPath: '/apps/pipelinq/my-work',
			detailPath: '/apps/pipelinq/tickets/',
			emptyText: this.t('pipelinq', 'No open requests in your name'),
			footerText: this.t('pipelinq', 'All requests in my name'),
		}
	},

	methods: {
		/**
		 * @param {object} item A work item.
		 * @return {boolean} True for a request.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		keep(item) {
			return item.kind === 'request'
		},

		/**
		 * @param {object} item A request.
		 * @return {{mainText: string, subText: string}} Its row.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		rowOf(item) {
			const record = item.record || {}
			const parts =
				toText(record.caseReference) !== ''
					? [
							toText(record.reference),
							this.t('pipelinq', 'converted to a case'),
							this.t('pipelinq', 'in dossiq'),
						]
					: [
							toText(record.reference),
							toText(item.clientName),
							requestDueText(item.dueAt),
						]
			return {
				mainText:
					toText(item.title) || this.t('pipelinq', 'Untitled request'),

				subText: parts.filter(Boolean).join(' · '),
			}
		},
	},
}
</script>
