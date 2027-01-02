<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - WaitingQuoteSendActions is the button row of the waiting-quote modals:
  - Cancel (Close once sent) and the send button, shown only while there is
  - something to send and disabled while it goes out.
  -->
<template>
	<NcButton @click="$emit('close')">
		{{ sent ? t('pipelinq', 'Close') : t('pipelinq', 'Cancel') }}
	</NcButton>
	<NcButton
		v-if="canSend"
		variant="primary"
		:disabled="sending"
		:data-testid="testid"
		@click="$emit('send')">
		{{ label }}
	</NcButton>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'WaitingQuoteSendActions',
	components: { NcButton },

	props: {
		/** Whether the send went out; Cancel then reads Close. */
		sent: { type: Boolean, default: false },
		/** Whether the send button shows (a quote and a recipient, not sent yet). */
		canSend: { type: Boolean, default: false },
		/** Whether the send is under way. */
		sending: { type: Boolean, default: false },
		/** The send button's label. */
		label: { type: String, required: true },
		/** The send button's data-testid. */
		testid: { type: String, required: true },
	},

	emits: ['close', 'send'],

	methods: {
		t,
	},
}
</script>
