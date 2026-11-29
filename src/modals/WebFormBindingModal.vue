<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Link each question of a Nextcloud Forms form to a field of the destination
  - (board PqIntakeFormulier, "Koppeling: per vraag het veld van het
  - verzoek"). One row per question as Forms holds it now; a linked question
  - that is no longer on the form shows as unknown, with a way to take it out.
  - Saving writes the form's mapping; the server checks the binding again.
  - The logic lives in utils/webFormBinding.js.
  -
  - @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
  -->
<template>
	<CnDialog
		width="wizard"
		:name="t('pipelinq', 'Binding: {form} (Nextcloud Forms)', { form: formTitle })"
		size="normal"
		:loading="saving"
		:error="error"
		showClose
		:primaryLabel="t('pipelinq', 'Save binding')"
		:primaryDisabled="!canSave"
		@primary="save"
		@close="$emit('close')"
		@closing="$emit('close')">
		<NcLoadingIcon v-if="loading" />
		<div v-else-if="form && formsAvailable" class="web-form-binding">
			<p class="web-form-binding__intro">
				{{ t('pipelinq', 'A submit only reaches pipelinq when every question below is linked to a field. Pipelinq checks the binding on save against the questions the form has now.') }}
			</p>
			<table class="web-form-binding__table">
				<thead>
					<tr>
						<th>{{ t('pipelinq', 'Question in the form') }}</th>
						<th>{{ t('pipelinq', 'Field of the destination') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in rows"
						:key="row.questionId"
						:class="{ 'web-form-binding__row--unknown': row.unknown }">
						<td>
							<span class="web-form-binding__question">{{ row.text }}</span>
							<span v-if="row.unknown" class="web-form-binding__line">{{ t('pipelinq', 'Unknown question: no longer on the form') }}</span>
							<span v-else-if="row.line" class="web-form-binding__line">{{ row.line }}</span>
						</td>
						<td>
							<NcSelect
								:modelValue="optionFor(row)"
								:options="options"
								:inputLabel="t('pipelinq', 'Field for {question}', { question: row.text })"
								:clearable="false"
								label="label"
								@update:modelValue="pick(row, $event)" />
							<button
								v-if="row.unknown"
								type="button"
								class="web-form-binding__remove"
								@click="remove(row)">
								{{ t('pipelinq', 'Remove this line') }}
							</button>
						</td>
					</tr>
				</tbody>
			</table>
			<p v-if="hasUnknown" class="web-form-binding__warning">
				{{ t('pipelinq', 'A binding to an unknown question is refused: remove the line or put the question back in Nextcloud Forms.') }}
			</p>
		</div>
		<p v-else-if="form" class="web-form-binding__unread">
			{{ t('pipelinq', 'Nextcloud Forms is not installed, so this form\'s questions cannot be read.') }}
		</p>
		<p v-else class="web-form-binding__unread">
			{{ t('pipelinq', 'This form could not be read.') }}
		</p>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import { bindingMapping, bindingRows, loadBindingOptions, propertyOptions, saveBinding } from '../utils/webFormBinding.js'
import { refusalText } from '../utils/webFormPublish.js'

export default {
	name: 'WebFormBindingModal',
	components: { CnDialog, NcLoadingIcon, NcSelect },
	props: {
		/** The webForm whose binding is edited. */
		formId: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],
	data() {
		return {
			loading: true,
			form: null,
			formsAvailable: false,
			rows: [],
			options: [],
			saving: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination */
		formTitle() {
			return String(this.form?.title || '')
		},

		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination */
		hasUnknown() {
			return this.rows.some((row) => row.unknown)
		},

		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination */
		canSave() {
			return this.form !== null && this.formsAvailable && !this.saving
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the form, its questions and its destination's fields.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(generateUrl(`/apps/openregister/api/objects/pipelinq/webForm/${encodeURIComponent(this.formId)}`))
				this.form = data || null
				if (this.form) {
					const offered = await loadBindingOptions(axios, generateUrl, this.form)
					this.formsAvailable = offered.formsAvailable
					this.rows = bindingRows(offered.questions, this.form.mapping)
					this.options = propertyOptions(offered.properties)
				}
			} catch (error) {
				if (this.form) {
					this.error = refusalText(error)
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * The option a row shows: its linked field, or "Not linked".
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
		 * @param {{property: string}} row The row.
		 * @return {{id: string, label: string}} The option.
		 */
		optionFor(row) {
			return this.options.find((option) => option.id === row.property)
				|| { id: row.property, label: row.property }
		},

		/**
		 * Link a row's question to a field.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
		 * @param {{property: string}} row The row.
		 * @param {{id: string}|null} option The picked option.
		 * @return {void}
		 */
		pick(row, option) {
			row.property = String(option?.id ?? '')
		},

		/**
		 * Take an unknown question's line out of the binding.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
		 * @param {{questionId: string}} row The row.
		 * @return {void}
		 */
		remove(row) {
			this.rows = this.rows.filter((other) => other.questionId !== row.questionId)
		},

		/**
		 * Save the binding, then reload the page.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
		 * @return {Promise<void>}
		 */
		async save() {
			if (!this.canSave) {
				return
			}
			this.error = ''
			this.saving = true
			try {
				await saveBinding(axios, generateUrl, this.formId, bindingMapping(this.rows, this.form.mapping))
				showSuccess(t('pipelinq', 'The binding is saved.'))
				this.$emit('close')
				window.location.reload()
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.web-form-binding {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 4px 0 8px;
}

.web-form-binding__intro,
.web-form-binding__unread {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.web-form-binding__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.web-form-binding__table th {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

.web-form-binding__table td {
	padding: 10px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: top;
}

/* A table-row accent is an inset shadow, never a border (it would shift the cells). */
.web-form-binding__row--unknown {
	box-shadow: inset 3px 0 0 0 var(--color-error);
}

.web-form-binding__question {
	display: block;
	font-weight: 600;
}

.web-form-binding__line {
	display: block;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.web-form-binding__row--unknown .web-form-binding__line,
.web-form-binding__warning {
	color: var(--color-error-text, var(--color-error));
}

.web-form-binding__warning {
	margin: 0;
	font-size: 13px;
}

.web-form-binding__remove {
	margin-top: 6px;
	padding: 0;
	border: 0;
	background: none;
	color: var(--color-error-text, var(--color-error));
	font-size: 13px;
	text-decoration: underline;
	cursor: pointer;
}
</style>
