<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
  Per-channel COMPARISON in-body section, hosted on the declarative
  type:dashboard "Channel analytics" page via a kind:'section' bodyWidget
  (pipelinq-dashboards-declarative), board PqChannelAnalysis. Per channel:
  contacts, handling time, resolved first time, SLA met and share, each with
  its change against the equally long period before (perChannel of
  GET /api/rapportage/channels). Every column sorts; a channel whose share
  moved more than 5 percentage points is highlighted.
-->
<template>
	<section class="channel-comparison">
		<h3>{{ t('pipelinq', 'Per channel, versus the period before') }}</h3>
		<NcLoadingIcon v-if="loading" :size="28" />
		<div v-else-if="channelRows.length === 0" class="channel-comparison__empty">
			{{ t('pipelinq', 'No data available for the selected period') }}
		</div>
		<table v-else class="channel-comparison__table">
			<thead>
				<tr>
					<th v-for="column in columns"
						:key="column.key"
						scope="col"
						:aria-sort="ariaSort(column.key)">
						<button type="button"
							class="channel-comparison__sort"
							:data-testid="'channel-sort-' + column.key"
							@click="sortOn(column.key)">
							{{ column.label }}
							<span v-if="sortKey === column.key" aria-hidden="true">{{ sortDescending ? '▼' : '▲' }}</span>
						</button>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in sortedRows"
					:key="row.channel"
					:class="{ 'channel-comparison__row--shifted': row.shifted }"
					:data-testid="'channel-row-' + row.channel">
					<td class="channel-comparison__name">
						<span
							class="channel-comparison__dot"
							:style="{ background: row.color }" />
						{{ row.label }}
					</td>
					<td>
						{{ row.total }}
						<span v-if="row.deltas.total" :class="deltaClass(row.deltas.total)">{{ row.deltas.total.text }}</span>
					</td>
					<td>
						{{ row.avgHandlingTime }}
						<span v-if="row.deltas.handling" :class="deltaClass(row.deltas.handling)">{{ row.deltas.handling.text }}</span>
					</td>
					<td>
						{{ row.fcrRate }}%
						<span v-if="row.deltas.fcr" :class="deltaClass(row.deltas.fcr)">{{ row.deltas.fcr.text }}</span>
					</td>
					<td :class="'channel-comparison__sla--' + row.slaStatus">
						{{ row.slaCompliance }}%
						<span v-if="row.deltas.sla" :class="deltaClass(row.deltas.sla)">{{ row.deltas.sla.text }}</span>
					</td>
					<td>{{ row.shareText }}</td>
				</tr>
			</tbody>
		</table>
		<p v-if="channelRows.length > 0" class="channel-comparison__foot">
			{{ t('pipelinq', 'Every column sorts. A channel whose share moved more than 5 percentage points is highlighted.') }}
		</p>
	</section>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'
import { channelColor, reportSectionMixin } from './reportSection.js'
import { comparisonRows, sortRows } from './channelComparison.js'

export default {
	name: 'ChannelComparisonSection',
	components: { NcLoadingIcon },
	mixins: [reportSectionMixin],

	props: {
		/** Relative period token (today / week / month), from `@workspace`.period. */
		period: { type: String, default: 'month' },
		/** Trend granularity (daily / weekly), from `@workspace`.granularity. */
		granularity: { type: String, default: 'daily' },
	},

	data() {
		return {
			loading: false,
			channelRows: [],
			sortKey: 'total',
			sortDescending: true,
		}
	},

	computed: {
		effectivePeriod() {
			return this.period || this.fromWorkspace('period', 'month')
		},

		columns() {
			return [
				{ key: 'label', label: t('pipelinq', 'Channel') },
				{ key: 'total', label: t('pipelinq', 'Contacts') },
				{ key: 'avgHandlingSeconds', label: t('pipelinq', 'Handling time') },
				{ key: 'fcrRate', label: t('pipelinq', 'Resolved first time') },
				{ key: 'slaCompliance', label: t('pipelinq', 'SLA met') },
				{ key: 'share', label: t('pipelinq', 'Share') },
			]
		},

		sortedRows() {
			return sortRows(this.channelRows, this.sortKey, this.sortDescending)
		},
	},

	methods: {
		fetchData() {
			return this.loadInto('channelRows', async () => {
				const data = await this.reportData('channels')
				return comparisonRows(data.perChannel ?? {}, {
					label: (channel) => this.channelLabel(channel),
					color: channelColor,
					shareText: (share, previous) => previous === null
						? t('pipelinq', '{share}%', { share })
						: t('pipelinq', '{share}%, was {previous}%', { share, previous }),
				})
			})
		},

		/**
		 * @param {string} channel The channel code.
		 * @return {string} Its name in the user's language.
		 */
		channelLabel(channel) {
			const labels = {
				telefoon: t('pipelinq', 'Phone'),
				email: t('pipelinq', 'Email'),
				balie: t('pipelinq', 'Front desk'),
				chat: t('pipelinq', 'Chat'),
				unknown: t('pipelinq', 'Unknown'),
			}
			return labels[channel] ?? channel
		},

		/**
		 * @param {string} key The column.
		 */
		sortOn(key) {
			if (this.sortKey === key) {
				this.sortDescending = !this.sortDescending
				return
			}
			this.sortKey = key
			this.sortDescending = key !== 'label'
		},

		/**
		 * @param {string} key The column.
		 * @return {string} The column's aria-sort value.
		 */
		ariaSort(key) {
			if (this.sortKey !== key) {
				return 'none'
			}
			return this.sortDescending ? 'descending' : 'ascending'
		},

		/**
		 * @param {{better: boolean|null}} delta The change.
		 * @return {string} Its class.
		 */
		deltaClass(delta) {
			if (delta.better === null) {
				return 'channel-comparison__delta'
			}
			return 'channel-comparison__delta channel-comparison__delta--' + (delta.better ? 'better' : 'worse')
		},
	},
}
</script>

<style scoped>
.channel-comparison h3 {
	margin: 0 0 12px;
	font-weight: 600;
}

.channel-comparison__table {
	width: 100%;
	border-collapse: collapse;
}

.channel-comparison__table th,
.channel-comparison__table td {
	padding: 10px 12px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.channel-comparison__table th {
	font-weight: 600;
	font-size: 0.85em;
	color: var(--color-text-lighter);
}

.channel-comparison__name {
	display: flex;
	align-items: center;
	gap: 8px;
}

.channel-comparison__dot {
	width: 12px;
	height: 12px;
	border-radius: 50%;
	flex-shrink: 0;
}

.channel-comparison__sla--green {
	color: var(--color-success);
}

.channel-comparison__sla--orange {
	color: var(--color-warning);
}

.channel-comparison__sla--red {
	color: var(--color-error, #e53e3e);
}

.channel-comparison__sort {
	all: unset;
	cursor: pointer;
	display: inline-flex;
	gap: 4px;
	align-items: center;
}

.channel-comparison__sort:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.channel-comparison__delta {
	margin-inline-start: 6px;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}

.channel-comparison__delta--better {
	color: var(--color-success-text, var(--color-success));
}

.channel-comparison__delta--worse {
	color: var(--color-error-text, var(--color-error));
}

.channel-comparison__row--shifted td {
	background: var(--color-warning-hover, rgba(255, 200, 0, 0.12));
}

.channel-comparison__foot {
	margin: 8px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.channel-comparison__empty {
	padding: 40px;
	text-align: center;
	color: var(--color-text-lighter);
}
</style>
