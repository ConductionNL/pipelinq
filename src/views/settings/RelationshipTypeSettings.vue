<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Relatietypen: one row per type
	     pair (Type, Omgekeerd, Tussen, Bewerken) and an add row below. -->
	<CnSettingsSection
		class="relationship-types"
		:name="t('pipelinq', 'Relationship types')"
		:description="
			t(
				'pipelinq',
				'How contacts and organisations can be linked. Each type has an inverse side, which shows on the other record.',
			)
		">
		<table class="relationship-types__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'Type') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Inverse') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Between') }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{
							t('pipelinq', 'Actions')
						}}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="pair in pairs"
					:key="pair.type.value"
					class="relationship-types__row">
					<template v-if="editing === pair.type.value">
						<td>
							<input
								ref="editLabel"
								v-model="editForm.label"
								class="relationship-types__input"
								:aria-label="t('pipelinq', 'Type')"
								@keyup.enter="saveEdit(pair)"
								@keyup.escape="cancelEdit" />
						</td>
						<td>
							<input
								v-if="!pair.type.symmetric"
								v-model="editForm.inverseLabel"
								class="relationship-types__input"
								:aria-label="t('pipelinq', 'Inverse')"
								@keyup.enter="saveEdit(pair)"
								@keyup.escape="cancelEdit" />
							<template v-else>
								{{ editForm.label }}
							</template>
						</td>
						<td>{{ betweenLabel(pair.type) }}</td>
						<td class="relationship-types__actions">
							<NcButton
								variant="primary"
								:disabled="saving || !editForm.label.trim()"
								@click="saveEdit(pair)">
								{{ t('pipelinq', 'Save') }}
							</NcButton>
							<NcButton :disabled="saving" @click="cancelEdit">
								{{ t('pipelinq', 'Cancel') }}
							</NcButton>
							<NcButton
								variant="error"
								:disabled="saving"
								@click="confirmRemove(pair)">
								{{ t('pipelinq', 'Remove') }}
							</NcButton>
						</td>
					</template>
					<template v-else>
						<td>
							<strong>{{ pair.type.label }}</strong>
						</td>
						<td>{{ pair.inverse.label }}</td>
						<td>{{ betweenLabel(pair.type) }}</td>
						<td class="relationship-types__actions">
							<NcButton variant="tertiary" @click="startEdit(pair)">
								{{ t('pipelinq', 'Edit') }}
							</NcButton>
						</td>
					</template>
				</tr>
			</tbody>
		</table>

		<div class="relationship-types__add">
			<NcTextField
				v-model="addForm.label"
				class="relationship-types__add-field"
				:label="t('pipelinq', 'Type')"
				@keyup.enter="add" />
			<NcTextField
				v-model="addForm.inverseLabel"
				class="relationship-types__add-field"
				:label="t('pipelinq', 'Inverse')"
				@keyup.enter="add" />
			<NcSelect
				v-model="addForm.between"
				class="relationship-types__add-field"
				:inputLabel="t('pipelinq', 'Between')"
				:options="betweenOptions"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false" />
			<NcButton
				class="relationship-types__add-button"
				:disabled="saving || !addForm.label.trim()"
				@click="add">
				{{ t('pipelinq', 'Add') }}
			</NcButton>
		</div>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	addRelationshipPair,
	BETWEEN_OPTIONS,
	betweenOf,
	CONFIG_KEY,
	pairProblem,
	parseRelationshipTypes,
	relabelRelationshipPair,
	relationshipTypePairs,
	removeRelationshipPair,
	serialiseRelationshipTypes,
} from '../../services/relationshipTypes.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * The relationship types an admin manages (board PqAdmin, Relatietypen).
 * The list is one app-config value; saving it writes the whole list.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */
