<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Notitiesjablonen: one row per
	     template (Naam, Voor, Soort notitie, Bewerken / Verwijderen) and
	     "Sjabloon toevoegen" in the section header. -->
	<CnSettingsSection
		class="note-templates"
		:name="t('pipelinq', 'Note templates')"
		:description="
			t(
				'pipelinq',
				'Templates for the Templates button on a note. Each template has a name, a kind of record (or all), a kind of note and a text.',
			)
		">
		<template #actions>
			<NcButton
				data-testid="note-templates-add"
				:disabled="saving || form !== null"
				@click="startAdd">
				{{ t('pipelinq', 'Add template') }}
			</NcButton>
		</template>

		<table class="note-templates__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'Name') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'For') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Kind of note') }}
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
					v-for="template in templates"
					:key="template.id"
					class="note-templates__row"
					data-testid="note-templates-row">
					<td>
						<strong>{{ template.name }}</strong>
					</td>
					<td>{{ scopeLabel(template.for) }}</td>
					<td>{{ kindLabel(template.kind) }}</td>
					<td class="note-templates__actions">
						<NcButton
							variant="tertiary"
							:disabled="saving"
							@click="startEdit(template)">
							{{ t('pipelinq', 'Edit') }}
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="saving"
							@click="remove(template)">
							{{ t('pipelinq', 'Delete') }}
						</NcButton>
					</td>
				</tr>
				<tr v-if="templates.length === 0">
					<td colspan="4" class="note-templates__empty">
						{{
							t(
								'pipelinq',
								'No note templates. A note then starts empty.',
							)
						}}
					</td>
				</tr>
			</tbody>
		</table>

		<form
			v-if="form"
			class="note-templates__form"
			data-testid="note-templates-form"
			@submit.prevent="save">
			<strong class="note-templates__form-title">
				{{
					editingId
						? t('pipelinq', 'Edit template')
						: t('pipelinq', 'New template')
				}}
			</strong>
			<div class="note-templates__fields">
				<NcTextField
					v-model="form.name"
					class="note-templates__field"
					:label="t('pipelinq', 'Name')" />
				<NcSelect
					v-model="form.for"
					class="note-templates__field"
					:inputLabel="t('pipelinq', 'For')"
					:options="scopeOptions"
					:reduce="(option) => option.id"
					label="label"
					:clearable="false" />
				<NcSelect
					v-model="form.kind"
					class="note-templates__field"
					:inputLabel="t('pipelinq', 'Kind of note')"
					:options="kindOptions"
					:reduce="(option) => option.id"
					label="label"
					:clearable="false" />
			</div>
			<NcTextArea
				v-model="form.body"
				class="note-templates__body"
				:label="t('pipelinq', 'Text')"
				:helperText="
					t(
						'pipelinq',
						'Put what the colleague fills in between square brackets, such as [name].',
					)
				"
				rows="5" />
			<div class="note-templates__form-actions">
				<NcButton type="submit" variant="primary" :disabled="saving">
					{{ t('pipelinq', 'Save') }}
				</NcButton>
				<NcButton :disabled="saving" @click="cancel">
					{{ t('pipelinq', 'Cancel') }}
				</NcButton>
			</div>
		</form>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import {
	addNoteTemplate,
	CONFIG_KEY,
	parseNoteTemplates,
	removeNoteTemplate,
	serialiseNoteTemplates,
	templateProblem,
	updateNoteTemplate,
} from '../../services/noteTemplates.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * The note templates an admin manages (board PqAdmin, Notitiesjablonen).
 * The list is one app-config value; saving it writes the whole list. The
 * notes cards on a lead and a client read it through /api/note-templates.
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */
export default {
	name: 'NoteTemplateSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
	},

	emits: ['saved'],

	data() {
		return {
			templates: parseNoteTemplates(this.config?.[CONFIG_KEY]),
			form: null,
			editingId: null,
			saving: false,
			error: '',
		}
	},

	computed: {
		/** @return {Array<{id: string, label: string}>} The Voor options, translated. */
		scopeOptions() {
			return [
				{ id: 'all', label: t('pipelinq', 'All') },
				{ id: 'client', label: t('pipelinq', 'Client') },
				{ id: 'lead', label: t('pipelinq', 'Lead') },
			]
		},

		/** @return {Array<{id: string, label: string}>} The Soort notitie options, translated. */
		kindOptions() {
			return [
				{ id: 'note', label: t('pipelinq', 'Written note') },
				{ id: 'call', label: t('pipelinq', 'Conversation') },
				{ id: 'email', label: t('pipelinq', 'Email') },
				{ id: 'meeting', label: t('pipelinq', 'Meeting') },
			]
		},
	},

	watch: {
		'config.note_templates': function (raw) {
			if (!this.saving) {
				this.templates = parseNoteTemplates(raw)
			}
		},
	},

	methods: {
		/**
		 * @param {string} id A record kind.
		 * @return {string} Its label.
		 */
		scopeLabel(id) {
			return this.scopeOptions.find((option) => option.id === id)?.label || id
		},

		/**
		 * @param {string} id A note kind.
		 * @return {string} Its label.
		 */
		kindLabel(id) {
			return this.kindOptions.find((option) => option.id === id)?.label || id
		},

		startAdd() {
			this.error = ''
			this.editingId = null
			this.form = { name: '', for: 'all', kind: 'note', body: '' }
		},

		/**
		 * @param {object} template The template to edit.
		 */
		startEdit(template) {
			this.error = ''
			this.editingId = template.id
			this.form = {
				name: template.name,
				for: template.for,
				kind: template.kind,
				body: template.body,
			}
		},

		cancel() {
			this.form = null
			this.editingId = null
			this.error = ''
		},

		/** Store the form as a new template or over the one being edited. */
		async save() {
			const problem = templateProblem(
				this.templates,
				this.form,
				this.editingId,
			)
			if (problem !== '') {
				this.error = {
					name: t('pipelinq', 'Give the template a name.'),
					body: t('pipelinq', 'Give the template a text.'),
					exists: t(
						'pipelinq',
						'A template with that name already exists.',
					),
				}[problem]
				return
			}
			const next = this.editingId
				? updateNoteTemplate(this.templates, this.editingId, this.form)
				: addNoteTemplate(this.templates, this.form)
			if (await this.store(next)) {
				this.cancel()
			}
		},

		/**
		 * Delete a template after the admin confirmed it.
		 *
		 * @param {object} template The template.
		 */
		async remove(template) {
			this.error = ''
			if (
				!confirm(
					t('pipelinq', 'Delete the note template "{name}"?', {
						name: template.name,
					}),
				)
			) {
				return
			}
			if (
				(await this.store(removeNoteTemplate(this.templates, template.id)))
				&& this.editingId === template.id
			) {
				this.cancel()
			}
		},

		/**
		 * Save the whole list.
		 *
		 * @param {Array<object>} templates The new list.
		 * @return {Promise<boolean>} Whether it was saved.
		 */
		async store(templates) {
			this.saving = true
			this.error = ''
			const value = serialiseNoteTemplates(templates)
			try {
				const settingsStore = useSettingsStore()
				const config = await settingsStore.saveSettings({
					[CONFIG_KEY]: value,
				})
				if (!config) {
					throw new Error(settingsStore.error || '')
				}
				this.templates = parseNoteTemplates(value)
				this.$emit('saved', { [CONFIG_KEY]: value })
				return true
			} catch {
				this.error = t('pipelinq', 'The note templates could not be saved.')
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.note-templates__table {
	border-collapse: collapse;
	width: 100%;
}

.note-templates__table th {
	text-align: start;
	padding: 8px 12px 8px 0;
	border-bottom: 1px solid var(--color-border);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
}

.note-templates__table td {
	padding: 10px 12px 10px 0;
	border-bottom: 1px solid var(--color-border-dark, var(--color-border));
	vertical-align: middle;
}

.note-templates__actions {
	text-align: end;
	white-space: nowrap;
}

.note-templates__actions > * {
	display: inline-flex;
	margin-inline-start: 4px;
}

.note-templates__empty {
	color: var(--color-text-maxcontrast);
}

.note-templates__form {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-top: 16px;
}

.note-templates__fields {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 12px;
}

.note-templates__field {
	flex: 1 1 180px;
	min-width: 0;
}

.note-templates__form-actions {
	display: flex;
	gap: 8px;
}
</style>
