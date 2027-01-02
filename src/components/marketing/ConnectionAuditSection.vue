<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2027 Conduction B.V.

  The Connection audit tab of the declared Search insight dashboard (board
  PqSearchInsights): the first rows of the stored follow audit, with Check
  again. The Connection audit page has every row.

  @spec openspec/specs/marketing/spec.md#requirement-the-search-insight-tables-are-framed-and-sort-and-filter-from-their-heads
  @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
-->
<template>
	<section
		class="connection-audit-section"
		:class="lookClass"
		data-testid="search-insight-connections">
		<div class="connection-audit-section__card-head">
			<div class="connection-audit-section__card-head--stacked">
				<h2 class="connection-audit-section__card-title">
					{{ t('pipelinq', 'Connection audit') }}
				</h2>
				<span class="connection-audit-section__card-subtitle">
					{{
						t(
							'pipelinq',
							'Clients with an account on a network we publish on',
						)
					}}
				</span>
			</div>
			<NcButton
				class="cn-button--tonal"
				variant="tertiary"
				:disabled="auditRunning"
				data-testid="search-insight-audit-rerun"
				@click="rerunAudit">
				<template #icon>
					<Refresh :size="18" />
				</template>
				{{ t('pipelinq', 'Check again') }}
			</NcButton>
		</div>
		<p v-if="auditRows.length === 0" class="connection-audit-section__meta">
			{{ t('pipelinq', 'No connections checked yet.') }}
		</p>
		<CnDataTable
			v-else
			data-testid="search-insight-audit-table"
			framed
			filterable
			localHeaders
			:columns="auditColumns"
			:rows="auditRows"
			rowKey="rowKey">
			<template #column-counterpartHandle="{ row }">
				{{ row.counterpartHandle || '—' }}
			</template>
			<template #column-network="{ row }">
				{{ networkLabel(row.network) }}
			</template>
			<template #column-weFollowThem="{ row }">
				{{ auditVerdict(row.weFollowThem) }}
			</template>
			<template #column-theyFollowUs="{ row }">
				{{ auditVerdict(row.theyFollowUs) }}
			</template>
		</CnDataTable>
	</section>
</template>

<script>
import { CnDataTable, useLook } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import {
	auditVerdict,
	CONNECTION_AUDIT_PATH,
} from '../../services/connectionAudit.js'

/** How many audit rows the tab shows; the Connection audit page has them all. */
const AUDIT_ROWS = 5

export default {
	name: 'ConnectionAuditSection',
	components: {
		CnDataTable,
		NcButton,
		Refresh,
	},

	/**
	 * The app's look class for the tab.
	 *
	 * @return {{lookClass: object}}
	 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
	 */
	setup() {
		const { lookClass } = useLook()
		return { lookClass }
	},

	data() {
		return {
			auditRows: [],
			auditRunning: false,
		}
	},

	computed: {
		/**
		 * The connection audit columns: every one sorts and filters the rows
		 * the tab holds, as board PqSearchInsights draws the heads.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/marketing/spec.md#requirement-the-search-insight-tables-are-framed-and-sort-and-filter-from-their-heads
		 */
		auditColumns() {
			return [
				{
					key: 'counterpartHandle',
					label: this.t('pipelinq', 'Username'),
					sortable: true,
				},
				{
					key: 'network',
					label: this.t('pipelinq', 'Network'),
					sortable: true,
				},
				{
					key: 'weFollowThem',
					label: this.t('pipelinq', 'We follow them'),
					sortable: true,
				},
				{
					key: 'theyFollowUs',
					label: this.t('pipelinq', 'They follow us'),
					sortable: true,
				},
				{
					key: 'reason',
					label: this.t('pipelinq', 'Reason'),
					sortable: true,
				},
			]
		},
	},

	mounted() {
		this.fetchAudit()
	},

	methods: {
		auditVerdict,

		/**
		 * The stored connection audit, or a fresh run of it.
		 *
		 * @param {boolean} refresh Re-run the audit before reading.
		 * @return {Promise<boolean>} Whether the audit answered.
		 * @spec openspec/specs/marketing/spec.md#requirement-the-search-insight-tables-are-framed-and-sort-and-filter-from-their-heads
		 */
		async fetchAudit(refresh = false) {
			try {
				const { data } = await axios.get(
					generateUrl(CONNECTION_AUDIT_PATH),
					{
						params: refresh ? { refresh: 'true' } : {},
					},
				)
				this.auditRows = (data?.rows || [])
					.slice(0, AUDIT_ROWS)
					.map((row) => ({
						...row,
						rowKey: row.id || `${row.network}:${row.counterpartHandle}`,
					}))
				return true
			} catch {
				this.auditRows = []
				return false
			}
		},

		/**
		 * Run the audit again and say how it went.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		async rerunAudit() {
			this.auditRunning = true
			const ok = await this.fetchAudit(true)
			this.auditRunning = false
			if (ok) {
				showSuccess(this.t('pipelinq', 'The connection audit ran again.'))
			} else {
				showError(this.t('pipelinq', 'Could not load the connection audit.'))
			}
		},

		/**
		 * The readable name of a network.
		 *
		 * @param {string} network The stored network key.
		 * @return {string}
		 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
		 */
		networkLabel(network) {
			const labels = {
				mastodon: 'Mastodon',
				bluesky: 'Bluesky',
				linkedin: 'LinkedIn',
				instagram: 'Instagram',
				facebook: 'Facebook',
			}
			return labels[String(network || '').toLowerCase()] || network || '—'
		},
	},
}
</script>

<style scoped lang="scss">
.connection-audit-section {
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.connection-audit-section__card-head {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 8px 16px;
}

.connection-audit-section__card-head--stacked {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 2px;
}

.connection-audit-section__card-title {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
	line-height: normal;
}

.connection-audit-section__card-subtitle {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.connection-audit-section__meta {
	margin: 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

/* A sorted column keeps its label in the head's muted ink; the chevron marks
   the sort. */
:deep(.cn-data-table th[aria-sort] .cn-table-header__sort) {
	color: inherit;
}
</style>