export default {
	name: 'RelationshipTypeSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
		/**
		 * Counts the relationships stored with a type identifier.
		 * Resolves to a number.
		 */
		usageCheck: { type: Function, default: null },
	},

	emits: ['saved'],

	data() {
		return {
			types: parseRelationshipTypes(this.config?.[CONFIG_KEY]),
			editing: null,
			editForm: { label: '', inverseLabel: '' },
			addForm: { label: '', inverseLabel: '', between: 'person-person' },
			saving: false,
			error: '',
		}
	},

	computed: {
		/** @return {Array<{type: object, inverse: object}>} One row per pair. */
		pairs() {
			return relationshipTypePairs(this.types)
		},

		/** @return {Array<{id: string, label: string}>} The Tussen options, translated. */
		betweenOptions() {
			const labels = {
				'person-person': t('pipelinq', 'Person and person'),
				'person-organization': t('pipelinq', 'Person and organisation'),
				'organization-organization': t(
					'pipelinq',
					'Organisation and organisation',
				),
			}
			return BETWEEN_OPTIONS.map((option) => ({
				id: option.id,
				label: labels[option.id],
			}))
		},
	},

	watch: {
		'config.relationship_types': function (raw) {
			if (!this.saving) {
				this.types = parseRelationshipTypes(raw)
			}
		},
	},

	methods: {
		/**
		 * @param {object} type A type.
		 * @return {string} What the type connects, as the Tussen column says it.
		 */
		betweenLabel(type) {
			const option = this.betweenOptions.find((o) => o.id === betweenOf(type))
			return option ? option.label : '—'
		},

		/**
		 * @param {{type: object, inverse: object}} pair The row to edit.
		 */
		startEdit(pair) {
			this.error = ''
			this.editing = pair.type.value
			this.editForm = {
				label: pair.type.label,
				inverseLabel: pair.inverse.label,
			}
			this.$nextTick(() => this.$refs.editLabel?.[0]?.focus())
		},

		cancelEdit() {
			this.editing = null
		},

		/**
		 * Change the labels; the identifiers stay.
		 *
		 * @param {{type: object, inverse: object}} pair The row.
		 */
		async saveEdit(pair) {
			const saved = await this.store(
				relabelRelationshipPair(this.types, pair.type.value, this.editForm),
			)
			if (saved) {
				this.editing = null
			}
		},

		/**
		 * Remove a pair, refused while relationships use either side.
		 *
		 * @param {{type: object, inverse: object}} pair The row.
		 */
		async confirmRemove(pair) {
			this.error = ''
			let count = 0
			if (this.usageCheck) {
				const values = [...new Set([pair.type.value, pair.inverse.value])]
				const counts = await Promise.all(
					values.map((value) => this.usageCheck(value)),
				)
				count = counts.reduce((sum, c) => sum + (Number(c) || 0), 0)
			}
			if (count > 0) {
				this.error = n(
					'pipelinq',
					'"{name}" cannot be removed: %n relationship uses it.',
					'"{name}" cannot be removed: %n relationships use it.',
					count,
					{ name: pair.type.label },
				)
				return
			}
			if (
				!confirm(
					t('pipelinq', 'Remove the relationship type "{name}"?', {
						name: pair.type.label,
					}),
				)
			) {
				return
			}
			const saved = await this.store(
				removeRelationshipPair(this.types, pair.type.value),
			)
			if (saved) {
				this.editing = null
			}
		},

		/** Add the pair in the add row. */
		async add() {
			this.error = ''
			const problem = pairProblem(this.types, this.addForm)
			if (problem === 'empty') {
				return
			}
			if (problem === 'exists') {
				this.error = t(
					'pipelinq',
					'A relationship type with that name already exists.',
				)
				return
			}
			if (problem === 'between') {
				this.error = t('pipelinq', 'Choose what the type connects.')
				return
			}
			const saved = await this.store(
				addRelationshipPair(this.types, this.addForm),
			)
			if (saved) {
				this.addForm = {
					label: '',
					inverseLabel: '',
					between: 'person-person',
				}
			}
		},

		/**
		 * Save the whole list.
		 *
		 * @param {Array<object>} types The new list.
		 * @return {Promise<boolean>} Whether it was saved.
		 */
		async store(types) {
			this.saving = true
			this.error = ''
			const value = serialiseRelationshipTypes(types)
			try {
				const settingsStore = useSettingsStore()
				const config = await settingsStore.saveSettings({
					[CONFIG_KEY]: value,
				})
				if (!config) {
					throw new Error(settingsStore.error || '')
				}
				this.types = parseRelationshipTypes(value)
				this.$emit('saved', { [CONFIG_KEY]: value })
				return true
			} catch {
				this.error = t(
					'pipelinq',
					'The relationship types could not be saved.',
				)
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.relationship-types__table {
	border-collapse: collapse;
	width: 100%;
}

.relationship-types__table th {
	text-align: start;
	padding: 8px 12px 8px 0;
	border-bottom: 1px solid var(--color-border);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
}

.relationship-types__table td {
	padding: 10px 12px 10px 0;
	border-bottom: 1px solid var(--color-border-dark, var(--color-border));
	vertical-align: middle;
}

.relationship-types__actions {
	text-align: end;
	white-space: nowrap;
}

.relationship-types__actions > * {
	display: inline-flex;
	margin-inline-start: 4px;
}

.relationship-types__input {
	width: 100%;
	max-width: 220px;
}

.relationship-types__add {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 12px;
	margin-top: 16px;
}

.relationship-types__add-field {
	flex: 1 1 180px;
	min-width: 0;
}

.relationship-types__add-button {
	flex: 0 0 auto;
}
</style>
