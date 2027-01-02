/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 */

import { useObjectStore } from '../store/modules/object.js'

/**
 * The ticket a dialog opened from the ticket page belongs to: its id from the
 * route and its object, read once when the dialog opens.
 */
export default {
	data() {
		return {
			ticket: null,
		}
	},

	computed: {
		/**
		 * The ticket the page is on.
		 *
		 * @return {string} The id from the route, or an empty string.
		 */
		ticketId() {
			const id = this.$route?.params?.id
			return typeof id === 'string' ? id : ''
		},
	},

	methods: {
		/**
		 * Read the ticket of the page into `ticket`, then let the dialog read what
		 * hangs off it. A failed read leaves `ticket` empty.
		 *
		 * @param {(store: object) => Promise<void>} [afterRead] Reads more, given the object store.
		 * @return {Promise<void>}
		 */
		async readPageTicket(afterRead) {
			if (!this.ticketId) {
				return
			}
			const store = useObjectStore()
			try {
				this.ticket =
					(await store.fetchObject('ticket', this.ticketId)) || null
				if (afterRead) {
					await afterRead(store)
				}
			} catch {
				this.ticket = null
			}
		},
	},
}
