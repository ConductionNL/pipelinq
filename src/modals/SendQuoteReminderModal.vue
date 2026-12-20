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
	<CnDialog
		:name="t('pipelinq', 'Send reminder')"
		data-testid="reminder-dialog"
		@closing="$emit('close')">
		<div class="reminder-modal">
			<p v-if="loading">
				{{ t('pipelinq', 'Loading the quote') }}
			</p>
			<p v-else-if="!quote" data-testid="reminder-no-quote">
				{{
					t(
						'pipelinq',
						'This lead has no sent quote that waits for the client.',
					)
				}}
			</p>
			<template v-else-if="!result">
				<p v-if="recipient" data-testid="reminder-recipient">
					{{
						t(
							'pipelinq',
							'A reminder about quote {number} goes to {name} ({email}).',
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
					class="reminder-modal__error"
					role="alert"
					data-testid="reminder-no-recipient">
					{{
						t(
							'pipelinq',
							'This lead has no contact or client with an email address. Add one, then send the reminder.',
						)
					}}
				</p>
			</template>
			<template v-else>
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
					class="reminder-modal__error"
					role="alert">
					{{
						t(
							'pipelinq',
							'The reminder was sent, but it could not be logged as a contact moment.',
						)
					}}
				</p>
			</template>
			<p v-if="error" class="reminder-modal__error" role="alert">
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
				data-testid="reminder-send"
				@click="send">
				{{ t('pipelinq', 'Send reminder') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import waitingQuoteSendMixin from '../mixins/waitingQuoteSendMixin.js'
import { sendQuoteReminder } from '../services/quotes.js'

export default {
	name: 'SendQuoteReminderModal',
	components: { CnDialog, NcButton },
	mixins: [waitingQuoteSendMixin],
	emits: ['close'],

	methods: {
		/**
		 * Send the reminder; the server mails it and logs the contact moment.
		 *
		 * @param {string} leadId The lead.
		 * @param {string} quoteId The waiting quote.
		 * @return {Promise<object>} What went out.
		 */
		sendRequest(leadId, quoteId) {
			return sendQuoteReminder(leadId, quoteId)
		},

		/**
		 * @param {number|undefined} status The answer's HTTP status (not 409).
		 * @return {string} The line shown when the send failed.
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

<style scoped>
.reminder-modal {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-bottom: 8px;
}

.reminder-modal__error {
	color: var(--color-error-text);
}
</style>
