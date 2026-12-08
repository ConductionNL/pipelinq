<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Eigen klantvelden: the fields in a
	     table (Veld, Type, Bijzonderheden, Bewerken/Verwijderen), one form to
	     add or edit, and a confirmation that names what deleting costs. -->
	<CnSettingsSection
		class="client-fields"
		:name="t('pipelinq', 'Custom client fields')"
		:description="t('pipelinq', 'Fields the organisation adds to a client itself.')">
		<template #actions>
			<NcButton variant="secondary" :disabled="saving" @click="startAdding">
				{{ t('pipelinq', 'Add field') }}
			</NcButton>
		</template>

		<table v-if="fields.length > 0" class="client-fields__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'Field') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Type') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Particulars') }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{ t('pipelinq', 'Actions') }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="field in fields" :key="field.key" class="client-fields__row">
					<td><strong>{{ field.label }}</strong></td>
					<td>{{ typeLabel(field.type) }}</td>
					<td>{{ detailsOf(field) }}</td>
					<td>
						<!-- The flex box sits inside the cell: a flex td drops out of
						     the table layout and its border floats mid-row. -->
						<div class="client-fields__actions">
							<NcButton variant="tertiary" :disabled="saving" @click="startEdit(field)">
								{{ t('pipelinq', 'Edit') }}
							</NcButton>
							<NcButton variant="tertiary" :disabled="saving" @click="askRemove(field)">
								{{ t('pipelinq', 'Delete') }}
							</NcButton>
						</div>
					</td>
				</tr>
			</tbody>
		</table>
		<p v-else-if="!loading" class="client-fields__empty">
			{{ t('pipelinq', 'No custom client fields yet.') }}
		</p>

		<form
			class="client-fields__form"
			:aria-label="editing ? t('pipelinq', 'Edit custom field') : t('pipelinq', 'Add custom field')"
			@submit.prevent>
			<NcTextField
				ref="label"
				v-model="form.label"
				data-testid="client-field-label"
				class="client-fields__field"
				:label="t('pipelinq', 'Label')" />
			<NcSelect
				v-model="form.type"
				class="client-fields__field"
				:inputLabel="t('pipelinq', 'Type')"
				:options="typeOptions"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false" />
			<NcTextField
				v-if="form.type === 'text'"
				v-model="form.maxLength"
				data-testid="client-field-max"
				class="client-fields__field"
				inputmode="numeric"
				:label="t('pipelinq', 'Maximum length (optional)')" />
			<NcTextField
				v-if="form.type === 'choice'"
				v-model="form.options"
				data-testid="client-field-options"
				class="client-fields__field client-fields__field--wide"
				:label="t('pipelinq', 'Options, separated by commas')" />
			<div class="client-fields__buttons">
				<NcButton
					variant="primary"
					data-testid="client-field-submit"
					:disabled="saving || problem !== ''"
					@click="submit">
					{{ editing ? t('pipelinq', 'Save field') : t('pipelinq', 'Add field') }}
				</NcButton>
				<NcButton v-if="editing" :disabled="saving" @click="startAdding">
					{{ t('pipelinq', 'Cancel') }}
				</NcButton>
			</div>
		</form>
		<p v-if="problem && form.label.trim() !== ''" class="client-fields__problem" role="alert">
			{{ problemText(problem) }}
		</p>

		<p class="client-fields__note">
			{{ t('pipelinq', 'A custom field goes into the client schema in OpenRegister, and with it onto the form, the detail page, the CSV export and the column mapping when importing.') }}
		</p>

		<NcNoteCard v-if="error || message" :type="error ? 'error' : 'success'">
			{{ error || message }}
		</NcNoteCard>

		<div v-if="removing" class="client-fields__confirm" role="alertdialog" :aria-label="t('pipelinq', 'Delete field')">
			<strong>{{ t('pipelinq', 'Delete field') }}</strong>
			<p>{{ removeQuestion }}</p>
			<div class="client-fields__buttons">
				<NcButton
					variant="error"
					data-testid="client-field-confirm-delete"
					:disabled="saving || removing.count === null"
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
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import { FIELD_TYPES, fieldProblem, fieldsUrl, fieldToSave, formOf } from '../../services/clientCustomFieldAdmin.js'

