<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Taaksjablonen: the templates in a
	     table (Sjabloon, Vult in, Bewerken/Verwijderen), one form to add or
	     edit, and a delete that asks first. Each template is an OpenRegister
	     record template of pipelinq's crmTask, offered on the Tasks page's
	     create dialog. -->
	<CnSettingsSection
		class="task-templates"
		:name="t('pipelinq', 'Task templates')"
		:description="t('pipelinq', 'Fill in the task form in advance for callback requests. Agents choose a template on the task and may change every field.')">
		<template #actions>
			<NcButton variant="secondary" :disabled="saving" @click="startAdding">
				{{ t('pipelinq', 'Add template') }}
			</NcButton>
		</template>

		<table v-if="templates.length > 0" class="task-templates__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'Template') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Fills in') }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{ t('pipelinq', 'Actions') }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="template in templates" :key="idOf(template)" class="task-templates__row">
					<td><strong>{{ template.name }}</strong></td>
					<td>{{ fillsText(template) }}</td>
					<td class="task-templates__actions">
						<NcButton variant="tertiary" :disabled="saving" @click="startEdit(template)">
							{{ t('pipelinq', 'Edit') }}
						</NcButton>
						<NcButton variant="tertiary" :disabled="saving" @click="askRemove(template)">
							{{ t('pipelinq', 'Delete') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
		<p v-else-if="!loading" class="task-templates__empty">
			{{ t('pipelinq', 'No task templates yet.') }}
		</p>

		<form
			class="task-templates__form"
			:aria-label="editing ? t('pipelinq', 'Edit task template') : t('pipelinq', 'Add task template')"
			@submit.prevent>
			<NcTextField
				ref="name"
				v-model="form.name"
				data-testid="task-template-name"
				class="task-templates__field"
				:label="t('pipelinq', 'Name')" />
			<NcTextField
				v-model="form.subject"
				data-testid="task-template-subject"
				class="task-templates__field task-templates__field--wide"
				:label="t('pipelinq', 'Subject')" />
			<NcSelect
				v-model="form.type"
				data-testid="task-template-type"
				class="task-templates__field"
				:inputLabel="t('pipelinq', 'Type')"
				:options="typeOptions"
				:reduce="(option) => option.id"
				label="label" />
			<NcSelect
				v-model="form.priority"
				data-testid="task-template-priority"
				class="task-templates__field"
				:inputLabel="t('pipelinq', 'Priority')"
				:options="priorityOptions"
				:reduce="(option) => option.id"
				label="label" />
			<NcSelect
				v-model="form.assigneeGroupId"
				data-testid="task-template-group"
				class="task-templates__field"
				:inputLabel="t('pipelinq', 'Group')"
				:options="groupOptions"
				:reduce="(option) => option.id"
				label="label" />
			<NcTextField
				v-model="form.description"
				data-testid="task-template-description"
				class="task-templates__field task-templates__field--wide"
				:label="t('pipelinq', 'Description')" />
			<div class="task-templates__buttons">
				<NcButton
					variant="primary"
					data-testid="task-template-submit"
					:disabled="saving || problem !== ''"
					@click="submit">
					{{ editing ? t('pipelinq', 'Save template') : t('pipelinq', 'Add template') }}
				</NcButton>
				<NcButton v-if="editing" :disabled="saving" @click="startAdding">
					{{ t('pipelinq', 'Cancel') }}
				</NcButton>
			</div>
		</form>
		<p v-if="problem && form.name.trim() !== ''" class="task-templates__problem" role="alert">
			{{ problemText(problem) }}
		</p>

		<NcNoteCard v-if="error || message" :type="error ? 'error' : 'success'">
			{{ error || message }}
		</NcNoteCard>

		<div v-if="removing" class="task-templates__confirm" role="alertdialog" :aria-label="t('pipelinq', 'Delete template')">
			<strong>{{ t('pipelinq', 'Delete template') }}</strong>
			<p>{{ t('pipelinq', 'Delete template "{name}"? Agents are no longer offered it when they create a task.', { name: removing.name }) }}</p>
			<div class="task-templates__buttons">
				<NcButton
					variant="error"
					data-testid="task-template-confirm-delete"
					:disabled="saving"
					@click="remove">
					{{ t('pipelinq', 'Delete') }}
				</NcButton>
				<NcButton :disabled="saving" @click="removing = null">
					{{ t('pipelinq', 'Cancel') }}
				</NcButton>
			</div>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	TASK_PRIORITIES,
	TASK_TEMPLATE_SOURCE,
	TASK_TYPES,
	fillsOf,
	formOf,
	taskTemplatesOf,
	templateId,
	templateProblem,
	templateToSave,
	templatesUrl,
} from '../../services/taskTemplateAdmin.js'

/**
 * The task templates an admin keeps (board PqAdmin, Taaksjablonen). Each is an
 * OpenRegister record template of pipelinq's crmTask, saved public; the Tasks
 * page's create dialog offers them.
 *
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export default {
	name: 'TaskTemplateSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	data() {
		return {
			templates: [],
			groups: [],
			form: formOf(null),
			editing: null,
			removing: null,
			loading: true,
			saving: false,
			message: '',
			error: '',
		}
	},

	computed: {
		/**
		 * @return {Array<{id: string, label: string}>} The task types in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		typeOptions() {
			return TASK_TYPES.map((id) => ({ id, label: this.typeLabel(id) }))
		},

		/**
		 * @return {Array<{id: string, label: string}>} The priorities in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		priorityOptions() {
			return TASK_PRIORITIES.map((id) => ({ id, label: this.priorityLabel(id) }))
		},

		/**
		 * @return {Array<{id: string, label: string}>} The Nextcloud groups by display name.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		groupOptions() {
			return this.groups.map((group) => ({ id: group.id, label: group.displayname || group.id }))
		},

		/**
		 * @return {string} The first problem with the form, untranslated ('' when none).
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		problem() {
			return templateProblem(this.form)
		},
	},

	mounted() {
		this.load()
		this.loadGroups()
	},

	methods: {
		/**
		 * Read the task templates.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(templatesUrl(), { params: { ...TASK_TEMPLATE_SOURCE } })
				this.templates = taskTemplatesOf(data)
			} catch (e) {
				this.error = t('pipelinq', 'The task templates could not be read.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read the Nextcloud groups, for the group select and the table. A
		 * failed read leaves the group as its id.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async loadGroups() {
			try {
				const { data } = await axios.get(generateOcsUrl('cloud/groups/details'))
				const groups = data?.ocs?.data?.groups
				this.groups = Array.isArray(groups) ? groups : []
			} catch {
				this.groups = []
			}
		},

		/**
		 * @param {object} template A stored template.
		 * @return {string} Its id.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		idOf(template) {
			return templateId(template)
		},

		/**
		 * @param {string} type A task type.
		 * @return {string} Its label in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		typeLabel(type) {
			const labels = {
				callbackRequest: t('pipelinq', 'Callback request'),
				followUpTask: t('pipelinq', 'Follow-up task'),
				informationRequest: t('pipelinq', 'Information request'),
			}
			return labels[type] ?? type
		},

		/**
		 * @param {string} priority A priority.
		 * @return {string} Its label in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		priorityLabel(priority) {
			const labels = {
				low: t('pipelinq', 'Low'),
				normal: t('pipelinq', 'Normal'),
				high: t('pipelinq', 'High'),
			}
			return labels[priority] ?? priority
		},

		/**
		 * @param {string} id A group id.
		 * @return {string} The group's display name, or its id.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		groupLabel(id) {
			const group = this.groups.find((candidate) => candidate.id === id)
			return group?.displayname || id
		},

		/**
		 * What a template fills in, in words (board column Vult in).
		 *
		 * @param {object} template A stored template.
		 * @return {string}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		fillsText(template) {
			const words = fillsOf(template).map(({ field, value }) => {
				if (field === 'type') {
					return this.typeLabel(value)
				}
				if (field === 'priority') {
					return t('pipelinq', 'priority {priority}', { priority: this.priorityLabel(value) })
				}
				if (field === 'assigneeGroupId') {
					return this.groupLabel(value)
				}
				return t('pipelinq', 'subject "{subject}"', { subject: value })
			})
			return words.length > 0 ? words.join(' · ') : t('pipelinq', 'Only the description')
		},

		/**
		 * @param {string} problem A problem as the checks name it.
		 * @return {string} The problem in the reader's language.
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		problemText(problem) {
			const texts = {
				'Give the template a name of at most 255 characters.': t('pipelinq', 'Give the template a name of at most 255 characters.'),
				'The subject has at most 255 characters.': t('pipelinq', 'The subject has at most 255 characters.'),
				'Choose a task type from the list.': t('pipelinq', 'Choose a task type from the list.'),
				'Choose a priority from the list.': t('pipelinq', 'Choose a priority from the list.'),
				'A template fills in at least one field.': t('pipelinq', 'A template fills in at least one field.'),
			}
			return texts[problem] ?? problem
		},

		/**
		 * Empty the form for a new template and put the cursor in the name.
		 *
		 * @return {void}
		 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		startAdding() {
			this.editing = null
			this.form = formOf(null)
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
			this.editing = templateId(template)
			this.form = formOf(template)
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
				const body = templateToSave(this.form)
				if (this.editing) {
					await axios.put(templatesUrl(this.editing), body)
				} else {
					await axios.post(templatesUrl(), body)
				}
				this.message = t('pipelinq', 'Template "{name}" saved.', { name: body.name })
				this.editing = null
				this.form = formOf(null)
				await this.load()
			} catch (e) {
				this.error = t('pipelinq', 'The task template could not be saved.')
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
				await axios.delete(templatesUrl(templateId(template)))
				this.message = t('pipelinq', 'Template "{name}" deleted.', { name: template.name })
				this.removing = null
				if (this.editing === templateId(template)) {
					this.startAdding()
				}
				await this.load()
			} catch (e) {
				this.error = t('pipelinq', 'The task template could not be deleted.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.task-templates__table {
	width: 100%;
	border-collapse: collapse;
	margin-bottom: 16px;
}

.task-templates__table th,
.task-templates__table td {
	text-align: start;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.task-templates__actions {
	display: flex;
	gap: 4px;
	justify-content: flex-end;
}

.task-templates__form {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-end;
}

.task-templates__field {
	flex: 1 1 180px;
	max-width: 260px;
}

.task-templates__field--wide {
	max-width: 420px;
}

.task-templates__buttons {
	display: flex;
	gap: 8px;
}

.task-templates__problem {
	color: var(--color-error-text);
	margin-top: 4px;
}

.task-templates__empty {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
}

.task-templates__confirm {
	margin-top: 12px;
	padding: 12px;
	border: 1px solid var(--color-error);
	border-radius: var(--border-radius-large);
}
</style>
