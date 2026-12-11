<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
  Contact-channel DISTRIBUTION in-body section, hosted on the declarative
  type:dashboard "Contact reporting" page via a kind:'section' bodyWidget
  (pipelinq-dashboards-declarative). The four headline KPIs (total / FCR % /
  avg handling time / SLA compliance) render as endpoint-bound stat widgets in
  the dashboard grid; this section hosts the hand-rendered per-channel bar
  chart the stat grid cannot express. It reads the period selection as a prop
  (from @workspace.period) and self-fetches GET /api/rapportage/channels,
  re-querying when the period changes. The ReportingController resolves the
  relative period (today / week / month) to a from/to window server-side, so
  the dashboard needs no client-side date math.
-->
<template>
	<section class="channel-distribution">
		<div class="channel-distribution__head">
			<h3>{{ t('pipelinq', 'Channel Distribution') }}</h3>
			<NcButton variant="secondary" @click="exportCsv">
				{{ t('pipelinq', 'Export CSV') }}
			</NcButton>
		</div>
		<NcLoadingIcon v-if="loading" :size="28" />
		<div
			v-else-if="channelData.length === 0"
			class="channel-distribution__empty">
			{{ t('pipelinq', 'No contact moments registered for this period') }}
		</div>
		<div v-else class="channel-distribution__bars">
			<div
				v-for="channel in channelData"
				:key="channel.channel"
				class="channel-distribution__bar">
				<div class="channel-distribution__label">
					{{ channel.name }}
				</div>
				<div class="channel-distribution__track">
					<div
						class="channel-distribution__fill"
						:style="{
							width: channel.percentage + '%',
							background: channel.color,
						}" />
				</div>
				<div class="channel-distribution__count">
					{{ channel.count }} ({{ channel.percentage }}%)
				</div>
			</div>
		</div>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { downloadBlob } from '../../services/csvExport.js'
import { channelColor, channelLabel, reportSectionMixin } from './reportSection.js'

export default {
	name: 'ChannelDistributionSection',
	components: { NcButton, NcLoadingIcon },
	mixins: [reportSectionMixin],

	props: {
		/** Relative period token (today / week / month), from `@workspace`.period. */
		period: { type: String, default: 'today' },
	},

	data() {
		return {
			loading: false,
			channelData: [],
		}
	},

	computed: {
		effectivePeriod() {
			return this.period || this.fromWorkspace('period', 'today')
		},
	},

	methods: {
		fetchData() {
			return this.loadInto('channelData', async () => {
				const data = await this.reportData('channels')
				const dist = data.distribution ?? {}
				const totalContacts =
					Object.values(dist).reduce((s, c) => s + c, 0) || 1
				return Object.entries(dist).map(([channel, count]) => ({
					channel,
					name: channelLabel(channel),
					count,
					percentage: Math.round((count / totalContacts) * 100),
					color: channelColor(channel),
				}))
			})
		},

		/**
		 * Download the period's figures as CSV. Fetched with the request token,
		 * because a plain navigation carries none and is refused.
		 *
		 * @return {Promise<void>}
		 */
		async exportCsv() {
			try {
				const response = await axios.get(
					generateUrl('/apps/pipelinq/api/rapportage/export'),
					{
						params: { period: this.effectivePeriod },
						responseType: 'blob',
					},
				)
				const disposition = response.headers?.['content-disposition'] ?? ''
				const match = /filename="?([^";]+)"?/.exec(disposition)
				downloadBlob(match ? match[1] : 'rapportage.csv', response.data)
			} catch {
				showError(t('pipelinq', 'The report could not be exported.'))
			}
		},
	},
}
</script>

<style scoped>
.channel-distribution {
	margin-bottom: 8px;
}

.channel-distribution__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 12px;
}

.channel-distribution h3 {
	margin: 0;
	font-weight: 600;
}

.channel-distribution__bars {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.channel-distribution__bar {
	display: flex;
	align-items: center;
	gap: 12px;
}

.channel-distribution__label {
	width: 100px;
	font-weight: 600;
	font-size: 0.9em;
}

.channel-distribution__track {
	flex: 1;
	height: 24px;
	background: var(--color-background-dark);
	border-radius: 12px;
	overflow: hidden;
}

.channel-distribution__fill {
	height: 100%;
	border-radius: 12px;
	transition: width 0.3s;
}

.channel-distribution__count {
	width: 120px;
	text-align: end;
	font-size: 0.85em;
	color: var(--color-text-lighter);
}

.channel-distribution__empty {
	padding: 20px;
	text-align: center;
	color: var(--color-text-lighter);
}

@media (prefers-reduced-motion: reduce) {
	.channel-distribution__fill {
		transition: none;
	}
}
</style>
