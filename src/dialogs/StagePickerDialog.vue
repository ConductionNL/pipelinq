<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - StagePickerDialog lists the pipeline stages a card can be moved to and
  - emits the picked stage; the parent owns the store write.
  -
  - It lives in its own file because a modal must never be written inline
  - inside its parent (ADR-004); it was extracted out of PipelineCard.vue.
  -->
<template>
	<ListPickerDialog
		:title="t('pipelinq', 'Move to stage')"
		:choices="choices"
		@close="$emit('close')"
		@select="$emit('select', $event)" />
</template>

<script>
import ListPickerDialog from './ListPickerDialog.vue'

export default {
	name: 'StagePickerDialog',
	components: {
		ListPickerDialog,
	},

	props: {
		/**
		 * The stages of the pipeline the card sits on.
		 */
		stages: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['close', 'select'],

	computed: {
		/**
		 * Part of the capability named by the file's spec.
		 *
		 * @spec openspec/specs/pipeline/spec.md
		 */
		choices() {
			return this.stages.map((stage) => ({
				key: stage.name,
				label: stage.name,
				value: stage,
				active: false,
			}))
		},
	},
}
</script>
