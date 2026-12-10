<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<CnSettingsSection :name="name" :description="description">
		<!-- Board PqAdmin, Algemeen, the template sections (Taaksjablonen,
		     Verzoeksjablonen): the templates in a table (Sjabloon, Vult in,
		     Bewerken/Verwijderen), one form to add or edit, and a delete that asks
		     first. Each template is an OpenRegister record template of one
		     pipelinq schema, offered on that schema's create form. -->
		<template #actions>
			<NcButton variant="secondary" :disabled="saving" @click="startAdding">
				{{ t('pipelinq', 'Add template') }}
			</NcButton>
		</template>

		<!-- A narrow card scrolls the table sideways rather than hiding the
		     Edit and Delete buttons past its edge. -->
		<div v-if="templates.length > 0" class="record-templates__scroll">
			<table class="record-templates__table">
				<thead>
					<tr>
						<th v-for="column in columns" :key="column.id" scope="col">
							<span :class="{ 'hidden-visually': column.hidden }">{{ column.label }}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="template in templates" :key="idOf(template)" class="record-templates__row">
						<th scope="row">
							{{ template.name }}
						</th>
						<td v-for="column in cells" :key="column.id">
							{{ column.text(template) }}
						</td>
						<td>
							<!-- The flex box sits inside the cell: a flex td drops out of
							     the table layout and its border floats mid-row. -->
							<div class="record-templates__actions">
								<NcButton
									v-for="action in rowActions"
									:key="action.id"
									variant="tertiary"
									:disabled="saving"
									@click="action.run(template)">
									{{ action.label }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<p v-else-if="!loading" class="record-templates__empty">
			{{ emptyText }}
		</p>

		<form
			class="record-templates__form"
			:aria-label="editing ? t('pipelinq', 'Edit template') : t('pipelinq', 'Add template')"
			@submit.prevent>
			<NcTextField
				ref="name"
				v-model="form.name"
				:data-testid="`${testidPrefix}-name`"
				class="record-templates__field"
				:label="t('pipelinq', 'Name')" />
			<template v-for="field in fields" :key="field.key">
				<NcSelect
					v-if="field.options"
					v-model="form[field.key]"
					:data-testid="`${testidPrefix}-${field.testid || field.key}`"
					class="record-templates__field"
					:inputLabel="field.label"
					:options="field.options"
					:reduce="(option) => option.id"
					label="label" />
				<NcTextField
					v-else
					v-model="form[field.key]"
					:data-testid="`${testidPrefix}-${field.testid || field.key}`"
					class="record-templates__field record-templates__field--wide"
					:label="field.label" />
			</template>
			<NcButton
				variant="primary"
				:data-testid="`${testidPrefix}-submit`"
				:disabled="saving || problem !== ''"
				@click="submit">
				{{ editing ? t('pipelinq', 'Save template') : t('pipelinq', 'Add template') }}
			</NcButton>
			<NcButton v-if="editing" :disabled="saving" @click="startAdding">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
		</form>
		<p v-if="problem && form.name.trim() !== ''" class="record-templates__problem" role="alert">
			{{ problemText(problem) }}
		</p>

		<NcNoteCard v-if="error || message" :type="error ? 'error' : 'success'">
			{{ error || message }}
		</NcNoteCard>

		<AdminDeleteConfirm
			v-if="removing"
			:title="t('pipelinq', 'Delete template')"
			:question="deleteQuestion(removing.name)"
			:confirmTestid="`${testidPrefix}-confirm-delete`"
			:busy="saving"
			@confirm="remove"
			@cancel="removing = null" />
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import AdminDeleteConfirm from './AdminDeleteConfirm.vue'
import * as records from '../../services/recordTemplateAdmin.js'

/**
 * The record templates of one pipelinq schema an admin keeps (board PqAdmin,
 * Taaksjablonen and Verzoeksjablonen). Each is an OpenRegister record
 * template, saved public, which the schema's create form offers. The kind of
 * template gives its words and its fields.
 *
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export default {
	name: 'RecordTemplateSection',
	components: {
		AdminDeleteConfirm,
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The section's heading, in the reader's language. */
		name: { type: String, required: true },
		/** The line under the heading. */
		description: { type: String, default: '' },
		/** What the section says without templates. */
		emptyText: { type: String, required: true },
		/** The register and schema of the templates (`{register, schema}`). */
		source: { type: Object, required: true },
		/**
		 * The fields a template fills: `{key, label, options?, testid?, max?,
		 * tooLong?, allowed?, notAllowed?, pattern?, invalid?, toForm?, toValue?}`;
		 * with options a select, else text.
		 */
		fields: { type: Array, required: true },
		/**
		 * The columns after the name, as the board draws them: `{id, label,
		 * text(template)}`, each a template's values in words.
		 */
		cells: { type: Array, required: true },
		/** The heading of the name column. */
		nameHeader: { type: String, default: '' },
		/** The delete question for a template's name. */
		deleteQuestion: { type: Function, required: true },
		/** A problem in the reader's language (the kind's own problems). */
		translateProblem: { type: Function, default: (problem) => problem },
		/** The start of every data-testid in the section. */
		testidPrefix: { type: String, default: 'record-template' },
	},

	emits: ['loaded'],

	data() {
		// What OpenRegister answered, the form, and its state.
		return { templates: [], form: records.formOf(null, this.fields), editing: null, removing: null, loading: true, saving: false, message: '', error: '' }
	},

	computed: {
		/**
		 * @return {Array<{id: string, label: string, hidden: boolean}>} The table's columns, as board PqAdmin draws them.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		columns() {
			return [
				{ id: 'name', label: this.nameHeader || t('pipelinq', 'Template'), hidden: false },
				...this.cells.map((cell) => ({ id: cell.id, label: cell.label, hidden: false })),
				{ id: 'actions', label: t('pipelinq', 'Actions'), hidden: true },
			]
		},

		/**
		 * @return {Array<{id: string, label: string, run: Function}>} Edit and Delete on a row.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		rowActions() {
			return [
				{ id: 'edit', label: t('pipelinq', 'Edit'), run: this.startEdit },
				{ id: 'delete', label: t('pipelinq', 'Delete'), run: this.askRemove },
			]
		},

		/**
		 * @return {string} The first problem with the form, untranslated ('' when none).
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		problem() {
			return records.templateProblem(this.form, this.fields)
		},
	},

	/**
	 * Read the templates when the section opens.
	 *
	 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
	 */
	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the templates of the section's register and schema.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(records.templatesUrl(), { params: { register: this.source.register, schema: this.source.schema } })
				this.templates = records.templatesOf(data, this.source)
				/** @event loaded The templates as read, so a kind can add what it counts per template. */
				this.$emit('loaded', this.templates)
			} catch {
				this.error = t('pipelinq', 'The templates could not be read.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {object} template A stored template.
		 * @return {string} Its id.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		idOf(template) {
			return records.templateId(template)
		},

		/**
		 * @param {string} problem A problem as the checks name it.
		 * @return {string} The problem in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		problemText(problem) {
			const texts = {
				'Give the template a name of at most 255 characters.': t('pipelinq', 'Give the template a name of at most 255 characters.'),
				'A template fills in at least one field.': t('pipelinq', 'A template fills in at least one field.'),
			}
			return texts[problem] ?? this.translateProblem(problem)
		},

		/**
		 * Empty the form for a new template and put the cursor in the name.
		 *
		 * @return {void}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		startAdding() {
			this.editing = null
			this.form = records.formOf(null, this.fields)
			this.$nextTick(() => this.$refs.name?.focus?.())
		},

		/**
		 * Load a template into the form.
		 *
		 * @param {object} template A stored template.
		 * @return {void}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		startEdit(template) {
			this.editing = records.templateId(template)
			this.form = records.formOf(template, this.fields)
			this.removing = null
			this.$nextTick(() => this.$refs.name?.focus?.())
		},

		/**
		 * Add or save the template in the form.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async submit() {
			if (this.problem !== '' || this.saving) {
				return
			}
			this.saving = true
			this.error = ''
			this.message = ''
			try {
				const body = records.templateToSave(this.form, this.source, this.fields)
				if (this.editing) {
					await axios.put(records.templatesUrl(this.editing), body)
				} else {
					await axios.post(records.templatesUrl(), body)
				}
				this.message = t('pipelinq', 'Template "{name}" saved.', { name: body.name })
				this.startAdding()
				await this.load()
			} catch {
				this.error = t('pipelinq', 'The template could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Ask before deleting.
		 *
		 * @param {object} template A stored template.
		 * @return {void}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		askRemove(template) {
			this.removing = template
			this.error = ''
		},

		/**
		 * Delete the template the confirmation names.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async remove() {
			const template = this.removing
			this.saving = true
			this.error = ''
			try {
				await axios.delete(records.templatesUrl(records.templateId(template)))
				this.message = t('pipelinq', 'Template "{name}" deleted.', { name: template.name })
				this.removing = null
				if (this.editing === records.templateId(template)) {
					this.startAdding()
				}
				await this.load()
			} catch {
				this.error = t('pipelinq', 'The template could not be deleted.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
/* The settings page around it sets white-space: nowrap; without wrapping a
   long name or what a template fills in pushes the table past its card and
   the Edit and Delete buttons end up outside it. */
.record-templates__scroll {
	overflow-x: auto;
	margin-bottom: 16px;
}

.record-templates__table {
	width: 100%;
	border-collapse: collapse;
	white-space: normal;
}

.record-templates__table tbody th,
.record-templates__table td {
	overflow-wrap: anywhere;
}

.record-templates__table th,
.record-templates__table td {
	text-align: start;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.record-templates__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	justify-content: flex-end;
}

.record-templates__form {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-end;
}

.record-templates__field {
	flex: 1 1 180px;
	max-width: 260px;
}

.record-templates__field--wide {
	max-width: 420px;
}

.record-templates__problem {
	color: var(--color-error-text);
	margin-top: 4px;
}

.record-templates__empty {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
}
</style>
