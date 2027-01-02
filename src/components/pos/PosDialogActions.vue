<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - PosDialogActions is the Cancel and submit pair in the footer of a POS
  - dialog (tender type, add tender). Both lock while the save runs; submit
  - also while the dialog cannot be submitted. The dialog owns what they do.
  -->
<template>
	<NcButton :disabled="saving" @click="$emit('cancel')">
		{{ t('pipelinq', 'Cancel') }}
	</NcButton>
	<NcButton
		variant="primary"
		:disabled="saving || blocked"
		@click="$emit('submit')">
		{{ saving ? t('pipelinq', 'Saving…') : submitLabel }}
	</NcButton>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'PosDialogActions',
	components: {
		NcButton,
	},

	props: {
		/**
		 * What the primary button says when no save runs (Save, Add tender).
		 */
		submitLabel: {
			type: String,
			required: true,
		},

		/**
		 * True while the save runs.
		 */
		saving: {
			type: Boolean,
			default: false,
		},

		/**
		 * True while the dialog cannot be submitted (a required field is missing).
		 */
		blocked: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['cancel', 'submit'],
}
</script>
