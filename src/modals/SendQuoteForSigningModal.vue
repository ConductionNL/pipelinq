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
			<p v-if="loading">
				{{ t('pipelinq', 'Loading the quote') }}
			</p>
			<p v-else-if="!quote" data-testid="signing-no-quote">
				{{
					t(
						'pipelinq',
						'This lead has no sent quote that waits for the client.',
					)
				}}
			</p>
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
			<NcButton @click="$emit('close')">
				{{ result ? t('pipelinq', 'Close') : t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="quote && recipient && !result"
				variant="primary"
				:disabled="sending"
				data-testid="signing-send"
				@click="send">
				{{ t('pipelinq', 'Send for signing') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import waitingQuoteSendMixin from '../mixins/waitingQuoteSendMixin.js'
import { sendQuoteForSigning } from '../services/quotes.js'

export default {
	name: 'SendQuoteForSigningModal',
	components: { CnDialog, NcButton },
	mixins: [waitingQuoteSendMixin],
	emits: ['close'],

	methods: {
		/**
		 * Send the quote for signing; the quote then shows the request.
		 *
		 * @param {string} leadId The lead.
		 * @param {string} quoteId The waiting quote.
		 * @return {Promise<object>} What went out.
		 */
		sendRequest(leadId, quoteId) {
			return sendQuoteForSigning(leadId, quoteId)
		},

		/**
		 * @param {number|undefined} status The answer's HTTP status (not 409).
		 * @param {string|undefined} message The server's own message.
		 * @return {string} The line shown when the send failed.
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
