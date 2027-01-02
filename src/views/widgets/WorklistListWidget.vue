<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<template>
	<CnDataTable v-bind="tableProps" @rowClick="onShow">
		<template #footer>
			<a class="cn-data-table__view-all" :href="listUrl">{{ footerText }} →</a>
		</template>
	</CnDataTable>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { navigateTo } from './listTable.js'
import listWidgetMixin from './listWidgetMixin.js'
import { readWorklist, WIDGET_ROWS } from './worklistWidget.js'

/**
 * What the Nextcloud Dashboard widgets over My work's source share: one lens
 * of GET /api/worklist/items by deadline, at most five rows, a row that opens
 * the item and a bottom line that opens the full list. A widget that extends
 * this sets `lens`, `listPath`, `detailPath`, `emptyText` and `footerText`
 * and defines `keep(item)` and `rowOf(item)`.
 */
export default {
	name: 'WorklistListWidget',
	components: {
		CnDataTable,
	},

	mixins: [listWidgetMixin],

	data() {
		return {
			work: [],
		}
	},

	computed: {
		/**
		 * @return {string} The full list the bottom line opens.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		listUrl() {
			return generateUrl(this.listPath)
		},

		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		items() {
			return this.work.map((item) => ({ id: item.id, ...this.rowOf(item) }))
		},

		/**
		 * @return {object} The table's props.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		tableProps() {
			return {
				rows: this.items,
				columns: this.columns,
				loading: this.loading,
				hideHeader: true,
				borderless: true,
				emptyText: this.emptyText,
			}
		},
	},

	methods: {
		/**
		 * Open the clicked item.
		 *
		 * @param {object} item The clicked row.
		 * @param {MouseEvent} [event] The row click.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		onShow(item, event) {
			navigateTo(generateUrl(this.detailPath + item.id), event)
		},

		/**
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
		 */
		async fetchData() {
			this.loading = true
			try {
				const items = await readWorklist(this.lens)
				this.work = items
					.filter((item) => this.keep(item))
					.slice(0, WIDGET_ROWS)
			} catch (err) {
				console.error(this.$options.name + ' fetch error:', err)
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
