<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - BookingFormActions is the Save and Cancel pair under a booking form
  - (service, resource). Save stays locked while the form is not valid. The
  - form owns what they do; the test ids are `<testidPrefix>-save` and
  - `<testidPrefix>-cancel`.
  -->
<template>
	<div class="booking-form__actions">
		<NcButton
			variant="primary"
			:disabled="disabled"
			:data-testid="`${testidPrefix}-save`"
			@click="$emit('save')">
			{{ t('pipelinq', 'Save') }}
		</NcButton>
		<NcButton :data-testid="`${testidPrefix}-cancel`" @click="$emit('cancel')">
			{{ t('pipelinq', 'Cancel') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'BookingFormActions',
	components: {
		NcButton,
	},

	props: {
		/**
		 * The form's test id prefix, such as `service-form`.
		 */
		testidPrefix: {
			type: String,
			required: true,
		},

		/**
		 * True while the form cannot be saved (a required field is missing or wrong).
		 */
		disabled: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['save', 'cancel'],
}
</script>

<style scoped>
.booking-form__actions {
	display: flex;
	gap: 12px;
	margin-top: 24px;
}
</style>
