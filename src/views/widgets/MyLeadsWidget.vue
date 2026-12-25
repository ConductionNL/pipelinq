<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<template>
	<LeadListTable
		:rows="items"
		:loading="loading"
		:emptyText="t('pipelinq', 'No leads assigned to you')" />
</template>

<script>
import LeadListTable from './LeadListTable.vue'
import { formatDate, formatMoney } from '../../services/localeUtils.js'
import { fetchRegisteredObjects } from '../../services/objectFetch.js'
import { toText } from '../../utils/widgetText.js'
import listWidgetMixin from './listWidgetMixin.js'

export default {
	name: 'MyLeadsWidget',
	components: {
		LeadListTable,
	},

	mixins: [listWidgetMixin],

	data() {
		return {
			leads: [],
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-45
		 */
		items() {
			const now = new Date()
			return this.leads.map((lead) => {
				const isOverdue =
					lead.expectedCloseDate && new Date(lead.expectedCloseDate) < now
				const dueStr = lead.expectedCloseDate
					? formatDate(lead.expectedCloseDate)
					: ''
				// Stage and value, as the board's widget line ("Voorstel · € 5.312");
				// the stored priority code ("normal") is not shown.
				const subParts = [
					toText(lead.stage),
					lead.value
						? formatMoney(lead.value, lead.currency || undefined)
						: '',
					dueStr ? (isOverdue ? '⚠ ' + dueStr : dueStr) : '',
				].filter(Boolean)

				return {
					id: lead.id,
					mainText: toText(lead.title) || t('pipelinq', 'Untitled lead'),
					subText: subParts.join(' · '),
				}
			})
		},
	},

	methods: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-43
		 */
		async fetchData() {
			await this.loadWidget('MyLeadsWidget', async (config) => {
				if (config.lead && window.OC?.getCurrentUser?.()?.uid) {
					this.leads = await fetchRegisteredObjects(config, {
						type: 'lead',
						params: {
							assignee: window.OC?.getCurrentUser?.()?.uid,
							_limit: 20,
						},
					})
				}
			})
		},
	},
}
</script>
