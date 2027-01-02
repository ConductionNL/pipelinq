<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2027 Conduction B.V. -->
<!--
  BlastPerformanceSection — one tab of the declared BlastPerformance page.

  `tab` picks the body: the overview table of the blasts sent in the period
  (sortable, with Download), the A/B tests with their verdict, or the
  attribution to deals with the site traffic per campaign. Every tab reads
  the same GET /api/blasts/performance answer (shared per period); the
  server computes the chi-square verdict.

  @spec openspec/changes/declarative-pages-g3-1-blast-performance/specs/marketing-analytics/spec.md
-->
<template>
	<div class="blast-performance performance-dashboard" :data-tab="tab">
		<NcLoadingIcon v-if="loading" :size="32" />
		<p v-else-if="error" class="blast-performance__error" role="alert">
			{{ error }}
		</p>
		<section v-else-if="tab === 'overview'">
			<div class="blast-performance__actions">
				<NcButton
					variant="secondary"
					:disabled="rows.length === 0"
					data-testid="blast-performance-download"
					@click="downloadOverview">
					<template #icon>
						<Download :size="16" />
					</template>
					{{ t('pipelinq', 'Download') }}
				</NcButton>
			</div>
			<p v-if="rows.length === 0" class="blast-performance__empty performance-dashboard__empty">
				{{ t('pipelinq', 'No blasts yet.') }}
			</p>
			<table v-else class="blast-performance__table performance-dashboard__table">
				<thead>
					<tr>
						<th
							v-for="col in columns"
							:key="col.key"
							scope="col"
							:aria-sort="ariaSort(col.key)">
							<button type="button" @click="onSort(col.key)">
								{{ col.label }}
								<span v-if="sortKey === col.key">
									{{ sortOrder === 'asc' ? '▲' : '▼' }}
								</span>
							</button>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in sortedRows" :key="row.id">
						<td class="blast-performance__name">
							{{ row.name || '—' }}
						</td>
						<td>{{ row.segmentName || '—' }}</td>
						<td>
							<CnStatusBadge
								:label="statusLabel(row.status)"
								:colorKey="row.status"
								:colorMap="statusColors" />
						</td>
						<td>{{ row.sent }}</td>
						<td>{{ formatPercent(row.openRate) }}</td>
						<td>{{ formatPercent(row.clickRate) }}</td>
						<td>{{ row.unsubscribed }}</td>
					</tr>
				</tbody>
			</table>
		</section>

		<section v-else-if="tab === 'ab'">
			<p v-if="data.abTests.length === 0" class="blast-performance__empty performance-dashboard__empty">
				{{ t('pipelinq', 'No A/B variant blasts found.') }}
			</p>
			<article
				v-for="pair in data.abTests"
				:key="pair.id"
				class="blast-performance__ab performance-dashboard__ab-card">
				<h2>{{ pair.name || '—' }}</h2>
				<dl class="blast-performance__variants">
					<div
						v-for="variant in variants(pair)"
						:key="variant.key"
						class="performance-dashboard__ab-variant"
						:class="{ 'blast-performance__winner': variant.winner, 'performance-dashboard__ab-variant--winner': variant.winner }">
						<dt>
							{{ variant.label }}
							<CnStatusBadge
								v-if="variant.winner"
								variant="success"
								:label="t('pipelinq', 'Higher click rate')" />
						</dt>
						<dd>
							{{ t('pipelinq', 'Delivered') }}: {{ variant.stats.delivered }}
							· {{ t('pipelinq', 'Clicked') }}: {{ variant.stats.clicked }}
							· {{ t('pipelinq', 'Click rate') }}:
							{{ formatPercent(variant.stats.clickRate) }}
						</dd>
					</div>
				</dl>
				<p
					v-if="!pair.final"
					class="blast-performance__pending performance-dashboard__ab-pending"
					role="status">
					{{
						t(
							'pipelinq',
							'Results not yet available (need >=500 delivered per variant and 24h since send).',
						)
					}}
					{{
						t('pipelinq', 'Currently A: {a} delivered, B: {b} delivered.', {
							a: pair.variantA.delivered,
							b: pair.variantB.delivered,
						})
					}}
				</p>
				<p v-else class="blast-performance__verdict performance-dashboard__ab-verdict" role="status">
					<strong class="performance-dashboard__ab-pvalue">
						{{ t('pipelinq', 'p = {p}', { p: pValueLabel(pair) }) }}
					</strong>
					{{ verdictLabel(pair) }}
				</p>
			</article>
		</section>

		<section v-else>
			<h2>{{ t('pipelinq', 'Attribution to deals') }}</h2>
			<p v-if="data.attribution.blasts.length === 0" class="blast-performance__empty performance-dashboard__empty">
				{{ t('pipelinq', 'No attribution data yet.') }}
			</p>
			<table v-else class="blast-performance__table performance-dashboard__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('pipelinq', 'Blast') }}
						</th>
						<th scope="col">
							{{ t('pipelinq', 'Attributed deals') }}
						</th>
						<th scope="col">
							{{ t('pipelinq', 'Attributed value') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in data.attribution.blasts" :key="row.id">
						<td>{{ row.name }}</td>
						<td>{{ row.dealCount }}</td>
						<td>{{ formatEur(row.attributedValue) }}</td>
					</tr>
				</tbody>
			</table>

			<div data-testid="campaign-traffic">
				<h3>{{ t('pipelinq', 'Site traffic from this campaign') }}</h3>
				<p class="blast-performance__muted">
					{{ t('pipelinq', 'Portal sessions that came in through a link in the mail') }}
				</p>
				<p v-if="trafficState === 'loading'" data-testid="campaign-traffic-loading">
					{{ t('pipelinq', 'Loading site traffic') }}
				</p>
				<p v-else-if="trafficState === 'no-blasts'" data-testid="campaign-traffic-no-blasts">
					{{ t('pipelinq', 'No blasts yet.') }}
					{{
						t(
							'pipelinq',
							'Send a blast, and the sessions its campaign brought in appear here.',
						)
					}}
				</p>
				<p v-else-if="trafficState === 'unreadable'" data-testid="campaign-traffic-unreadable">
					{{ t('pipelinq', 'Site traffic could not be read.') }}
					{{
						t(
							'pipelinq',
							'Every performance request failed. Reload the page, and check the server log if it keeps happening.',
						)
					}}
				</p>
				<p v-else-if="trafficConnected === false" data-testid="campaign-traffic-unconnected">
					{{ t('pipelinq', 'Not connected to a portal.') }}
					{{
						t(
							'pipelinq',
							'Set the Portaliq portal under Settings, Marketing traffic, to see the site sessions each campaign brought in.',
						)
					}}
				</p>
				<p v-else-if="trafficRows.length === 0">
					{{ t('pipelinq', 'No site sessions attributed to a blast yet.') }}
				</p>
				<table v-else class="blast-performance__table performance-dashboard__table" data-testid="campaign-traffic-table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('pipelinq', 'Campaign') }}
							</th>
							<th scope="col">
								{{ t('pipelinq', 'Opens') }}
							</th>
							<th scope="col">
								{{ t('pipelinq', 'Clicks') }}
							</th>
							<th scope="col">
								{{ t('pipelinq', 'Site sessions') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in trafficRows" :key="row.id">
							<td :title="row.campaign">
								{{ row.name }}
							</td>
							<td>{{ row.opened }}</td>
							<td>{{ row.clicked }}</td>
							<td>{{ row.sessions }}</td>
						</tr>
					</tbody>
				</table>
			</div>
		</section>
	</div>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import { wholePercent } from '../../services/abTest.js'
import { readBlastPerformance } from '../../services/blastPerformanceRead.js'
import { readTrafficRows, trafficOutcome } from '../../services/campaignTraffic.js'
import { downloadCsv } from '../../services/csvExport.js'

/** How many per-blast traffic reads may be in flight at once. */
const TRAFFIC_CONCURRENCY = 6

export default {
	name: 'BlastPerformanceSection',
	components: { CnStatusBadge, Download, NcButton, NcLoadingIcon },

	props: {
		/** Which body to draw: `overview`, `ab` or `attribution`. */
		tab: { type: String, default: 'overview' },
		/** The page filter: how many days back; 0 for every blast. */
		days: { type: Number, default: 0 },
	},

	data() {
		return {
			loading: true,
			error: '',
			data: { overview: [], abTests: [], attribution: { blasts: [] } },
			sortKey: 'sent',
			sortOrder: 'desc',
			trafficConnected: null,
			trafficRows: [],
			trafficState: 'loading',
			loadedFor: 0,
		}
	},

	computed: {
		/**
		 * The overview rows.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		rows() {
			return this.data.overview
		},

		/**
		 * The overview columns.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		columns() {
			return [
				{ key: 'name', label: this.t('pipelinq', 'Name') },
				{ key: 'segmentName', label: this.t('pipelinq', 'Segment') },
				{ key: 'status', label: this.t('pipelinq', 'Status') },
				{ key: 'sent', label: this.t('pipelinq', 'Sent') },
				{ key: 'openRate', label: this.t('pipelinq', 'Open rate') },
				{ key: 'clickRate', label: this.t('pipelinq', 'Click rate') },
				{ key: 'unsubscribed', label: this.t('pipelinq', 'Unsubscribed') },
			]
		},

		/**
		 * The colour of each blast status.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		statusColors() {
			return {
				draft: 'default',
				scheduled: 'primary',
				sending: 'purple',
				sent: 'success',
				paused: 'warning',
				failed: 'error',
				cancelled: 'default',
			}
		},

		/**
		 * The overview rows in the chosen order.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		sortedRows() {
			const dir = this.sortOrder === 'asc' ? 1 : -1
			const key = this.sortKey
			return [...this.rows].sort((a, b) => {
				if (typeof a[key] === 'number' && typeof b[key] === 'number') {
					return (a[key] - b[key]) * dir
				}
				return String(a[key]).localeCompare(String(b[key])) * dir
			})
		},
	},

	watch: {
		/**
		 * Reload when the period changes.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		days() {
			this.load()
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the page answer, and the site traffic on the Attribution tab.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				this.data = await readBlastPerformance(this.days)
				if (this.tab === 'attribution') {
					await this.loadTraffic()
				}
			} catch (e) {
				this.error = e?.response?.data?.error
					|| this.t('pipelinq', 'Could not load performance data.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read the site traffic of every listed blast.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-attribution-dashboard-sums-revenue-per-blast
		 */
		async loadTraffic() {
			this.trafficState = 'loading'
			const { rows, connected, asked, answered } = await readTrafficRows(
				this.data.overview,
				async (id) => {
					const url = generateUrl(`/apps/pipelinq/api/blasts/${id}/performance`)
					const { data } = await axios.get(url)
					return data
				},
				TRAFFIC_CONCURRENCY,
			)
			this.trafficConnected = connected
			this.trafficRows = rows
			this.trafficState = trafficOutcome({ asked, answered })
		},

		/**
		 * Download the overview rows as CSV.
		 *
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		downloadOverview() {
			const keys = ['name', 'segmentName', 'status', 'sent', 'openRate', 'clickRate', 'unsubscribed']
			downloadCsv('blast-performance.csv', this.sortedRows, keys)
		},

		/**
		 * Sort the overview by a column; a second click flips the order.
		 *
		 * @param {string} key The column key.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		onSort(key) {
			if (this.sortKey === key) {
				this.sortOrder = this.sortOrder === 'asc' ? 'desc' : 'asc'
			} else {
				this.sortKey = key
				this.sortOrder = 'desc'
			}
		},

		/**
		 * The aria-sort value of an overview column.
		 *
		 * @param {string} key The column key.
		 * @return {string} The aria-sort value.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		ariaSort(key) {
			if (this.sortKey !== key) {
				return 'none'
			}
			return this.sortOrder === 'asc' ? 'ascending' : 'descending'
		},

		/**
		 * The two variants of an A/B pair, marking the higher one once final.
		 *
		 * @param {object} pair The A/B pair from the endpoint.
		 * @return {Array<object>} The two variants.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-a-b-significance-reported-in-dashboard
		 */
		variants(pair) {
			const winner = pair.final ? pair.higherVariant : null
			return [
				{ key: 'a', label: this.t('pipelinq', 'Variant A'), stats: pair.variantA, winner: winner === 'a' },
				{ key: 'b', label: this.t('pipelinq', 'Variant B'), stats: pair.variantB, winner: winner === 'b' },
			]
		},

		/**
		 * The p-value of an A/B pair as text.
		 *
		 * @param {object} pair The A/B pair from the endpoint.
		 * @return {string} The p-value, or a dash.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-a-b-significance-reported-in-dashboard
		 */
		pValueLabel(pair) {
			return typeof pair.pValue === 'number' ? pair.pValue.toFixed(2) : '—'
		},

		/**
		 * The verdict of an A/B pair in words.
		 *
		 * @param {object} pair The A/B pair from the endpoint.
		 * @return {string} The verdict.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-a-b-significance-reported-in-dashboard
		 */
		verdictLabel(pair) {
			if (pair.pValue === null || pair.pValue === undefined) {
				return this.t('pipelinq', 'Results not yet available.')
			}
			if (!pair.significant) {
				return this.t('pipelinq', 'Not significant (p>0.05).')
			}
			if (pair.higherVariant === 'b') {
				return this.t('pipelinq', 'Variant B significantly higher (p<0.05).', { sanitize: false })
			}
			return this.t('pipelinq', 'Variant A significantly higher (p<0.05).', { sanitize: false })
		},

		/**
		 * A fraction as a whole percentage.
		 *
		 * @param {number} fraction A share between 0 and 1.
		 * @return {string} The percentage.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		formatPercent(fraction) {
			return wholePercent(fraction)
		},

		/**
		 * A value as EUR text.
		 *
		 * @param {number} value The amount.
		 * @return {string} The amount.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-attribution-dashboard-sums-revenue-per-blast
		 */
		formatEur(value) {
			if (typeof value !== 'number' || isNaN(value)) {
				return '—'
			}
			return `EUR ${value.toLocaleString('nl-NL', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`
		},

		/**
		 * The label of a blast status.
		 *
		 * @param {string} status The blast status.
		 * @return {string} The label.
		 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
		 */
		statusLabel(status) {
			const map = {
				draft: this.t('pipelinq', 'Draft'),
				scheduled: this.t('pipelinq', 'Scheduled'),
				sending: this.t('pipelinq', 'Sending'),
				sent: this.t('pipelinq', 'Sent'),
				paused: this.t('pipelinq', 'Paused'),
				failed: this.t('pipelinq', 'Failed'),
				cancelled: this.t('pipelinq', 'Cancelled'),
			}
			return map[status] || status
		},
	},
}
</script>

<style scoped lang="scss">
.blast-performance {
	padding: 8px 4px;

	&__actions {
		display: flex;
		justify-content: flex-end;
		margin-bottom: 8px;
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th, td {
			padding: 8px 12px;
			text-align: start;
			border-bottom: 1px solid var(--color-border);
		}

		th button {
			all: unset;
			cursor: pointer;
			font-weight: 600;

			&:focus-visible {
				outline: 2px solid var(--color-primary-element);
				outline-offset: 2px;
			}
		}
	}

	&__name {
		font-weight: 600;
	}

	&__ab {
		margin-bottom: 20px;
		padding: 12px 16px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
	}

	&__variants {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 12px;
	}

	&__winner {
		font-weight: 600;
	}

	&__pending, &__muted, &__empty {
		color: var(--color-text-maxcontrast);
	}

	&__error {
		color: var(--color-error-text);
	}
}
</style>
