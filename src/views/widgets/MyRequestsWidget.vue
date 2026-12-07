<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<template>
	<CnDataTable
		:rows="items"
		:columns="columns"
		:loading="loading"
		hideHeader
		borderless
		:emptyText="t('pipelinq', 'No open requests in your name')"
		@rowClick="onShow">
		<template #footer>
			<a class="cn-data-table__view-all" :href="listUrl">
				{{ t('pipelinq', 'All requests in my name') }} →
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
import { readWorklist, requestDueText, WIDGET_ROWS } from './worklistWidget.js'

/**
 * "My requests" on the Nextcloud Dashboard (board PqDashboardWidgets): the
 * open requests the signed-in user handles, by deadline, read from My work's
 * own source. A row names the request, its number and client, and how its
 * deadline stands; a request converted to a case says it lives in dossiq.
 */
export default {
	name: 'MyRequestsWidget',
	components: {
		CnDataTable,
	},

	mixins: [listWidgetMixin],

	data() {
		return {
			requests: [],
			listUrl: generateUrl('/apps/pipelinq/my-work'),
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		items() {
			return this.requests.map((item) => {
				const record = item.record || {}
				const converted = toText(record.caseReference) !== ''
				const parts = converted
					? [toText(record.reference), this.t('pipelinq', 'converted to a case'), this.t('pipelinq', 'in dossiq')]
					: [toText(record.reference), toText(item.clientName), requestDueText(item.dueAt)]
				return {
					id: item.id,
					mainText: toText(item.title) || this.t('pipelinq', 'Untitled request'),
					subText: parts.filter(Boolean).join(' · '),
				}
			})
		},
	},

	methods: {
		/**
		 * Open the clicked request.
		 *
		 * @param {object} item The clicked row.
		 * @param {MouseEvent} [event] The row click.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		onShow(item, event) {
			navigateTo(generateUrl('/apps/pipelinq/tickets/' + item.id), event)
		},

		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		async fetchData() {
			this.loading = true
			try {
				const items = await readWorklist('tickets')
				this.requests = items.filter((item) => item.kind === 'request').slice(0, WIDGET_ROWS)
			} catch (err) {
				console.error('MyRequestsWidget fetch error:', err)
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
