<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="option-list-field">
		<!-- A form field that picks one of the tenant's own values by its words
		     (board PqEditTicket: Categorie, Benodigde vaardigheid). Without any
		     value to offer it stays the free-text field it was. -->
		<NcSelect
			v-if="options.length > 0"
			:modelValue="selected"
			:options="options"
			:inputId="inputId"
			:inputLabel="label"
			:ariaLabelCombobox="label"
			:labelOutside="labelOutside"
			label="label"
			:disabled="disabled"
			:clearable="true"
			@update:modelValue="(option) => $emit('update:modelValue', option ? option.value : '')" />
		<NcTextField
			v-else
			:id="inputId"
			:modelValue="modelValue || ''"
			:label="label"
			:aria-label="label"
			:labelOutside="labelOutside"
			:disabled="disabled"
			:error="error !== ''"
			:helperText="error"
			@update:modelValue="(value) => $emit('update:modelValue', value)" />
	</div>
</template>

<script>
import { NcSelect, NcTextField } from '@nextcloud/vue'

/**
 * One value out of a list, shown by its words. The stored value stays the
 * value the list names; a stored value the list does not name is kept as its
 * own option, so saving never drops it.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
	name: 'OptionListField',
	components: { NcSelect, NcTextField },

	props: {
		/** The stored value. */
		modelValue: { type: String, default: '' },
		/** The values to offer: `{value, label}`. */
		choices: { type: Array, default: () => [] },
		/** The field's label. */
		label: { type: String, default: '' },
		/** The form's error for the field, '' when none. */
		error: { type: String, default: '' },
		/** Whether the field is read-only. */
		disabled: { type: Boolean, default: false },
		/** The id of the input, for a label the form draws outside it. */
		inputId: { type: String, default: undefined },
		/** Whether the form draws the label outside (board look); the control then draws none. */
		labelOutside: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The choices, with a stored value the list does not name.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		options() {
			const current = this.modelValue || ''
			if (this.choices.length === 0 || current === '' || this.choices.some((choice) => choice.value === current)) {
				return this.choices
			}
			return [...this.choices, { value: current, label: current }]
		},

		/**
		 * @return {{value: string, label: string}|null} The option of the stored value.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		selected() {
			return this.options.find((option) => option.value === this.modelValue) || null
		},
	},
}
</script>

<style scoped>
/* Lay the control out as the form's own selects are (CnFormDialog's
   select wrapper): full width of its column, no extra offset. */
.option-list-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.option-list-field :deep(.v-select.select) {
	width: 100%;
	margin: 0;
}
</style>
