<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  - @visual exclude Nextcloud Dashboard widget: drawn on Nextcloud's own Dashboard (OCA.Dashboard.register) only after a user picks it under Customize, not on a pipelinq page, so the app's visual suite has no route to it; tests/vitest/dashboardWidgetsRequestsTasksFigures.spec.js covers its rows, figures and links
-->
<template>
	<div class="crm-figures">
		<p v-if="loading" class="crm-figures__state">
			{{ t('pipelinq', 'Loading…') }}
		</p>
		<dl v-else class="crm-figures__grid">
			<div
				v-for="figure in figures"
				:key="figure.id"
				class="crm-figures__tile"
				:data-testid="'crm-figure-' + figure.id">
				<dt class="crm-figures__label">
					{{ figure.label }}
				</dt>
				<dd class="crm-figures__value">
					{{ figure.value }}
				</dd>
				<dd v-if="figure.note" class="crm-figures__note">
					{{ figure.note }}
				</dd>
			</div>
		</dl>
		<a class="cn-data-table__view-all crm-figures__link" :href="dashboardUrl">
			{{ t('pipelinq', 'Open the pipelinq dashboard') }} →
		</a>
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import {
	getAnalyticsOverview,
	getCommercialOverview,
} from '../../services/dashboardData.js'
import { formatMoney, formatNumber } from '../../services/localeUtils.js'
import { objectsUrl } from '../../services/objectFetch.js'
import { initializeStores } from '../../store/store.js'
import listWidgetMixin from './listWidgetMixin.js'

/** The period of the conversion figure and its comparison, as the board says ("kwartaal"). */
const PERIOD = 'quarter'

/**
 * @param {Date} now Now.
 * @return {string} The first day of this month, as an ISO date.
 */
export function monthStart(now) {
	return isoDay(new Date(now.getFullYear(), now.getMonth(), 1))
}

/**
 * @param {Date} now Now.
 * @return {string} The Monday of this week, as an ISO date.
 */
export function weekStart(now) {
	const offset = (now.getDay() + 6) % 7
	return isoDay(
		new Date(now.getFullYear(), now.getMonth(), now.getDate() - offset),
	)
}

/**
 * @param {Date} date A day.
 * @return {string} The day as YYYY-MM-DD, local time.
 */
function isoDay(date) {
	const pad = (value) => String(value).padStart(2, '0')
	return (
		date.getFullYear()
		+ '-'
		+ pad(date.getMonth() + 1)
		+ '-'
		+ pad(date.getDate())
	)
}

/**
 * How many objects of a registered type answer a query, from the list's
 * `total`; null when the type is not registered or the read fails.
 *
 * @param {object} registry The object-type registry.
 * @param {string} type The object type.
 * @param {object} params Extra query parameters.
 * @return {Promise<(number|null)>} The count.
 */
async function countObjects(registry, type, params = {}) {
	const typeConfig = registry[type]
	if (!typeConfig) return null
	try {
		const response = await fetch(
			objectsUrl(typeConfig, { _limit: 1, ...params }),
			{
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
					'OCS-APIREQUEST': 'true',
				},
			},
		)
		if (!response.ok) return null
		const data = await response.json()
		const total = Number(data?.total)
		return Number.isFinite(total) ? total : null
	} catch {
		return null
	}
}

/**
 * "CRM figures" on the Nextcloud Dashboard (board PqDashboardWidgets): clients,
 * open leads, pipeline value and conversion, from the same analytics the
 * pipelinq dashboard reads. A figure that cannot be read shows a dash, never a
 * made-up zero. The PHP widget offers it only to users with CRM privilege.
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
 */
