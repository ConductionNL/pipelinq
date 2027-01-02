<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - FormActions is the Cancel and Save row at the foot of an inline form (request,
  - lead): Save reads Create for a new record and Save for an existing one, and
  - stays disabled while the form cannot be saved. The form owns what both do;
  - this only emits.
  -->
<template>
	<div class="form-actions">
		<NcButton variant="tertiary" @click="$emit('cancel')">
			{{ t('pipelinq', 'Cancel') }}
		</NcButton>
		<NcButton variant="primary" :disabled="blocked" @click="$emit('save')">
			{{ isEdit ? t('pipelinq', 'Save') : t('pipelinq', 'Create') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'FormActions',
	components: {
		NcButton,
	},

	props: {
		/**
		 * True for an existing record: Save reads Save, otherwise Create.
		 */
		isEdit: {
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
	},

	emits: ['cancel', 'save'],
}
</script>

<style scoped>
.form-actions {
	display: flex;
	gap: 8px;
	margin-top: 20px;
}
</style>
