<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - PosRecordFormActions is Save and Delete of the POS role and staff forms on
  - the admin page. Delete shows only for an existing record; both lock while
  - a save or delete runs. The form owns what they do (posRecordFormMixin).
  -
  - @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#8.2
  -->
<template>
	<NcButton variant="primary" :disabled="saving || blocked" @click="$emit('save')">
		{{ saving ? t('pipelinq', 'Saving…') : t('pipelinq', 'Save') }}
	</NcButton>
	<NcButton
		v-if="!isNew"
		:disabled="saving"
		variant="error"
		@click="$emit('delete')">
		{{ t('pipelinq', 'Delete') }}
	</NcButton>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'PosRecordFormActions',
	components: {
		NcButton,
	},

	props: {
		/**
		 * True while a save or delete runs.
		 */
		saving: {
			type: Boolean,
			default: false,
		},

		/**
		 * True while the form cannot be saved (a required field is missing).
		 */
		blocked: {
			type: Boolean,
			default: false,
		},

		/**
		 * True for a record that does not exist yet; hides Delete.
		 */
		isNew: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['save', 'delete'],
}
</script>