/**
 * The custom client fields an admin keeps (board PqAdmin, Eigen klantvelden).
 * Each field is a property of the client schema in OpenRegister; the client
 * pages show it from there.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export default {
	name: 'ClientCustomFieldSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	data() {
		return {
			fields: [],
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
		 * @return {Array<{id: string, label: string}>} The types in the reader's language.
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		typeOptions() {
			return FIELD_TYPES.map((type) => ({ id: type.id, label: this.typeLabel(type.id) }))
		},

		/**
		 * @return {string} The first problem with the form, untranslated ('' when none).
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		problem() {
			return fieldProblem(this.form)
		},

		/**
		 * @return {string} The delete question with the number of clients.
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
		 */
		removeQuestion() {
			if (this.removing.count === null) {
				return t('pipelinq', 'Counting the clients with a value in "{label}"…', { label: this.removing.field.label })
			}
			return n(
				'pipelinq',
				'Delete field "{label}"? %n client has a value here; it will be lost.',
				'Delete field "{label}"? %n clients have a value here; it will be lost.',
				this.removing.count,
				{ label: this.removing.field.label },
			)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the fields.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(fieldsUrl())
				this.fields = Array.isArray(data?.fields) ? data.fields : []
			} catch (e) {
				this.error = this.errorOf(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {string} type A type id.
		 * @return {string} Its label in the reader's language.
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		typeLabel(type) {
			const labels = {
				choice: t('pipelinq', 'Choice list'),
				text: t('pipelinq', 'Text'),
				date: t('pipelinq', 'Date'),
				number: t('pipelinq', 'Numeric'),
			}
			return labels[type] ?? type
		},

		/**
		 * A field's details in words, as the board's Bijzonderheden column.
		 *
		 * @param {object} field A stored field.
		 * @return {string}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		detailsOf(field) {
			if (field.type === 'choice') {
				return t('pipelinq', '{options}; can be filtered and sorted in the client list', { options: (field.options ?? []).join(', ') })
			}
			if (field.type === 'date') {
				return t('pipelinq', 'Date picker')
			}
			if (field.type === 'text' && field.maxLength) {
				return n('pipelinq', 'At most %n character; on the form, detail page and CSV export', 'At most %n characters; on the form, detail page and CSV export', field.maxLength)
			}
			return t('pipelinq', 'On the form, detail page and CSV export')
		},

		/**
		 * @param {string} problem A problem as the checks name it.
		 * @return {string} The problem in the reader's language.
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		problemText(problem) {
			const texts = {
				'Give the field a label of at most 80 characters with at least one letter.': t('pipelinq', 'Give the field a label of at most 80 characters with at least one letter.'),
				'Choose a type: text, choice, date or number.': t('pipelinq', 'Choose a type: text, choice, date or number.'),
				'The maximum length is a whole number from 1 to 1000.': t('pipelinq', 'The maximum length is a whole number from 1 to 1000.'),
				'A choice has 2 to 50 options, separated by commas.': t('pipelinq', 'A choice has 2 to 50 options, separated by commas.'),
				'An option has at most 80 characters.': t('pipelinq', 'An option has at most 80 characters.'),
				'Each option may appear only once.': t('pipelinq', 'Each option may appear only once.'),
				'The client schema already has a field with this name.': t('pipelinq', 'The client schema already has a field with this name.'),
				'This field does not exist.': t('pipelinq', 'This field does not exist.'),
				'The client schema is not configured yet.': t('pipelinq', 'The client schema is not configured yet.'),
				'The client schema cannot be found in OpenRegister.': t('pipelinq', 'The client schema cannot be found in OpenRegister.'),
				'The client schema could not be updated.': t('pipelinq', 'The client schema could not be updated.'),
				'OpenRegister is not available.': t('pipelinq', 'OpenRegister is not available.'),
			}
			return texts[problem] ?? problem
		},

		/**
		 * @param {Error} e A failed request.
		 * @return {string} The server's reason in the reader's language, or a general one.
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		errorOf(e) {
			const reason = e?.response?.data?.error
			return reason ? this.problemText(reason) : t('pipelinq', 'The custom client fields could not be saved.')
		},

		/**
		 * Empty the form for a new field and put the cursor in the label.
		 *
		 * @return {void}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		startAdding() {
			this.editing = null
			this.form = formOf(null)
			this.$nextTick(() => this.$refs.label?.focus?.())
		},

		/**
		 * Load a field into the form.
		 *
		 * @param {object} field A stored field.
		 * @return {void}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		startEdit(field) {
			this.editing = field.key
			this.form = formOf(field)
			this.removing = null
			this.$nextTick(() => this.$refs.label?.focus?.())
		},

		/**
		 * Add or save the field in the form.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
		 */
		async submit() {
			if (this.problem !== '' || this.saving) {
				return
			}
			this.saving = true
			this.error = ''
			this.message = ''
			try {
				const body = fieldToSave(this.form)
				if (this.editing) {
					await axios.put(fieldsUrl(this.editing), body)
				} else {
					await axios.post(fieldsUrl(), body)
				}
				this.message = t('pipelinq', 'Field "{label}" saved in the client schema.', { label: body.label })
				this.editing = null
				this.form = formOf(null)
				await this.load()
			} catch (e) {
				this.error = this.errorOf(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Ask before deleting, with the number of clients that lose a value.
		 *
		 * @param {object} field A stored field.
		 * @return {Promise<void>}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
		 */
		async askRemove(field) {
			this.removing = { field, count: null }
			this.error = ''
			try {
				const { data } = await axios.get(fieldsUrl(field.key, 'usage'))
				if (this.removing?.field.key === field.key) {
					this.removing = { field, count: Number(data?.count ?? 0) }
				}
			} catch (e) {
				this.removing = null
				this.error = this.errorOf(e)
			}
		},

		/**
		 * Delete the field the confirmation names.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
		 */
		async remove() {
			const { field } = this.removing
			this.saving = true
			this.error = ''
			try {
				await axios.delete(fieldsUrl(field.key))
				this.message = t('pipelinq', 'Field "{label}" deleted. Its values are being cleared.', { label: field.label })
				this.removing = null
				if (this.editing === field.key) {
					this.startAdding()
				}
				await this.load()
			} catch (e) {
				this.error = this.errorOf(e)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
/* The settings page around it sets white-space: nowrap; without wrapping a
   choice's options push the table past its card and the Edit and Delete
   buttons end up under the next card. */
.client-fields__table {
	width: 100%;
	border-collapse: collapse;
	margin-bottom: 16px;
	white-space: normal;
}

.client-fields__table td {
	overflow-wrap: anywhere;
}

.client-fields__table th,
.client-fields__table td {
	text-align: start;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.client-fields__actions {
	display: flex;
	gap: 4px;
	justify-content: flex-end;
}

.client-fields__form {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-end;
}

.client-fields__field {
	flex: 1 1 180px;
	max-width: 260px;
}

.client-fields__field--wide {
	max-width: 420px;
}

.client-fields__buttons {
	display: flex;
	gap: 8px;
}

.client-fields__problem {
	color: var(--color-error-text);
	margin-top: 4px;
}

.client-fields__note,
.client-fields__empty {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
}

.client-fields__confirm {
	margin-top: 12px;
	padding: 12px;
	border: 1px solid var(--color-error);
	border-radius: var(--border-radius-large);
}
</style>
