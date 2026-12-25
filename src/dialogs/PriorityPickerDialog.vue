<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - PriorityPickerDialog picks the priority of a pipeline card and emits the
  - choice; the parent owns the store write.
  -
  - It lives in its own file because a modal must never be written inline
  - inside its parent (ADR-004); it was extracted out of PipelineCard.vue.
  -->
<template>
	<ListPickerDialog
		:title="t('pipelinq', 'Set priority')"
		:choices="choices"
		@close="$emit('close')"
		@select="$emit('select', $event)" />
</template>

<script>
import ListPickerDialog from './ListPickerDialog.vue'

export default {
	name: 'PriorityPickerDialog',
	components: {
		ListPickerDialog,
	},

	props: {
		/**
		 * Selectable priorities as `{ value, label }` pairs.
		 */
		options: {
			type: Array,
			default: () => [],
		},

		/**
		 * The card's current priority; its button is highlighted.
		 */
		current: {
			type: String,
			default: null,
		},
	},

	emits: ['close', 'select'],

	computed: {
		/**
		 * Part of the capability named by the file's spec.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		choices() {
			return this.options.map((p) => ({
				key: p.value,
				label: p.label,
				value: p.value,
				active: this.current === p.value,
			}))
		},
	},
}
</script>
