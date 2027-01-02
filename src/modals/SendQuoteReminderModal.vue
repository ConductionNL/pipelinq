<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - SendQuoteReminderModal reminds the client of the lead's sent quote that
  - waits for them (board zuidwaard/PqLead, "Herinnering sturen"). Opened by
  - the send-reminder header action on LeadDetail; the lead comes from the
  - route. Shows which quote and who the reminder goes to, then the server
  - mails it and logs the outbound contact moment.
  -
  - @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
  -->
<template>
	<WaitingQuoteDialog
		:title="t('pipelinq', 'Send reminder')"
		testidPrefix="reminder"
		:loading="loading"
		:quote="quote"
		:sent="Boolean(result)"
		:canSend="Boolean(quote && recipient && !result)"
		:sending="sending"
		:error="error"
		:recipientText="recipientText"
		:noRecipientText="noRecipientText"
		@close="$emit('close')"
		@send="send">
		<template v-if="result">
			<p role="status" data-testid="reminder-done">
				{{
					t(
						'pipelinq',
						'A reminder about quote {number} was sent to {email}.',
						{ number: result.number, email: result.recipient.email },
					)
				}}
			</p>
			<p
				v-if="!result.contactMomentId"
				class="waiting-quote-dialog__error"
				role="alert">
				{{
					t(
						'pipelinq',
						'The reminder was sent, but it could not be logged as a contact moment.',
					)
				}}
			</p>
		</template>
	</WaitingQuoteDialog>
</template>

<script>
import WaitingQuoteDialog from '../components/WaitingQuoteDialog.vue'
import waitingQuoteSendMixin from '../mixins/waitingQuoteSendMixin.js'
import { sendQuoteReminder } from '../services/quotes.js'

export default {
	name: 'SendQuoteReminderModal',
	components: { WaitingQuoteDialog },
	mixins: [waitingQuoteSendMixin],
	emits: ['close'],

	computed: {
		/** @return {string} Who the reminder goes to, empty without a recipient. */
		recipientText() {
			if (!this.recipient) {
				return ''
			}
			return t(
				'pipelinq',
				'A reminder about quote {number} goes to {name} ({email}).',
				{
					number: this.quoteNumber,
					name: this.recipient.name || this.recipient.email,
					email: this.recipient.email,
				},
			)
		},

		/** @return {string} The line shown when the lead has no recipient. */
		noRecipientText() {
			return t(
				'pipelinq',
				'This lead has no contact or client with an email address. Add one, then send the reminder.',
			)
		},
	},

	methods: {
		/**
		 * Send the reminder; the server mails it and logs the contact moment.
		 *
		 * @param {string} leadId The lead.
		 * @param {string} quoteId The waiting quote.
		 * @return {Promise<object>} What went out.
		 *
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
		 */
		sendRequest(leadId, quoteId) {
			return sendQuoteReminder(leadId, quoteId)
		},

		/**
		 * @param {number|undefined} status The answer's HTTP status (not 409).
		 * @return {string} The line shown when the send failed.
		 *
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
		 */
		sendErrorText(status) {
			if (status === 422) {
				return t(
					'pipelinq',
					'This lead has no contact or client with an email address. Add one, then send the reminder.',
				)
			}
			return t('pipelinq', 'The reminder could not be sent.')
		},
	},
}
</script>
