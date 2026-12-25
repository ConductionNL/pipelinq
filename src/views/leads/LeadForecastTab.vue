<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -->
<template>
	<div class="lead-forecast-tab">
		<div class="lead-forecast-tab__row">
			<NcSelect
				v-model="selected"
				inputId="forecast-category-select"
				labelOutside
				:ariaLabelCombobox="t('pipelinq', 'Forecast category')"
				:options="categoryOptions"
				label="label"
				:disabled="locked"
				:clearable="false"
				@update:modelValue="onChange" />
			<span
				v-if="locked"
				class="lead-forecast-tab__lock"
				:title="
					t('pipelinq', 'Reopen the deal to change the forecast category')
				">
				🔒
			</span>
		</div>

		<NcNoteCard v-if="errorMessage" type="error">
			{{ errorMessage }}
		</NcNoteCard>

		<div v-if="justification" class="lead-forecast-tab__justification">
			<strong>{{ t('pipelinq', 'Commit justification') }}:</strong>
			<p>{{ justification }}</p>
		</div>

		<section v-if="history.length" class="lead-forecast-tab__history">
			<h4 class="lead-forecast-tab__history-title">
				{{ t('pipelinq', 'Category history') }}
			</h4>
			<ul>
				<li
					v-for="(entry, index) in history"
					:key="`${entry.timestamp}-${index}`">
					<span class="lead-forecast-tab__change">
						{{
							entry.from
								? `${categoryLabel(entry.from)} → ${categoryLabel(entry.to)}`
								: categoryLabel(entry.to)
						}}
					</span>
					<span class="lead-forecast-tab__meta">
						{{ formatWhen(entry.timestamp)
						}}<template v-if="entry.by"> · {{ entry.by }}</template>
					</span>
				</li>
			</ul>
		</section>

		<CommitJustificationModal
			v-if="showJustification"
			:initialReason="justification"
			@close="cancelJustification"
			@save="confirmJustification" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'
import { NcNoteCard, NcSelect } from '@nextcloud/vue'
import CommitJustificationModal from '../../modals/CommitJustificationModal.vue'
import { PAGE_REFRESH_CHANNEL } from '../../services/pageRefreshOnCreate.js'

const CLOSED = ['closed_won', 'closed_lost']
const COMMIT_THRESHOLD = 50000

