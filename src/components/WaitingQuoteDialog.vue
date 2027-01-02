<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - WaitingQuoteDialog is the dialog the waiting-quote modals (Send for
  - signing, Send reminder) share: the title, the line shown while there is
  - no quote to send, the line naming who the send goes to (or that nobody
  - can be reached), the error line and the button row. The host fills the
  - default slot with the rest of what it says about the quote that waits.
  -->
<template>
	<CnDialog
		:name="title"
		:data-testid="`${testidPrefix}-dialog`"
		@closing="$emit('close')">
		<div class="waiting-quote-dialog">
			<WaitingQuoteNotice
				v-if="loading || !quote"
				:loading="loading"
				:testidPrefix="testidPrefix" />
			<template v-else>
				<template v-if="!sent">
					<p
						v-if="recipientText"
						:data-testid="`${testidPrefix}-recipient`">
						{{ recipientText }}
					</p>
					<p
						v-else-if="noRecipientText"
						class="waiting-quote-dialog__error"
						role="alert"
						:data-testid="`${testidPrefix}-no-recipient`">
						{{ noRecipientText }}
					</p>
				</template>
				<slot />
			</template>
			<p v-if="error" class="waiting-quote-dialog__error" role="alert">
				{{ error }}
			</p>
		</div>
		<template #actions>
			<WaitingQuoteSendActions
				:sent="sent"
				:canSend="canSend"
				:sending="sending"
				:label="title"
				:testid="`${testidPrefix}-send`"
				@close="$emit('close')"
				@send="$emit('send')" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import WaitingQuoteNotice from './WaitingQuoteNotice.vue'
import WaitingQuoteSendActions from './WaitingQuoteSendActions.vue'

export default {
	name: 'WaitingQuoteDialog',
	components: { CnDialog, WaitingQuoteNotice, WaitingQuoteSendActions },

	props: {
		/** The dialog's title, also the send button's label. */
		title: { type: String, required: true },
		/** Prefix of the test ids: `<prefix>-dialog`, `<prefix>-send`, `<prefix>-no-quote`. */
		testidPrefix: { type: String, required: true },
		/** Whether the quote is still being read. */
		loading: { type: Boolean, default: false },
		/** The waiting quote, or null when the lead has none. */
		quote: { type: Object, default: null },
		/** Whether the send went out; Cancel then reads Close. */
		sent: { type: Boolean, default: false },
		/** Whether the send button shows. */
		canSend: { type: Boolean, default: false },
		/** Whether the send is under way. */
		sending: { type: Boolean, default: false },
		/** The line naming who the send goes to, empty when nobody can be reached. */
		recipientText: { type: String, default: '' },
		/** The line shown instead of the recipient line when nobody can be reached. */
		noRecipientText: { type: String, default: '' },
		/** The error line, empty for none. */
		error: { type: String, default: '' },
	},

	emits: ['close', 'send'],
}
</script>

<style>
.waiting-quote-dialog {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-bottom: 8px;
}

.waiting-quote-dialog__error {
	color: var(--color-error-text);
}
</style>
