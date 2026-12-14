<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Schattingsschalen: per set its scope,
	     name, values and status, with Activate or Turn off; one active set
	     per scope. -->
	<CnSettingsSection
		class="estimation-scales"
		:name="t('pipelinq', 'Estimation scales')"
		:description="
			t(
				'pipelinq',
				'What a project or task is estimated with. Exactly one set is active per scope.',
			)
		">
		<template #actions>
			<NcButton variant="secondary" :disabled="adding" @click="startAdding">
				{{ t('pipelinq', 'Add set') }}
			</NcButton>
		</template>

		<div v-if="adding" class="estimation-scales__add">
			<NcTextField
				v-model="addForm.scope"
				class="estimation-scales__add-field"
				:label="t('pipelinq', 'Scope')" />
			<NcTextField
				v-model="addForm.name"
				class="estimation-scales__add-field"
				:label="t('pipelinq', 'Set')" />
			<NcTextField
				v-model="addForm.values"
				class="estimation-scales__add-field"
				:label="t('pipelinq', 'Values, separated by commas')"
				@keyup.enter="saveNew" />
			<AddRowActions
				:saving="saving"
				:canAdd="canSave"
				@add="saveNew"
				@cancel="adding = false" />
		</div>

		<NcLoadingIcon v-if="loading" :size="24" />
		<p v-else-if="scales.length === 0" class="estimation-scales__empty">
			{{ t('pipelinq', 'No estimation scales yet.') }}
		</p>
		<table v-else class="estimation-scales__table">
			<thead>
				<tr>
					<th scope="col">{{ t('pipelinq', 'Scope') }}</th>
					<th scope="col">{{ t('pipelinq', 'Set') }}</th>
					<th scope="col">{{ t('pipelinq', 'Values') }}</th>
					<th scope="col">{{ t('pipelinq', 'Status') }}</th>
					<th scope="col">
						<span class="hidden-visually">{{
							t('pipelinq', 'Actions')
						}}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="scale in scales"
					:key="scale.id"
					class="estimation-scales__row">
					<td>{{ scopeLabel(scale.scope) }}</td>
					<td>
						<strong>{{ scale.name }}</strong>
					</td>
					<td class="estimation-scales__muted">
						{{ valuesLabel(scale.points) }}
					</td>
					<td :class="{ 'estimation-scales__muted': !scale.active }">
						{{
							scale.active
								? t('pipelinq', 'Active')
								: t('pipelinq', 'Not active')
						}}
					</td>
					<td class="estimation-scales__actions">
						<NcButton
							variant="tertiary"
							:disabled="saving"
							@click="toggle(scale)">
							{{
								scale.active
									? t('pipelinq', 'Turn off')
									: t('pipelinq', 'Activate')
							}}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>

		<NcNoteCard v-if="refusal" type="warning">
			{{ refusal }}
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard, NcTextField } from '@nextcloud/vue'
import AddRowActions from '../../components/settings/AddRowActions.vue'

const BASE = '/apps/pipelinq/api/settings/estimation-scales'

/**
 * The estimation scales (board PqAdmin, Schattingsschalen). The server
 * refuses a second active set in one scope; this card says which set to
 * turn off first.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */
export default {
	name: 'EstimationScaleSettings',
	components: {
		AddRowActions,
		CnSettingsSection,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcTextField,
	},

	data() {
		return {
			scales: [],
			loading: false,
			saving: false,
			adding: false,
			addForm: { scope: '', name: '', values: '' },
			refusal: '',
			error: '',
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the add row has a scope, a name and a value.
		 *
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		canSave() {
			return (
				[this.addForm.scope, this.addForm.name].every((v) => v.trim() !== '')
				&& this.addForm.values.split(',').some((v) => v.trim() !== '')
			)
		},
	},

	mounted() {
		this.fetchScales()
	},

	methods: {
		/**
		 * Read every set.
		 *
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		async fetchScales() {
			this.loading = true
			try {
				const { data } = await axios.get(generateUrl(BASE))
				this.scales = Array.isArray(data?.scales) ? data.scales : []
			} catch {
				this.error = t(
					'pipelinq',
					'The estimation scales could not be loaded.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {string} scope The stored scope.
		 * @return {string} `instance` in words, anything else as typed.
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		scopeLabel(scope) {
			return scope === 'instance' ? t('pipelinq', 'Whole instance') : scope
		},

		/**
		 * The values as the board writes them: a short ladder in full, a long
		 * one as its ends ("1 to 40").
		 *
		 * @param {Array<{label: string}>} points The ladder.
		 * @return {string}
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		valuesLabel(points) {
			const labels = (points || []).map((p) => p.label)
			if (labels.length > 8) {
				return t('pipelinq', '{first} to {last}', {
					first: labels[0],
					last: labels[labels.length - 1],
				})
			}
			return labels.join(', ')
		},

		/**
		 * Open an empty add row.
		 *
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		startAdding() {
			this.error = ''
			this.refusal = ''
			this.addForm = { scope: '', name: '', values: '' }
			this.adding = true
		},

		/**
		 * Add the set in the add row; it starts not active.
		 *
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
		 */
		async saveNew() {
			if (!this.canSave) return
			this.saving = true
			this.error = ''
			try {
				await axios.post(generateUrl(BASE), {
					name: this.addForm.name.trim(),
					scope: this.addForm.scope.trim(),
					values: this.addForm.values,
				})
				this.adding = false
				await this.fetchScales()
			} catch {
				this.error = t('pipelinq', 'The set could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Activate or turn off a set. A refusal names the set to turn off first.
		 *
		 * @param {{id: string, name: string, scope: string, active: boolean}} scale The set.
		 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-estimation-scale-shall-be-administered-with-one-active-set-per-scope-req-prj-004
		 */
		async toggle(scale) {
			this.saving = true
			this.error = ''
			this.refusal = ''
			try {
				await axios.put(
					generateUrl(`${BASE}/{id}/active`, { id: scale.id }),
					{ active: !scale.active },
				)
				await this.fetchScales()
			} catch (e) {
				if (e?.response?.status === 409) {
					this.refusal = t(
						'pipelinq',
						'One set is active per scope. Turn {active} off first to activate {set} for {scope}.',
						{
							active:
								e.response.data?.blocking
								|| t('pipelinq', 'the active set'),
							set: scale.name,
							scope: this.scopeLabel(scale.scope),
						},
					)
				} else {
					this.error = t('pipelinq', 'The set could not be saved.')
				}
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.estimation-scales__add {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 12px;
	margin-bottom: 12px;
}

.estimation-scales__add-field {
	flex: 1 1 180px;
	min-width: 0;
}

.estimation-scales__table {
	width: 100%;
	border-collapse: collapse;
}

.estimation-scales__table th {
	text-align: start;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
	padding: 6px 8px 6px 0;
}

.estimation-scales__row td {
	padding: 8px 8px 8px 0;
	border-top: 1px solid var(--color-border);
}

.estimation-scales__muted,
.estimation-scales__empty {
	color: var(--color-text-maxcontrast);
}

.estimation-scales__actions {
	text-align: end;
}
</style>
