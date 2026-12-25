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
	<CnDialog
		:name="t('pipelinq', 'Send for signing')"
		data-testid="signing-dialog"
		@closing="$emit('close')">
		<div class="signing-modal">
			<WaitingQuoteNotice
				v-if="loading || !quote"
				:loading="loading"
				testidPrefix="signing" />
			<template v-else-if="!result">
				<p v-if="recipient" data-testid="signing-recipient">
					{{
						t(
							'pipelinq',
							'Quote {number} goes to {name} ({email}) to sign. They get a link by email and sign in the portal.',
							{
								number: quoteNumber,
								name: recipient.name || recipient.email,
								email: recipient.email,
							},
						)
					}}
				</p>
				<p
					v-else
					class="signing-modal__error"
					role="alert"
					data-testid="signing-no-recipient">
					{{
						t(
							'pipelinq',
							'This lead has no contact or client with an email address. Add one, then send the quote for signing.',
						)
					}}
				</p>
				<p
					v-if="quote.signingStatus === 'requested'"
					data-testid="signing-already">
					{{
						t(
							'pipelinq',
							'This quote was already sent for signing. Sending it again makes a new signing link.',
						)
					}}
				</p>
			</template>
			<p v-else role="status" data-testid="signing-done">
				{{
					t('pipelinq', 'Quote {number} was sent to {email} to sign.', {
						number: result.number,
						email: result.signer.email,
					})
				}}
			</p>
			<p v-if="error" class="signing-modal__error" role="alert">
				{{ error }}
			</p>
		</div>
		<template #actions>
			<WaitingQuoteSendActions
				:sent="Boolean(result)"
				:canSend="Boolean(quote && recipient && !result)"
				:sending="sending"
				:label="t('pipelinq', 'Send for signing')"
				testid="signing-send"
				@close="$emit('close')"
				@send="send" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import WaitingQuoteNotice from '../components/WaitingQuoteNotice.vue'
import WaitingQuoteSendActions from '../components/WaitingQuoteSendActions.vue'
import waitingQuoteSendMixin from '../mixins/waitingQuoteSendMixin.js'
import { sendQuoteForSigning } from '../services/quotes.js'

export default {
	name: 'SendQuoteForSigningModal',
	components: { CnDialog, WaitingQuoteNotice, WaitingQuoteSendActions },
	mixins: [waitingQuoteSendMixin],
	emits: ['close'],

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

<style scoped>
.signing-modal {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-bottom: 8px;
}

.signing-modal__error {
	color: var(--color-error-text);
}
</style>
