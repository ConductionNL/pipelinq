<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - RequiredNameField is the required Name input of the resource and service
  - forms: the starred label, the 255-character limit and the error under it.
  - The parent owns the value and its validation: every keystroke emits
  - update:modelValue and then validate, so v-model has the new name when the
  - parent validates it.
  -->
<template>
	<NcTextField
		:id="id"
		:label="t('pipelinq', 'Name') + ' *'"
		:modelValue="modelValue"
		:error="!!error"
		:helperText="error"
		:maxlength="255"
		@update:modelValue="onInput" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcTextField } from '@nextcloud/vue'

export default {
	name: 'RequiredNameField',
	components: { NcTextField },

	props: {
		/** The input's id, for the page's own label and test hooks. */
		id: { type: String, required: true },
		/** The name typed so far. */
		modelValue: { type: String, default: '' },
		/** The validation message; empty when the name is valid. */
		error: { type: String, default: '' },
	},

	emits: ['update:modelValue', 'validate'],

	methods: {
		t,

		/**
		 * Hand the typed name up, then ask the parent to validate it.
		 *
		 * @param {string} value The name.
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		onInput(value) {
			this.$emit('update:modelValue', value)
			this.$emit('validate')
		},
	},
}
</script>
