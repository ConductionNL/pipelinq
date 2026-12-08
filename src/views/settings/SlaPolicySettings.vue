<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section SLA-beleid: the policies with their
	     reaction and resolution time and escalation chain, Bewerken with the
	     named change and a required reason, and the history of the policies. -->
	<CnSettingsSection
		class="sla-policies"
		:name="t('pipelinq', 'SLA policy')"
		:description="t('pipelinq', 'The targets the dashboard and the reports measure against. Per policy a reaction time, a resolution time and an escalation chain.')">
		<NcLoadingIcon v-if="loading" :size="24" />
		<p v-else-if="!configured" class="sla-policies__empty">
			{{ t('pipelinq', 'The SLA register is not configured yet.') }}
		</p>
		<p v-else-if="policies.length === 0" class="sla-policies__empty">
			{{ t('pipelinq', 'No SLA policies yet.') }}
		</p>
		<div v-else class="sla-policies__scroll">
			<table class="sla-policies__table" data-testid="sla-policies-table">
				<thead>
					<tr>
						<th scope="col">{{ t('pipelinq', 'Policy') }}</th>
						<th scope="col">{{ t('pipelinq', 'Reaction') }}</th>
						<th scope="col">{{ t('pipelinq', 'Resolution') }}</th>
						<th scope="col">{{ t('pipelinq', 'Escalation') }}</th>
						<th scope="col"><span class="hidden-visually">{{ t('pipelinq', 'Actions') }}</span></th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in rows" :key="row.id" data-testid="sla-policy-row">
						<td><strong>{{ row.name }}</strong></td>
						<td>{{ row.reaction }}</td>
						<td>{{ row.resolution }}</td>
						<td>{{ row.escalation }}</td>
						<td class="sla-policies__row-actions">
							<NcButton
								variant="tertiary"
								:disabled="saving"
								data-testid="sla-policy-edit"
								@click="startEditing(row.policy)">
								{{ t('pipelinq', 'Edit') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<form
			v-if="editing"
			class="sla-policies__form"
			:aria-label="t('pipelinq', 'Change to the SLA policy')"
			data-testid="sla-policy-form"
			@submit.prevent="save">
			<div class="sla-policies__durations">
				<div v-for="part in durationParts" :key="part.key" class="sla-policies__duration">
					<NcTextField
						v-model="form[part.key + 'Amount']"
						type="number"
						min="1"
						:data-testid="'sla-policy-' + part.key"
						:label="part.label" />
					<NcSelect
						v-model="form[part.key + 'Unit']"
						:inputLabel="t('pipelinq', 'Unit')"
						:options="unitOptions"
						:reduce="(option) => option.id"
						label="label"
						:clearable="false" />
				</div>
			</div>
			<p class="sla-policies__change" data-testid="sla-policy-change">
				{{ changeText }}
			</p>
			<NcTextField
				v-model="form.justification"
				data-testid="sla-policy-justification"
				:label="t('pipelinq', 'Reason for the change')"
				:error="reasonMissing"
				:helperText="reasonMissing ? t('pipelinq', 'A reason is required to change the SLA policy') : ''" />
			<div class="sla-policies__form-actions">
				<NcButton variant="tertiary" :disabled="saving" @click="cancel">
					{{ t('pipelinq', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="saving || changes.length === 0"
					data-testid="sla-policy-save"
					@click="save">
					{{ t('pipelinq', 'Save') }}
				</NcButton>
			</div>
		</form>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<template v-if="history.length > 0">
			<h3 class="sla-policies__history-title">
				{{ t('pipelinq', 'History of the policy') }}
			</h3>
			<ul class="sla-policies__history" data-testid="sla-policy-history">
				<li v-for="entry in history" :key="entry.key">
					{{ historyLine(entry) }}
				</li>
			</ul>
		</template>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	changeSummary,
	DURATION_UNITS,
	durationLabel,
	escalationLabel,
	historyEntries,
	parseDuration,
	policyChanges,
	reactionTarget,
	resolutionTarget,
	toDuration,
	withDurations,
} from '../../services/slaPolicies.js'

/**
 * The SLA policies and their history (board PqAdmin, SLA-beleid). Reads the
 * policies from OpenRegister; saves a change through the justification-gated
 * SLA policy API, which records it in the policy's history.
 *
 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export default {
	name: 'SlaPolicySettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
	},

	data() {
		return {
			policies: [],
			loading: false,
			saving: false,
			error: '',
			editing: null,
			attempted: false,
			form: this.emptyForm(),
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the SLA register and policy schema are set.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		configured() {
			return Boolean(this.config?.sla_register && this.config?.sla_policy_schema)
		},

		/**
		 * @return {Array<object>} The active policies in words.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		rows() {
			return this.policies
				.filter((policy) => policy.active !== false)
				.map((policy) => {
					const reaction = reactionTarget(policy)
					const resolution = resolutionTarget(policy)
					return {
						id: policy.id,
						name: policy.name,
						reaction: durationLabel(reaction?.duration, reaction?.calendar) || '–',
						resolution: durationLabel(resolution?.duration, resolution?.calendar) || '–',
						escalation: escalationLabel(policy.escalationChain),
						policy,
					}
				})
		},

		/**
		 * @return {Array<object>} The history of every policy, newest first.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		history() {
			return historyEntries(this.policies)
		},

		/**
		 * @return {Array<{key: string, label: string}>} The two durations the form edits.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		durationParts() {
			return [
				{ key: 'reaction', label: t('pipelinq', 'Reaction') },
				{ key: 'resolution', label: t('pipelinq', 'Resolution') },
			]
		},

		/**
		 * @return {Array<{id: string, label: string}>} The units a duration is edited in.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		unitOptions() {
			const labels = {
				minutes: t('pipelinq', 'minutes'),
				hours: t('pipelinq', 'hours'),
				days: t('pipelinq', 'days'),
				weeks: t('pipelinq', 'weeks'),
			}
			return DURATION_UNITS.map((id) => ({ id, label: labels[id] }))
		},

		/**
		 * @return {object|null} The policy as the form would save it.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		changed() {
			if (!this.editing) {
				return null
			}
			return withDurations(this.editing, {
				reaction: this.durationOf(this.form.reactionAmount, this.form.reactionUnit),
				resolution: this.durationOf(this.form.resolutionAmount, this.form.resolutionUnit),
			})
		},

		/**
		 * @return {Array<object>} What the form changes.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		changes() {
			return this.changed ? policyChanges(this.editing, this.changed) : []
		},

		/**
		 * @return {string} "You are changing Standaard: resolution from ... to ...".
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		changeText() {
			if (!this.editing) {
				return ''
			}
			if (this.changes.length === 0) {
				return t('pipelinq', 'Nothing changed yet.')
			}
			const calendar = (resolutionTarget(this.editing) || reactionTarget(this.editing))?.calendar || ''
			return t('pipelinq', 'You are changing {change}.', {
				change: changeSummary(this.editing.name, this.changes, calendar),
			})
		},

		/**
		 * @return {boolean} Whether a save was tried without a reason.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		reasonMissing() {
			return this.attempted && this.form.justification.trim() === ''
		},
	},

	watch: {
		configured: {
			immediate: true,
			/**
			 * Read the policies once the SLA register is known.
			 *
			 * @param {boolean} configured Whether it is.
			 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
			 */
			handler(configured) {
				if (configured) {
					this.fetchPolicies()
				}
			},
		},
	},

	methods: {
		/**
		 * @return {object} A blank form.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		emptyForm() {
			return {
				reactionAmount: '',
				reactionUnit: 'hours',
				resolutionAmount: '',
				resolutionUnit: 'hours',
				justification: '',
			}
		},

		/**
		 * @param {string|number} amount The typed amount.
		 * @param {string} unit The unit.
		 * @return {string} The ISO duration, or '' for no whole positive amount.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		durationOf(amount, unit) {
			const value = Number(amount)
			if (!Number.isInteger(value) || value < 1) {
				return ''
			}
			return toDuration(value, unit)
		},

		/**
		 * Read the policies from OpenRegister.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		async fetchPolicies() {
			this.loading = true
			this.error = ''
			try {
				const url = generateUrl('/apps/openregister/api/objects/{register}/{schema}', {
					register: this.config.sla_register,
					schema: this.config.sla_policy_schema,
				})
				const { data } = await axios.get(url, { params: { _limit: 100 } })
				const results = Array.isArray(data?.results) ? data.results : []
				this.policies = results
					.map((policy) => ({ ...policy, id: policy.id || policy['@self']?.id || policy.uuid }))
					.sort((a, b) => (a.priority ?? 100) - (b.priority ?? 100) || String(a.name).localeCompare(String(b.name)))
			} catch {
				this.error = t('pipelinq', 'The SLA policies could not be loaded.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Open the form for one policy, filled with its durations.
		 *
		 * @param {object} policy The policy.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		startEditing(policy) {
			const reaction = parseDuration(reactionTarget(policy)?.duration)
			const resolution = parseDuration(resolutionTarget(policy)?.duration)
			this.editing = policy
			this.attempted = false
			this.error = ''
			this.form = {
				reactionAmount: reaction ? String(reaction.amount) : '',
				reactionUnit: reaction?.unit || 'hours',
				resolutionAmount: resolution ? String(resolution.amount) : '',
				resolutionUnit: resolution?.unit || 'hours',
				justification: '',
			}
		},

		/**
		 * Close the form without saving.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		cancel() {
			this.editing = null
			this.attempted = false
			this.form = this.emptyForm()
		},

		/**
		 * Save the change with its reason; refused without one.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		async save() {
			if (this.saving || !this.editing || this.changes.length === 0) {
				return
			}
			this.attempted = true
			if (this.form.justification.trim() === '') {
				return
			}
			this.saving = true
			this.error = ''
			try {
				const policy = { ...this.changed, justification: this.form.justification.trim() }
				const id = policy.id
				delete policy.id
				delete policy['@self']
				delete policy.history
				await axios.put(generateUrl('/apps/pipelinq/api/sla/policies/{id}', { id }), policy)
				this.cancel()
				await this.fetchPolicies()
			} catch {
				this.error = t('pipelinq', 'The SLA policy could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * One history entry as a line: date · who · change. Reason: "…".
		 *
		 * @param {object} entry The entry.
		 * @return {string} The line.
		 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
		 */
		historyLine(entry) {
			const date = entry.at ? new Date(entry.at).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : ''
			const parts = [date, entry.actorName, entry.summary].filter(Boolean).join(' · ')
			if (!entry.justification) {
				return parts
			}
			return t('pipelinq', '{line}. Reason: "{reason}"', { line: parts, reason: entry.justification })
		},
	},
}
</script>

<style scoped>
.sla-policies__table {
	width: 100%;
	border-collapse: collapse;
	/* The admin page sets nowrap on tables; in a half-width column the rows
	   then ran under the next section and its Bewerken buttons could not be clicked. */
	white-space: normal;
}

.sla-policies__table th {
	hyphens: auto;
}

/* Too narrow a column scrolls the table inside its own card. */
.sla-policies__scroll {
	max-width: 100%;
	overflow-x: auto;
}

.sla-policies__table th,
.sla-policies__table td {
	padding: 8px 12px 8px 0;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.sla-policies__table th {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.sla-policies__row-actions {
	text-align: end;
	white-space: nowrap;
}

.sla-policies__empty {
	color: var(--color-text-maxcontrast);
}

.sla-policies__form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin-top: 16px;
	padding: 14px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
}

.sla-policies__durations {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 24px;
}

.sla-policies__duration {
	display: flex;
	align-items: flex-end;
	gap: 8px;
	flex: 1 1 260px;
	min-width: 0;
}

.sla-policies__change {
	margin: 0;
}

.sla-policies__form-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

.sla-policies__history-title {
	margin: 20px 0 0;
	font-size: var(--default-font-size);
	font-weight: bold;
}

.sla-policies__history {
	margin: 8px 0 0;
	padding-inline-start: 20px;
	color: var(--color-text-maxcontrast);
}
</style>
