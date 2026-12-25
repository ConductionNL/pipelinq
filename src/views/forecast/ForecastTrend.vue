<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -->
<template>
	<div class="forecast-trend" :class="{ 'forecast-trend--embedded': embedded }">
		<div v-if="!embedded" class="forecast-trend__header">
			<h2>{{ t('pipelinq', 'Forecast trend & accuracy') }}</h2>
			<NcTextField
				v-model="ownerId"
				:label="t('pipelinq', 'Rep')"
				:placeholder="t('pipelinq', 'Rep user id')"
				@update:modelValue="loadTrend" />
		</div>
		<NcLoadingIcon v-if="loading" :size="32" />
		<template v-else>
			<CnDetailCard
				:title="t('pipelinq', 'Commit / best-case / pipeline over time')"
				:subtitle="t('pipelinq', 'Weekly snapshots, taken every Monday')"
				class="forecast-trend__chart">
				<template v-if="series.length >= 1">
					<!-- One bar per weekly snapshot: what is on track that week (won
					     plus committed), the week under it and the amount above, as
					     PqForecast draws it. -->
					<ol
						class="forecast-trend__bars"
						:aria-label="t('pipelinq', 'Forecast trend chart')"
						data-testid="forecast-trend-bars">
						<li
							v-for="bar in bars"
							:key="bar.date"
							class="forecast-trend__bar">
							<span class="forecast-trend__bar-value">{{
								bar.short
							}}</span>
							<span
								class="forecast-trend__bar-fill"
								:style="{ height: bar.percent + '%' }"
								:title="bar.full" />
							<span class="forecast-trend__bar-week">{{
								bar.week
							}}</span>
						</li>
					</ol>
				</template>
				<NcEmptyContent
					v-else
					:name="t('pipelinq', 'Not enough snapshots')"
					:description="
						t(
							'pipelinq',
							'At least one weekly snapshot is needed to show a trend.',
						)
					" />
			</CnDetailCard>
			<div class="forecast-trend__pair">
				<CnDetailCard
					:title="t('pipelinq', 'Deal movements, week on week')"
					class="forecast-trend__delta">
					<CnDataTable
						v-if="movements.length"
						data-testid="forecast-movements"
						:columns="movementColumns"
						:rows="movementRows"
						rowKey="id"
						rowTitle="text"
						filterable
						localHeaders>
						<template #column-direction="{ row }">
							<span
								class="forecast-trend__move"
								:class="'forecast-trend__move--' + row.direction">
								{{
									row.direction === 'into'
										? t('pipelinq', 'Moved into commit')
										: t('pipelinq', 'Moved out of commit')
								}}
							</span>
						</template>
						<template #column-amount="{ row }">
							{{ formatMoney(row.amount) }}
						</template>
					</CnDataTable>
					<p v-else class="forecast-trend__none">
						{{ t('pipelinq', 'No commit moved since last week.') }}
					</p>
				</CnDetailCard>
				<CnDetailCard
					:title="t('pipelinq', 'Deals that slipped out of this quarter')"
					class="forecast-trend__slips">
					<CnDataTable
						v-if="slipRows.length"
						data-testid="forecast-slips"
						:columns="slipColumns"
						:rows="slipRows"
						rowKey="id"
						rowTitle="title"
						localHeaders />
					<p v-else class="forecast-trend__none">
						{{
							t(
								'pipelinq',
								'No commit or best-case deal slipped out of this quarter.',
							)
						}}
					</p>
				</CnDetailCard>
				<CnDetailCard
					:title="t('pipelinq', 'Forecast accuracy')"
					:subtitle="accuracySubtitle"
					class="forecast-trend__accuracy">
					<CnDataTable
						v-if="accuracyRows.length"
						class="accuracy-table"
						:columns="accuracyColumns"
						:rows="accuracyTableRows"
						rowKey="id"
						rowTitle="text"
						filterable
						localHeaders>
						<template #column-weekOneCommit="{ row }">
							{{ formatMoney(row.weekOneCommit) }}
						</template>
						<template #column-actual="{ row }">
							{{ formatMoney(row.actual) }}
						</template>
						<template #column-score="{ row }">
							<span :class="'accuracy--' + bandFor(row.score)"
								>{{ Math.round(row.score * 100) }}%</span
							>
						</template>
					</CnDataTable>
					<NcEmptyContent
						v-else
						:name="t('pipelinq', 'No closed periods yet')"
						:description="
							t(
								'pipelinq',
								'Accuracy is computed once a fiscal period closes.',
							)
						" />
				</CnDetailCard>
			</div>
		</template>
	</div>
