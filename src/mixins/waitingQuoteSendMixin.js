// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { emit } from '@nextcloud/event-bus'
import { fetchWaitingQuote, rowId } from '../services/quoteAcceptance.js'
import { fetchQuoteRecipient } from '../services/quotes.js'
import leadModalMixin from './leadModalMixin.js'

/**
 * What the modals that send something about the lead's waiting quote share
 * (Send for signing, Send reminder): reading the quote and its recipient,
 * and the send itself with the page refresh.
 *
 * The host defines `sendRequest(leadId, quoteId)`, the request that sends,
 * and `sendErrorText(status, message)`, the line shown when it fails for
 * another reason than a quote that no longer waits (409).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */
export default {
	mixins: [leadModalMixin],

	data() {
		return {
			loading: true,
			quote: null,
			recipient: null,
			sending: false,
			result: null,
			error: '',
		}
	},

	computed: {
		/**
		 * @return {string} The quote's number, or its title without one.
		 */
		quoteNumber() {
			return this.quote?.number || this.quote?.title || ''
		},
	},

	async mounted() {
		try {
			const [quote, recipient] = await Promise.all([
				fetchWaitingQuote(this.resolvedLeadId),
				fetchQuoteRecipient(this.resolvedLeadId),
			])
			this.quote = quote
			this.recipient = recipient
		} catch {
			this.error = t('pipelinq', 'The quote could not be read.')
		} finally {
			this.loading = false
		}
	},

	methods: {
		/**
		 * @param {object|undefined} response The failed request's answer.
		 * @return {string} The line shown: a 409 means the quote no longer waits.
		 */
		failureText(response) {
			if (response?.status === 409) {
				return t(
					'pipelinq',
					'This lead has no sent quote that waits for the client.',
				)
			}
			return this.sendErrorText(response?.status, response?.data?.message)
		},

		/** Send, then refresh the page so the lead shows what was sent. */
		async send() {
			this.sending = true
			this.error = ''
			try {
				this.result = await this.sendRequest(
					this.resolvedLeadId,
					rowId(this.quote),
				)
				emit('cn:page:refresh', {})
			} catch (e) {
				this.error = this.failureText(e?.response)
			} finally {
				this.sending = false
			}
		},
	},
}
