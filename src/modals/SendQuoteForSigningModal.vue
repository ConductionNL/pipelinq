<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - SendQuoteForSigningModal sends the lead's sent quote that waits for the
  - client to them to sign (capability row portal-sign). Opened by the
  - send-for-signing header action on LeadDetail; the lead comes from the
  - route. Shows which quote and who signs, then filinq mails the signing
  - link and the client signs in the portal.
  -
  - @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
  -->
<template>
	<WaitingQuoteDialog
		:title="t('pipelinq', 'Send for signing')"
		testidPrefix="signing"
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
		<p
			v-if="!result && quote.signingStatus === 'requested'"
			data-testid="signing-already">
			{{
				t(
					'pipelinq',
					'This quote was already sent for signing. Sending it again makes a new signing link.',
				)
			}}
		</p>
		<p v-else-if="result" role="status" data-testid="signing-done">
			{{
				t('pipelinq', 'Quote {number} was sent to {email} to sign.', {
					number: result.number,
					email: result.signer.email,
				})
			}}
		</p>
	</WaitingQuoteDialog>
</template>

<script>
import WaitingQuoteDialog from '../components/WaitingQuoteDialog.vue'
import waitingQuoteSendMixin from '../mixins/waitingQuoteSendMixin.js'
import { sendQuoteForSigning } from '../services/quotes.js'

export default {
	name: 'SendQuoteForSigningModal',
	components: { WaitingQuoteDialog },
	mixins: [waitingQuoteSendMixin],
	emits: ['close'],

	computed: {
		/** @return {string} Who signs, empty without a recipient. */
		recipientText() {
			if (!this.recipient) {
				return ''
			}
			return t(
				'pipelinq',
				'Quote {number} goes to {name} ({email}) to sign. They get a link by email and sign in the portal.',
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
				'This lead has no contact or client with an email address. Add one, then send the quote for signing.',
			)
		},
	},

	methods: {
		/**
		 * Send the quote for signing; the quote then shows the request.
		 *
		 * @param {string} leadId The lead.
		 * @param {string} quoteId The waiting quote.
		 * @return {Promise<object>} What went out.
		 *
		 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
		 */
		sendRequest(leadId, quoteId) {
			return sendQuoteForSigning(leadId, quoteId)
		},

		/**
		 * @param {number|undefined} status The answer's HTTP status (not 409).
		 * @param {string|undefined} message The server's own message.
		 * @return {string} The line shown when the send failed.
		 *
		 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
		 */
		sendErrorText(status, message) {
			if ((status === 422 || status === 503) && message) {
				return message
			}
			return t('pipelinq', 'The quote could not be sent for signing.')
		},
	},
}
</script>