</template>

<script>
import { CnDataTable, CnDetailCard } from '@conduction/nextcloud-vue'
import { NcEmptyContent, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import { formatEur } from '../../services/commercialFormat.js'
import { fetchSnapshots } from '../../services/forecastApi.js'
import {
	accuracyBand,
	accuracyRows,
	commitMovements,
	isoWeekOf,
	previousPeriodId,
	sumSnapshotsByDate,
} from '../../services/forecastMath.js'
import { fetchSlippedDeals } from '../../services/forecastSlips.js'
import { fetchUserDisplayName } from '../../services/userDisplayName.js'

export default {
	name: 'ForecastTrend',
	components: {
		CnDataTable,
		CnDetailCard,
		NcEmptyContent,
		NcLoadingIcon,
		NcTextField,
	},

	props: {
		/** Drawn inside the forecast page: no own heading, no owner field. */
		embedded: { type: Boolean, default: false },

		/** With `embedded`: the level whose snapshots make up the trend. */
		level: { type: String, default: 'rep' },
	},

	data() {
		return {
			loading: false,
			ownerId: '',
			series: [],
			movements: [],
			slipRows: [],
			accuracyRows: [],
		}
	},

	computed: {
		/**
		 * The week's moves table: seller, movement and value, each sortable
		 * and filterable from its head (PqForecast).
		 *
		 * @spec openspec/specs/forecast-table-heads/spec.md#requirement-the-forecast-tables-sort-and-filter-their-rows
		 * @return {Array<object>} The columns.
		 */
		movementColumns() {
			return [
				{ key: 'name', label: this.t('pipelinq', 'Seller'), sortable: true },
				{
					key: 'direction',
					label: this.t('pipelinq', 'Movement'),
					sortable: true,
					enum: ['into', 'out'],
					enumLabels: {
						into: this.t('pipelinq', 'Moved into commit'),
						out: this.t('pipelinq', 'Moved out of commit'),
					},
				},
				{
					key: 'amount',
					label: this.t('pipelinq', 'Value'),
					type: 'number',
					sortable: true,
					class: 'forecast-trend__num',
				},
			]
		},

		/**
		 * The week's moves; the table sorts and filters them from its heads.
		 *
		 * @spec openspec/specs/forecast-table-heads/spec.md#requirement-the-forecast-tables-sort-and-filter-their-rows
		 * @return {Array<object>} One row per seller.
		 */
		/**
		 * The slipped deals table: the deal, where its close date slipped
		 * from, where it is now and why (REQ-FRC-012).
		 *
		 * @spec openspec/changes/forecast-slip-reason/specs/forecast-roll-up-and-categories/spec.md#scenario-the-manager-reads-why-a-deal-slipped-req-frc-012-05
		 * @return {Array<object>} The columns.
		 */
		slipColumns() {
			return [
				{ key: 'title', label: this.t('pipelinq', 'Deal'), sortable: true },
				{
					key: 'slippedFrom',
					label: this.t('pipelinq', 'Slipped from'),
					sortable: true,
				},
				{
					key: 'closeDate',
					label: this.t('pipelinq', 'Expected close'),
					sortable: true,
				},
				{ key: 'reason', label: this.t('pipelinq', 'Slip reason') },
			]
		},

		movementRows() {
			return this.movements.map((move) => ({
				id: move.owner_id,
				name: move.name || move.owner_id,
				direction: move.direction,
				amount: move.amount,
			}))
		},

		/**
		 * The accuracy table: seller, commit in week 1, actually won and accuracy, each
		 * sortable and filterable from its head (PqForecast).
		 *
		 * @spec openspec/specs/forecast-table-heads/spec.md#requirement-the-forecast-tables-sort-and-filter-their-rows
		 * @return {Array<object>} The columns.
		 */
		accuracyColumns() {
			return [
				{ key: 'name', label: this.t('pipelinq', 'Seller'), sortable: true },
				{
					key: 'weekOneCommit',
					label: this.t('pipelinq', 'Commit week 1'),
					type: 'number',
					sortable: true,
					class: 'forecast-trend__num',
				},
				{
					key: 'actual',
					label: this.t('pipelinq', 'Actually won'),
					type: 'number',
					sortable: true,
					class: 'forecast-trend__num',
				},
				{
					key: 'score',
					label: this.t('pipelinq', 'Accuracy'),
					type: 'number',
					sortable: true,
					class: 'forecast-trend__num',
				},
			]
		},

		/**
		 * The accuracy rows; the table sorts and filters them from its heads.
		 *
		 * @spec openspec/specs/forecast-table-heads/spec.md#requirement-the-forecast-tables-sort-and-filter-their-rows
		 * @return {Array<object>} One row per rep.
		 */
		accuracyTableRows() {
			return this.accuracyRows.map((row) => ({
				id: row.owner_id,
				name: row.name || row.owner_id,
				weekOneCommit: row.weekOneCommit,
				actual: row.actual,
				score: row.score,
			}))
		},

		/**
		 * The closed quarter the accuracy covers: "Quarter 3, closed".
		 *
		 * @return {string} The line, or '' when the period is unknown.
		 * @spec openspec/changes/forecast-accuracy-rows/specs/forecasting/spec.md#requirement-the-forecast-shows-last-quarters-accuracy-per-seller
		 */
		/**
		 * The weekly bars: on track (won plus committed) per snapshot, its
		 * share of the highest week, the ISO week and the amount in thousands.
		 *
		 * @return {Array<{date: string, percent: number, week: string, short: string, full: string}>}
		 * @spec openspec/specs/commercial-dashboard/spec.md
		 */
		bars() {
			const totals = this.series.map(
				(point) => Number(point.closed_won || 0) + Number(point.commit || 0),
			)
			const top = Math.max(1, ...totals)
			return this.series.map((point, index) => ({
				date: point.date,
				percent: Math.round((totals[index] / top) * 100),
				week: 'w' + isoWeekOf(point.date),
				short: Math.round(totals[index] / 1000) + 'k',
				full: this.formatMoney(totals[index]),
			}))
		},

		accuracySubtitle() {
			const match = /^Q([1-4])-\d{4}$/.exec(previousPeriodId(this.periodId))
			return match
				? this.t('pipelinq', 'Quarter {quarter}, closed', {
						quarter: match[1],
					})
				: ''
		},

		periodId() {
			const now = new Date()
			const quarter = Math.floor(now.getMonth() / 3) + 1
			return 'Q' + quarter + '-' + now.getFullYear()
		},
	},

	watch: {
		/**
		 * Read the trend again when the page shows another level.
		 *
		 * @spec exclude forecast snapshots have no owning requirement, see
		 *   ForecastSettings::load for the same gap
		 */
		level() {
			if (this.embedded) {
				this.loadTrend()
			}
		},
	},

	/**
	 * Inside the forecast page the trend loads at once for its level.
	 *
	 * @spec exclude forecast snapshots have no owning requirement, see
	 *   ForecastSettings::load for the same gap
	 */
	mounted() {
		if (this.embedded) {
			this.loadTrend()
		}
	},

	methods: {
		/**
		 * @spec exclude forecast snapshots have no owning requirement, see
		 *   ForecastSettings::load for the same gap
		 */
		async loadTrend() {
			if (!this.embedded && !this.ownerId) {
				this.series = []
				return
			}
			this.loading = true
			try {
				const data = await fetchSnapshots({
					periodId: this.periodId,
					level: this.embedded ? this.level : 'rep',
					ownerId: this.embedded ? null : this.ownerId,
					limit: 100,
				})
				this.series = sumSnapshotsByDate(data.snapshots || [])
				await this.loadMovements(data.snapshots || [])
				this.loadSlips()
				await this.loadAccuracy()
			} catch {
				this.series = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * The deals that slipped out of this quarter, with their reasons. Read
		 * beside the trend, not before it: the bars and tables do not wait on
		 * it, and a failed read leaves the list empty.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/forecast-slip-reason/specs/forecast-roll-up-and-categories/spec.md#scenario-the-manager-reads-why-a-deal-slipped-req-frc-012-05
		 */
		async loadSlips() {
			this.slipRows = await fetchSlippedDeals({
				periodId: this.periodId,
				ownerId: this.embedded ? null : this.ownerId,
			})
		},

		/**
		 * The sellers whose commit moved since the previous snapshot, by name.
		 *
		 * @param {Array<object>} snapshots The period's snapshots.
		 * @return {Promise<void>}
		 * @spec openspec/specs/commercial-dashboard/spec.md
		 */
		async loadMovements(snapshots) {
			const moves = commitMovements(snapshots)
			const names = await Promise.all(
				moves.map((move) =>
					fetchUserDisplayName(move.owner_id).catch(() => move.owner_id),
				),
			)
			this.movements = moves.map((move, index) => ({
				...move,
				name: names[index],
			}))
		},

		/**
		 * The accuracy table: the quarter before the current one is closed, so
		 * each seller's first commit there is set against what it closed won.
		 * A failed read leaves the table empty.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/forecast-accuracy-rows/specs/forecasting/spec.md#requirement-the-forecast-shows-last-quarters-accuracy-per-seller
		 */
		async loadAccuracy() {
			const periodId = previousPeriodId(this.periodId)
			if (periodId === '') {
				this.accuracyRows = []
				return
			}
			try {
				const data = await fetchSnapshots({
					periodId,
					level: 'rep',
					ownerId: this.embedded ? null : this.ownerId,
					limit: 200,
				})
				const rows = accuracyRows(data.snapshots || [])
				const names = await Promise.all(
					rows.map((row) =>
						fetchUserDisplayName(row.owner_id).catch(() => row.owner_id),
					),
				)
				this.accuracyRows = rows.map((row, index) => ({
					...row,
					name: names[index],
				}))
			} catch {
				this.accuracyRows = []
			}
		},

		bandFor(score) {
			return accuracyBand(score)
		},

		/**
		 * Forecast amounts are in the reporting currency.
		 *
		 * @param {number} value The amount.
		 * @return {string} The amount, formatted.
		 * @spec openspec/specs/commercial-dashboard/spec.md
		 */
		formatMoney(value) {
			return formatEur(Number(value || 0))
		},
	},
}
</script>

<style scoped>
.forecast-trend.forecast-trend--embedded {
	padding: 0;
	max-width: none;
}

.forecast-trend__pair {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr));
	gap: 16px;
	margin-top: 16px;
}

.forecast-trend {
	padding: 20px;
	max-width: 1000px;
	margin: 0 auto;
}

.forecast-trend__header {
	display: flex;
	justify-content: space-between;
	align-items: flex-end;
	gap: 16px;
	flex-wrap: wrap;
}

.forecast-trend__bars {
	display: flex;
	align-items: flex-end;
	justify-content: space-around;
	gap: 16px;
	height: 200px;
	margin: 16px 0 0;
	padding: 0;
	list-style: none;
}

.forecast-trend__bar {
	display: flex;
	flex: 1 1 0;
	flex-direction: column;
	align-items: center;
	justify-content: flex-end;
	gap: 6px;
	height: 100%;
	max-width: 96px;
}

.forecast-trend__bar-fill {
	width: 44px;
	min-height: 2px;
	border-radius: 4px 4px 0 0;
	background: var(--color-primary-element);
}

.forecast-trend__bar-value,
.forecast-trend__bar-week {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

/* A move is a pill: into commit green, out of it red (PqForecast). */
.forecast-trend__move {
	display: inline-block;
	padding: 3px 10px;
	border-radius: var(--border-radius-pill, 12px);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.forecast-trend__move--into {
	background: var(--cn-board-success-tint, #e7f3ea);
	color: var(--cn-board-success-ink, #1e6b2a);
}

.forecast-trend__move--out {
	background: var(--cn-board-red-tag-ground, #fcedec);
	color: var(--color-error-text, #a30000);
}

.forecast-trend__none {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.forecast-trend :deep(.forecast-trend__num) {
	text-align: end;
	font-variant-numeric: tabular-nums;
}

.accuracy--green {
	color: var(--color-success);
	font-weight: 600;
}

.accuracy--amber {
	color: var(--color-warning, #f59e0b);
	font-weight: 600;
}

.accuracy--red {
	color: var(--color-error);
	font-weight: 600;
}
</style>
