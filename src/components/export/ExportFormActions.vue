<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - ExportFormActions is the action bar of the export destination and export
  - job forms: an optional test button (shown when editing), Save and Cancel.
  - The parent owns what each button does; this component only emits.
  -->
<template>
	<div class="export-form-actions">
		<NcButton
			v-if="testLabel"
			variant="tertiary"
			:disabled="busy"
			@click="$emit('test')">
			{{ testLabel }}
		</NcButton>
		<NcButton
			variant="primary"
			:disabled="busy || missingRequired"
			@click="$emit('save')">
			{{ t('pipelinq', 'Save') }}
		</NcButton>
		<NcButton variant="secondary" @click="$emit('cancel')">
			{{ t('pipelinq', 'Cancel') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'ExportFormActions',
	components: {
		NcButton,
	},

	props: {
		/**
		 * Label of the test button; empty hides it (a new, unsaved object has nothing to test).
		 */
		testLabel: {
			type: String,
			default: '',
		},

		/**
		 * True while a save or test is running; disables Save and the test button.
		 */
		busy: {
			type: Boolean,
			default: false,
		},

		/**
		 * True while the form misses a required field; disables Save.
		 */
		missingRequired: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['test', 'save', 'cancel'],
}
</script>

<style scoped>
.export-form-actions {
	display: contents;
}
</style>