export default {
	name: 'LeadForecastTab',
	components: { NcNoteCard, NcSelect, CommitJustificationModal },
	props: {
		// The lead object provided by the detail renderer slot.
		objectData: {
			type: Object,
			default: () => ({}),
		},

		// The lead's id. With it the tab saves a change itself and reads the
		// category history from the lead's audit trail (REQ-FRC-001-03/04).
		leadId: {
			type: String,
			default: '',
		},
	},

	emits: ['update'],
	data() {
		const current = this.objectData?.forecast_category || 'pipeline'
		return {
			selected: this.toOption(current),
			pending: null,
			justification: this.objectData?.commit_justification || '',
			showJustification: false,
			errorMessage: '',
			history: this.objectData?.forecast_category_history || [],
		}
	},

	computed: {
		categoryOptions() {
			return [
				{ id: 'commit', label: t('pipelinq', 'Commit') },
				{ id: 'best_case', label: t('pipelinq', 'Best-case') },
				{ id: 'pipeline', label: t('pipelinq', 'Pipeline') },
				{ id: 'omitted', label: t('pipelinq', 'Omitted') },
				{ id: 'closed_won', label: t('pipelinq', 'Closed Won') },
				{ id: 'closed_lost', label: t('pipelinq', 'Closed Lost') },
			]
		},

		locked() {
			return CLOSED.includes(this.objectData?.forecast_category)
		},

		dealValue() {
			return Number(this.objectData?.value || 0)
		},
	},

	mounted() {
		this.loadHistory()
	},

	methods: {
		toOption(id) {
			return { id, label: this.categoryLabel(id) }
		},

		formatWhen(value) {
			const date = new Date(value)
			return Number.isNaN(date.getTime())
				? String(value || '')
				: date.toLocaleString(undefined, {
						dateStyle: 'medium',
						timeStyle: 'short',
					})
		},

		categoryLabel(id) {
			const map = {
				commit: t('pipelinq', 'Commit'),
				best_case: t('pipelinq', 'Best-case'),
				pipeline: t('pipelinq', 'Pipeline'),
				omitted: t('pipelinq', 'Omitted'),
				closed_won: t('pipelinq', 'Closed Won'),
				closed_lost: t('pipelinq', 'Closed Lost'),
			}
			return map[id] || id
		},

		onChange(option) {
			this.errorMessage = ''
			const id = option?.id
			if (!id) {
				return
			}
			if (
				id === 'commit'
				&& this.dealValue > COMMIT_THRESHOLD
				&& this.justification.trim().length < 10
			) {
				this.pending = id
				this.showJustification = true
				return
			}
			this.persist(id, this.justification)
		},

		confirmJustification(reason) {
			this.justification = reason
			this.showJustification = false
			this.persist(this.pending || 'commit', reason)
			this.pending = null
		},

		cancelJustification() {
			this.showJustification = false
			this.pending = null
			// Revert the selector to the persisted value.
			this.selected = this.toOption(
				this.objectData?.forecast_category || 'pipeline',
			)
		},

		persist(category, justification) {
			const change = {
				forecast_category: category,
				commit_justification: justification,
			}
			this.$emit('update', change)
			if (this.leadId) {
				return this.save(change)
			}
			return Promise.resolve(false)
		},

		/**
		 * Write the category onto the lead. The deal listeners re-decide it
		 * after the write (a closed deal, an unjustified large commit), so the
		 * page is refreshed to show what was kept.
		 *
		 * @param {object} change The category and justification.
		 * @return {Promise<boolean>} Whether it was saved.
		 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#requirement-forecast-category-field-on-deal-req-frc-001
		 */
		async save(change) {
			this.errorMessage = ''
			try {
				await axios.patch(
					generateUrl(
						`/apps/openregister/api/objects/pipelinq/lead/${encodeURIComponent(this.leadId)}`,
					),
					change,
				)
				emit(PAGE_REFRESH_CHANNEL, {})
				await this.loadHistory()
				return true
			} catch (error) {
				this.errorMessage =
					error?.response?.data?.detail
					|| error?.response?.data?.message
					|| t('pipelinq', 'The forecast category could not be saved.')
				this.selected = this.toOption(
					this.objectData?.forecast_category || 'pipeline',
				)
				return false
			}
		},

		/**
		 * The category changes from the lead's audit trail, newest first: when,
		 * from, to and who (REQ-FRC-001-04). Leaves the history as it is when
		 * the trail cannot be read.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#requirement-forecast-category-field-on-deal-req-frc-001
		 */
		async loadHistory() {
			if (!this.leadId) {
				return
			}
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/openregister/api/objects/pipelinq/lead/${encodeURIComponent(this.leadId)}/audit-trails`,
					),
					{ params: { _limit: 200 } },
				)
				const entries = Array.isArray(data?.results)
					? data.results
					: Array.isArray(data)
						? data
						: []
				this.history = entries
					.filter((entry) => entry?.changed?.forecast_category)
					.map((entry) => ({
						timestamp: entry.created,
						from: entry.changed.forecast_category.old,
						to: entry.changed.forecast_category.new,
						by: entry.userName || entry.user || '',
					}))
			} catch {
				// The trail is a read-only extra; the selector works without it.
			}
		},
	},
}
</script>

<style scoped>
.lead-forecast-tab {
	padding: 12px 0;
}

.lead-forecast-tab__row {
	display: flex;
	align-items: center;
	gap: 8px;
}

.lead-forecast-tab__lock {
	font-size: 1.2em;
	cursor: help;
}

.lead-forecast-tab__justification {
	margin-top: 12px;
}

.lead-forecast-tab__history {
	margin-top: 16px;
}

.lead-forecast-tab__history-title {
	margin: 0 0 4px;
	font-size: var(--default-font-size);
	font-weight: bold;
}

.lead-forecast-tab__history ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.lead-forecast-tab__history li {
	display: flex;
	flex-direction: column;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.lead-forecast-tab__meta {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}
</style>
