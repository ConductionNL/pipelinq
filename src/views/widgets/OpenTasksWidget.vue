<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<template>
	<CnDataTable
		:rows="items"
		:columns="columns"
		:loading="loading"
		hideHeader
		borderless
		:emptyText="t('pipelinq', 'No open tasks with a deadline')"
		@rowClick="onShow">
		<template #footer>
			<a class="cn-data-table__view-all" :href="listUrl">
				{{ t('pipelinq', 'All my tasks') }} →
			</a>
		</template>
	</CnDataTable>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { toText } from '../../utils/widgetText.js'
import { navigateTo } from './listTable.js'
import listWidgetMixin from './listWidgetMixin.js'
import { readWorklist, taskDueText, WIDGET_ROWS } from './worklistWidget.js'

/**
 * "Open tasks" on the Nextcloud Dashboard (board PqDashboardWidgets): the
 * signed-in user's open tasks that have a deadline, overdue at the top, read
 * from My work's own source. Tasks without a deadline are not listed.
 */
export default {
	name: 'OpenTasksWidget',
	components: {
		CnDataTable,
	},

	mixins: [listWidgetMixin],

	data() {
		return {
			tasks: [],
			listUrl: generateUrl('/apps/pipelinq/tasks'),
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		items() {
			return this.tasks.map((item) => ({
				id: item.id,
				mainText: toText(item.title) || this.t('pipelinq', 'Untitled task'),
				subText: taskDueText(item.dueAt),
			}))
		},
	},

	methods: {
		/**
		 * Open the clicked task.
		 *
		 * @param {object} item The clicked row.
		 * @param {MouseEvent} [event] The row click.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		onShow(item, event) {
			navigateTo(generateUrl('/apps/pipelinq/tasks/' + item.id), event)
		},

		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		async fetchData() {
			this.loading = true
			try {
				const items = await readWorklist('tasks')
				this.tasks = items.filter((item) => toText(item.dueAt) !== '').slice(0, WIDGET_ROWS)
			} catch (err) {
				console.error('OpenTasksWidget fetch error:', err)
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
