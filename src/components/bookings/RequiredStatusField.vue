<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - RequiredStatusField is the required Status select of the resource and
  - service forms: the starred label and the select over the form's own
  - status options. The parent owns the value.
  -->
<template>
	<div>
		<label :for="id">{{ t('pipelinq', 'Status') }} *</label>
		<NcSelect
			:modelValue="modelValue"
			:inputId="id"
			:aria-label-combobox="t('pipelinq', 'Status')"
			labelOutside
			:options="options"
			:reduce="(o) => o.value"
			label="label"
			@update:modelValue="$emit('update:modelValue', $event)" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcSelect } from '@nextcloud/vue'

export default {
	name: 'RequiredStatusField',
	components: { NcSelect },

	props: {
		/** The select's id, for the label and the page's test hooks. */
		id: { type: String, required: true },
		/** The chosen status value. */
		modelValue: { type: String, default: '' },
		/** The status options, `{ value, label }` each. */
		options: { type: Array, default: () => [] },
	},

	emits: ['update:modelValue'],

	methods: {
		t,
	},
}
</script>