export default {
	name: 'CrmFiguresWidget',

	mixins: [listWidgetMixin],

	data() {
		return {
			clients: null,
			newClients: null,
			newLeads: null,
			commercial: null,
			overview: null,
			dashboardUrl: generateUrl('/apps/pipelinq/'),
		}
	},

	computed: {
		/**
		 * The four tiles, in the board's order.
		 *
		 * @return {Array<{id: string, label: string, value: string, note: string}>}
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		figures() {
			const commercial = this.commercial || {}
			const overview = this.overview || {}
			return [
				{
					id: 'clients',
					label: this.t('pipelinq', 'Clients'),
					value: this.count(this.clients),
					note:
						this.newClients === null
							? ''
							: this.t('pipelinq', '+{count} this month', {
									count: formatNumber(this.newClients),
								}),
				},
				{
					id: 'open-leads',
					label: this.t('pipelinq', 'Open leads'),
					value: this.count(commercial.openCount),
					note:
						this.newLeads === null
							? ''
							: this.n(
									'pipelinq',
									'%n new this week',
									'%n new this week',
									this.newLeads,
								),
				},
				{
					id: 'pipeline-value',
					label: this.t('pipelinq', 'Pipeline value'),
					value: this.money(commercial.openPipelineValue),
					note: this.isNumber(commercial.weightedForecast)
						? this.t('pipelinq', 'weighted {value}', {
								value: formatMoney(commercial.weightedForecast),
							})
						: '',
				},
				{
					id: 'conversion',
					label: this.t('pipelinq', 'Conversion'),
					value: this.isNumber(overview.leadConversionRate)
						? Math.round(overview.leadConversionRate) + '%'
						: '–',

					note: this.conversionNote(overview),
				},
			]
		},
	},

	methods: {
		/**
		 * @param {(number|string|null|undefined)} value A figure.
		 * @return {boolean} True when it is a finite number.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		isNumber(value) {
			return (
				value !== null
				&& value !== undefined
				&& value !== ''
				&& Number.isFinite(Number(value))
			)
		},

		/**
		 * @param {(number|string|null|undefined)} value A count.
		 * @return {string} The count in the reader's notation, or a dash.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		count(value) {
			return this.isNumber(value) ? formatNumber(value) : '–'
		},

		/**
		 * @param {(number|string|null|undefined)} value An amount.
		 * @return {string} The amount in the reporting currency, or a dash.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		money(value) {
			return this.isNumber(value) ? formatMoney(value) : '–'
		},

		/**
		 * The conversion's period and how it moved against the period before,
		 * in whole points.
		 *
		 * @param {object} overview The analytics overview.
		 * @return {string} The note.
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		conversionNote(overview) {
			const current = overview.leadConversionRate
			const previous = overview.previousPeriod?.leadConversionRate
			if (!this.isNumber(current)) return ''
			if (!this.isNumber(previous)) return this.t('pipelinq', 'this quarter')
			const points = Math.round(Number(current) - Number(previous))
			const signed = (points > 0 ? '+' : '') + points
			return this.n(
				'pipelinq',
				'quarter, {points} point',
				'quarter, {points} points',
				Math.abs(points),
				{ points: signed },
			)
		},

		/**
		 * Read the figures; each one that fails stays a dash.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
		 */
		async fetchData() {
			this.loading = true
			const now = new Date()
			try {
				const { objectStore } = await initializeStores()
				const registry = objectStore.objectTypeRegistry || {}
				const [clients, newClients, newLeads, commercial, overview] =
					await Promise.all([
						countObjects(registry, 'client'),
						countObjects(registry, 'client', {
							'@self[created][gte]': monthStart(now),
						}),
						countObjects(registry, 'lead', {
							'@self[created][gte]': weekStart(now),
						}),
						getCommercialOverview(PERIOD).catch(() => null),
						getAnalyticsOverview(PERIOD).catch(() => null),
					])
				Object.assign(this, {
					clients,
					newClients,
					newLeads,
					commercial,
					overview,
				})
			} catch (err) {
				console.error('CrmFiguresWidget fetch error:', err)
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.crm-figures {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.crm-figures__state {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.crm-figures__grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 8px;
	margin: 0;
}

.crm-figures__tile {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 8px 12px;
}

/* server.css pads every dt/dd; the tiles draw their own spacing. */
.crm-figures__tile dt,
.crm-figures__tile dd {
	margin: 0;
	padding: 0;
}

.crm-figures__label,
.crm-figures__note {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

.crm-figures__value {
	font-size: 20px;
	font-weight: 600;
}
</style>
