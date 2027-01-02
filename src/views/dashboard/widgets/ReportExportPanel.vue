<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  Report export card on the operational dashboard (openspec/specs/dashboard,
  REQ-DASH-020 / REQ-DASH-021), as the PqOperations board draws it: one line
  of explanation and a CSV and a PDF button. Both export the dashboard's
  figures for the period chosen at the top of the page, as the report engine
  writes them (the customer-360 template, GET /api/analytics/export).
-->
<template>
	<div class="report-export">
		<span class="report-export__text">
			{{ t('pipelinq', 'Export these figures for the chosen period.') }}
		</span>
		<div class="report-export__buttons">
			<NcButton
				variant="secondary"
				class="report-export__button"
				:disabled="busy"
				@click="exportFile('csv')">
				<template #icon>
					<TrayArrowDown :size="16" />
				</template>
				CSV
			</NcButton>
			<NcButton
				variant="secondary"
				class="report-export__button"
				:disabled="busy"
				@click="exportFile('pdf')">
				<template #icon>
					<TrayArrowDown :size="16" />
				</template>
				PDF
			</NcButton>
		</div>
		<p v-if="error" class="report-export__error" role="alert">
			{{ error }}
		</p>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import { unref } from 'vue'
import TrayArrowDown from 'vue-material-design-icons/TrayArrowDown.vue'
import { rangeToPeriod } from '../../../services/analyticsPeriod.js'
import { downloadBlob } from '../../../services/csvExport.js'

/**
 * ReportExportPanel: the dashboard's figures as a CSV or PDF the report engine writes.
 *
 * @spec openspec/specs/dashboard/spec.md
 */
export default {
	name: 'ReportExportPanel',
	components: {
		NcButton,
		TrayArrowDown,
	},

	inject: {
		cnDashboardDateRange: { default: null },
	},

	data() {
		return {
			busy: false,
			error: null,
		}
	},

	computed: {
		/**
		 * The analytics period of the dashboard's chosen range.
		 *
		 * @return {string} week | month | quarter | year.
		 * @spec openspec/specs/dashboard/spec.md
		 */
		period() {
			return rangeToPeriod(unref(this.cnDashboardDateRange) || null)
		},
	},

	methods: {
		/**
		 * Ask the engine for the report of the chosen period and save it.
		 *
		 * @param {string} format csv or pdf.
		 * @spec openspec/specs/dashboard/spec.md
		 */
		async exportFile(format) {
			this.busy = true
			this.error = null
			try {
				downloadBlob(
					`pipelinq-report-${this.period}.${format}`,
					await this.fetchReport(format),
				)
			} catch {
				this.error = this.t('pipelinq', 'The report could not be exported.')
			} finally {
				this.busy = false
			}
		},

		/**
		 * Read the engine's file for the chosen period.
		 *
		 * @param {string} format csv or pdf.
		 * @return {Promise<Blob>} The file.
		 * @spec openspec/specs/dashboard/spec.md
		 */
		async fetchReport(format) {
			const { data } = await axios.get(
				generateUrl('/apps/pipelinq/api/analytics/export'),
				{ params: { period: this.period, format }, responseType: 'blob' },
			)
			return data
		},
	},
}
</script>

<style scoped>
.report-export {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 0 var(--cn-board-dashboard-card-inset, 22px) 20px;
}

.report-export__text {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

.report-export__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.report-export__button.button-vue.button-vue {
	--button-padding: 14px;
	min-height: 34px;
	height: 34px;
}

.report-export__error {
	margin: 0;
	color: var(--color-error-text);
}
</style>
