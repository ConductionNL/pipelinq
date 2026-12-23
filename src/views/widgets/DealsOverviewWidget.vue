<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<template>
	<LeadListTable
		:rows="items"
		:loading="loading"
		:emptyText="t('pipelinq', 'No leads found')" />
</template>

<script>
import LeadListTable from './LeadListTable.vue'
import { formatMoney } from '../../services/localeUtils.js'
import { fetchRegisteredObjects } from '../../services/objectFetch.js'
import { toText } from '../../utils/widgetText.js'
import listWidgetMixin from './listWidgetMixin.js'

export default {
	name: 'DealsOverviewWidget',
	components: {
		LeadListTable,
	},

	mixins: [listWidgetMixin],

	data() {
		return {
			leads: [],
			clients: [],
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-28
		 */
		clientMap() {
			const map = {}
			for (const c of this.clients) {
				map[c.id] = c
			}
			return map
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-31
		 */
		items() {
			return this.leads.map((lead) => {
				const client =
					this.clientMap[lead.client] || this.clientMap[lead.clientId]
				const clientName = client
					? toText(client.name) || toText(client.title)
					: ''
				const value = lead.value
					? formatMoney(lead.value, lead.currency || undefined)
					: ''
				const subParts = [clientName, value, toText(lead.stage)].filter(
					Boolean,
				)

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
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-29
		 */
		async fetchData() {
			await this.loadWidget('DealsOverviewWidget', async (config) => {
				if (config.lead) {
					this.leads = await fetchRegisteredObjects(config, {
						type: 'lead',
						params: {
							_limit: 20,
							_order: 'created_at:desc',
						},
					})
				}
				if (config.client) {
					this.clients = await fetchRegisteredObjects(config, {
						type: 'client',
						params: {
							_limit: 500,
						},
					})
				}
			})
		},
	},
}
</script>
