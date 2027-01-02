<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - DialogSaveActions is Cancel and Save of a form dialog (campaign, journey):
  - Save shows a spinner while it runs and stays disabled while it runs or the
  - form cannot be saved. The dialog owns what both do; this only emits.
  -->
<template>
	<NcButton @click="$emit('cancel')">
		{{ t('pipelinq', 'Cancel') }}
	</NcButton>
	<NcButton
		variant="primary"
		:data-testid="saveTestid || null"
		:disabled="saving || blocked"
		@click="$emit('save')">
		<template v-if="saving" #icon>
			<NcLoadingIcon :size="20" />
		</template>
		{{ t('pipelinq', 'Save') }}
	</NcButton>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'

export default {
	name: 'DialogSaveActions',
	components: {
		NcButton,
		NcLoadingIcon,
	},

	props: {
		/**
		 * True while the save runs: spinner on Save, Save disabled.
		 */
		saving: {
			type: Boolean,
			default: false,
		},

		/**
		 * True while the form cannot be saved (still loading, a required field missing).
		 */
		blocked: {
			type: Boolean,
			default: false,
		},

		/**
		 * data-testid of the Save button.
		 */
		saveTestid: {
			type: String,
			default: '',
		},
	},

	emits: ['cancel', 'save'],
}
</script>
