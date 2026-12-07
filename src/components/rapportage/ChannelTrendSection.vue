<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
  Contacts per channel OVER TIME, the chart the board PqChannelAnalysis draws
  above the comparison table ("Contacten per kanaal", per day, week or month).
  An in-body section of the declarative type:dashboard "Channel analytics"
  page: it reads the period and granularity from @workspace.* and self-fetches
  GET /api/rapportage/channels, whose `trend` is a count per channel per
  period. Each channel keeps the colour it has in every other chart.
-->
<template>
	<section class="channel-trend">
		<div class="channel-trend__head">
			<h3>{{ t('pipelinq', 'Contacts per channel') }}</h3>
			<span class="channel-trend__hint">{{ t('pipelinq', 'Every channel keeps its colour in every chart') }}</span>
		</div>
		<NcLoadingIcon v-if="loading" :size="28" />
		<div v-else-if="series.length === 0" class="channel-trend__empty">
			{{ t('pipelinq', 'No data available for the selected period') }}
		</div>
		<CnChartWidget
			v-else
			type="line"
			:series="series"
			:categories="categories"
			:colors="colors"
			:height="260" />
	</section>
</template>

<script>
import { CnChartWidget } from '@conduction/nextcloud-vue'
import { NcLoadingIcon } from '@nextcloud/vue'
import { trendCategories, trendSeries } from './channelTrend.js'
import { channelColor, reportSectionMixin } from './reportSection.js'

export default {
	name: 'ChannelTrendSection',
	components: { CnChartWidget, NcLoadingIcon },
	mixins: [reportSectionMixin],

	props: {
		/** Relative period token (today / week / month), from `@workspace`.period. */
		period: { type: String, default: 'month' },
		/** Trend granularity (daily / weekly / monthly), from `@workspace`.granularity. */
		granularity: { type: String, default: 'daily' },
	},

	data() {
		return {
			loading: false,
			chart: { series: [], categories: [] },
		}
	},

	computed: {
		effectivePeriod() {
			return this.period || this.fromWorkspace('period', 'month')
		},

		effectiveGranularity() {
			return this.granularity || this.fromWorkspace('granularity', 'daily')
		},

		series() {
			return this.chart.series
		},

		categories() {
			return this.chart.categories
		},

		colors() {
			return this.chart.series.map((one) => channelColor(one.channel))
		},
	},

	watch: {
		effectiveGranularity() {
			this.fetchData()
		},
	},

	methods: {
		fetchData() {
			return this.loadInto('chart', async () => {
				const data = await this.reportData('channels', { granularity: this.effectiveGranularity })
				const trend = data.trend ?? {}
				const categories = trendCategories(trend)
				return {
					categories,
					series: trendSeries(trend, categories, (channel) => this.channelLabel(channel)),
				}
			}, { series: [], categories: [] })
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
	},
}
</script>

<style scoped>
.channel-trend__head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 12px;
	margin-bottom: 8px;
}

.channel-trend h3 {
	margin: 0;
	font-weight: 600;
}

.channel-trend__hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.channel-trend__empty {
	padding: 40px;
	text-align: center;
	color: var(--color-text-lighter);
}
</style>
