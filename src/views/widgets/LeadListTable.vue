<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - LeadListTable is the headerless lead list of the deals overview and my
  - leads dashboard widgets (ADR-049 list-widget pattern): one row per shaped
  - lead `{ id, mainText, subText }`, a row click opens that lead, and the
  - footer links to all leads. The widget fetches and shapes the rows.
  -
  - @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-32
  -->
<template>
	<CnDataTable
		:rows="rows"
		:columns="columns"
		:loading="loading"
		hideHeader
		borderless
		:emptyText="emptyText"
		@rowClick="onShow">
		<template #footer>
			<a class="cn-data-table__view-all" :href="leadsUrl">
				{{ t('pipelinq', 'View all') }} →
			</a>
		</template>
	</CnDataTable>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { LIST_COLUMNS, navigateTo } from './listTable.js'

export default {
	name: 'LeadListTable',
	components: {
		CnDataTable,
	},

	props: {
		/**
		 * The shaped lead rows, `{ id, mainText, subText }`.
		 */
		rows: {
			type: Array,
			default: () => [],
		},

		/**
		 * True while the widget fetches.
		 */
		loading: {
			type: Boolean,
			default: false,
		},

		/**
		 * What the table says without rows.
		 */
		emptyText: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			columns: LIST_COLUMNS,
			leadsUrl: generateUrl('/apps/pipelinq/leads'),
		}
	},

	methods: {
		/**
		 * Navigate to the clicked lead.
		 *
		 * @param {object} item The clicked row (a shaped lead item).
		 * @param {MouseEvent} [event] The row click.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-32
		 */
		onShow(item, event) {
			navigateTo(generateUrl('/apps/pipelinq/leads/' + item.id), event)
		},
	},
}
</script>
