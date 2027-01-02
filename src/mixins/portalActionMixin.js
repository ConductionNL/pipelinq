/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 */

/**
 * The message and error state of a portal page, with the two ways such a page
 * calls the portal API: loading on open, and running a user action.
 */
export default {
	data() {
		return {
			message: '',
			error: '',
		}
	},

	methods: {
		/**
		 * Run a loader and show its failure as the page error.
		 *
		 * @param {() => Promise<void>} loader Async function that fills the page.
		 * @return {Promise<void>}
		 */
		async runPortalLoad(loader) {
			try {
				await loader()
			} catch (e) {
				this.error = e.message
			}
		},

		/**
		 * Clear the message and error, run an action and show its failure.
		 *
		 * @param {() => Promise<void>} action Async function that calls the portal API.
		 * @param {string} failureText Error shown when the failure has no message.
		 * @return {Promise<boolean>} Whether the action succeeded.
		 */
		async runPortalAction(action, failureText) {
			this.message = ''
			this.error = ''
			try {
				await action()
				return true
			} catch (e) {
				this.error = e.message || failureText
				return false
			}
		},
	},
}
