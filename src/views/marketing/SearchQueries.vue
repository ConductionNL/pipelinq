<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.

  The Search queries tab of the declared Search insight dashboard (board
  PqSearchInsights): the top queries by clicks over the period the page filter
  picks, aggregated from the Search Console rows the daily import wrote, with
  the Download of the rows as the table shows them. The page owns the title,
  the description, the period and the other tabs (keywords, competitors, the
  connection audit).

  @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
  @spec openspec/specs/marketing/spec.md
  @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
-->
<template>
	<div class="search-queries" :class="lookClass">
		<section class="search-queries__card" data-testid="search-queries-section">
			<div class="search-queries__card-head">
				<h2 class="search-queries__card-title">
					{{ t('pipelinq', 'Search queries') }}
				</h2>
				<div class="search-queries__header-actions">
					<NcButton
						variant="secondary"
						:disabled="rows.length === 0"
						data-testid="search-queries-download"
						@click="download">
						<template #icon>
							<Download :size="18" />
						</template>
						{{ t('pipelinq', 'Download') }}
					</NcButton>
				</div>
			</div>

			<NcLoadingIcon v-if="loading" :size="32" />

			<NcEmptyContent
				v-else-if="rows.length === 0"
				class="search-queries__empty"
				data-testid="search-queries-empty"
				:name="t('pipelinq', 'No search data yet')"
				:description="emptyDescription">
				<template #icon>
					<Magnify :size="20" />
				</template>
			</NcEmptyContent>

			<template v-else>
				<p class="search-queries__meta">
					{{
						n(
							'pipelinq',
							'{count} query between {from} and {to}',
							'{count} queries between {from} and {to}',
							totalQueries,
							{ count: totalQueries, from, to },
						)
					}}
					<span v-if="lastImportAt">
						·
						{{
							t('pipelinq', 'Last import: {when}', {
								when: relativeMoment(lastImportAt),
							})
						}}
					</span>
				</p>
				<!-- The table sorts and filters the rows the one request brought
					in; the sort it reports orders the download. -->
				<CnDataTable
					data-testid="search-queries-table"
					framed
					filterable
					localHeaders
					:columns="columns"
					:rows="rows"
					rowKey="query"
					@sort="onSort">
					<template #column-ctr="{ row }">
						{{ percent(row.ctr) }}
					</template>
				</CnDataTable>
			</template>

			<p v-if="error" class="search-queries__error" role="alert">
				{{ error }}
			</p>
		</section>
	</div>
</template>

<script>
import { CnDataTable, useLook } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import { downloadCsv } from '../../services/csvExport.js'
import { relativeMoment } from '../../utils/relativeMoment.js'

const DAY = 24 * 60 * 60 * 1000

export default {
	name: 'SearchQueries',
	components: {
		CnDataTable,
		Download,
		Magnify,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
	},

	props: {
		/**
		 * The period in days, from the page filter `days`.
		 *
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		days: {
			type: Number,
			default: 28,
		},
	},

	setup() {
		const { lookClass } = useLook()
		return { lookClass }
	},

	data() {
		return {
			loading: true,
			error: '',
			rows: [],
			totalQueries: 0,
			from: '',
			to: '',
			configured: false,
			lastImportAt: '',
			// The server's own order, until a header is clicked.
			sortKey: 'clicks',
			sortOrder: 'desc',
		}
	},

	computed: {
		/**
		 * The period in days, 28 when the filter holds no number.
		 *
		 * @return {number}
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		periodDays() {
			return Number(this.days) || 28
		},

		/**
		 * The search query columns: every one sorts and filters from its head.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/marketing/spec.md#requirement-the-search-insight-tables-are-framed-and-sort-and-filter-from-their-heads
		 */
		columns() {
			const number = (key, label) => ({
				key,
				label,
				type: 'number',
				sortable: true,
				class: 'search-queries__num',
				cellClass: 'search-queries__num',
			})
			return [
				{ key: 'query', label: this.t('pipelinq', 'Query'), sortable: true },
				number('clicks', this.t('pipelinq', 'Clicks')),
				number('impressions', this.t('pipelinq', 'Impressions')),
				number('ctr', this.t('pipelinq', 'CTR')),
				number('position', this.t('pipelinq', 'Position')),
				number('pages', this.t('pipelinq', 'Pages')),
			]
		},

		sortedRows() {
			if (!this.sortKey) {
				return this.rows
			}

			const key = this.sortKey
			const direction = this.sortOrder === 'desc' ? -1 : 1
			return [...this.rows].sort((left, right) => {
				const a = left[key]
				const b = right[key]
				if (key === 'query') {
					return String(a ?? '').localeCompare(String(b ?? '')) * direction
				}
				return (Number(a || 0) - Number(b || 0)) * direction
			})
		},

		emptyDescription() {
			if (!this.configured) {
				return this.t(
					'pipelinq',
					'Connect a Search Console property and a service account key under Settings, Marketing traffic. The first import runs within a day.',
				)
			}
			return this.t(
				'pipelinq',
				'The import has not brought in rows for this period yet. Search Console publishes a day about two days later.',
			)
		},
	},

	watch: {
		/**
		 * Read the queries again when the page filter picks another period.
		 *
		 * @return {void}
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		days() {
			this.fetchRows()
		},
	},

	mounted() {
		this.fetchRows()
	},

	methods: {
		relativeMoment,

		onSort(event) {
			this.sortKey = event?.key || null
			this.sortOrder = event?.order || 'asc'
		},

		/**
		 * Read the top queries of the chosen period.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		async fetchRows() {
			this.loading = true
			this.error = ''
			const today = new Date()
			const start = new Date(today.getTime() - this.periodDays * DAY)
			try {
				const url = generateUrl(
					'/apps/pipelinq/api/marketing/search-queries',
				)
				const { data } = await axios.get(url, {
					params: {
						from: this.isoDay(start),
						to: this.isoDay(today),
						limit: 100,
					},
				})
				this.rows = data?.rows || []
				this.totalQueries = data?.totalQueries || 0
				this.from = data?.from || ''
				this.to = data?.to || ''
				this.configured = Boolean(data?.configured)
				this.lastImportAt = data?.lastImportAt || ''
			} catch (e) {
				this.rows = []
				this.error =
					e?.response?.data?.error
					|| this.t('pipelinq', 'Could not load search queries.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The query rows as the table shows them, as a CSV file.
		 *
		 * @return {void}
		 */
		download() {
			const keys = [
				'query',
				'clicks',
				'impressions',
				'ctr',
				'position',
				'pages',
			]
			downloadCsv('search-queries.csv', this.sortedRows, keys)
		},

		isoDay(date) {
			return date.toISOString().slice(0, 10)
		},

		percent(ratio) {
			return `${(Number(ratio || 0) * 100).toFixed(1)}%`
		},
	},
}
</script>

<style scoped lang="scss">
.search-queries {
	box-sizing: border-box;
	width: 100%;
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.search-queries__header-actions {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	gap: 10px;
}

.search-queries__card {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 20px 22px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: 12px;
}

.search-queries__card-head {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 8px 16px;
}

.search-queries__card-title {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
	line-height: normal;
}

.search-queries__meta {
	margin: 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

.search-queries__empty {
	margin-top: 8px;
}

.search-queries__error {
	margin: 0;
	color: var(--color-error);
	font-weight: 600;
}

/* A sorted column keeps its label in the head's muted ink; the chevron marks
   the sort. */
:deep(.cn-data-table th[aria-sort] .cn-table-header__sort) {
	color: inherit;
}

:deep(.search-queries__num) {
	text-align: end;
}
</style>
