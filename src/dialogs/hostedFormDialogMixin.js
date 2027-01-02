/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * What the marketing form dialogs a manifest page opens share (campaign,
 * journey, segment, template): the props the host passes, no attribute
 * fallthrough, and a fresh form each time the dialog opens.
 *
 * The host defines `prepareOnOpen()`: read the record, or reset the form.
 */

import { emit } from '@nextcloud/event-bus'

export default {
	inheritAttrs: false,

	props: {
		/** Whether the host page has the dialog open. */
		show: {
			type: Boolean,
			default: false,
		},

		/** The record being edited, or null to create one. */
		item: {
			type: Object,
			default: null,
		},

		/** Closes the dialog. */
		close: {
			type: Function,
			default: () => {},
		},

		/** Re-reads the index page's list; the detail page does not pass it. */
		refresh: {
			type: Function,
			default: null,
		},
	},

	computed: {
		/**
		 * @return {string} The id of the record being edited, empty when creating one.
		 */
		hostedRecordId() {
			const item = this.item || {}
			return String(item.id || item['@self']?.id || item.uuid || '')
		},

		/** @return {boolean} Whether an existing record is being edited. */
		isEditing() {
			return this.hostedRecordId !== ''
		},
	},

	methods: {
		/**
		 * Re-read the page the dialog was opened from: the index page's list
		 * when the host passed `refresh`, else the whole page.
		 */
		refreshHost() {
			if (this.refresh) {
				this.refresh()
			} else {
				emit('cn:page:refresh', {})
			}
		},

		/**
		 * @param {object} error A failed request.
		 * @param {string} fallback The sentence to show when the answer names no error.
		 * @return {string} The error the server answered, or the fallback.
		 */
		requestError(error, fallback) {
			return error?.response?.data?.error || fallback
		},
	},

	watch: {
		show: {
			immediate: true,
			/**
			 * Prepare the form each time the dialog opens.
			 *
			 * @param {boolean} open Whether the dialog is open.
			 */
			handler(open) {
				if (open) {
					this.prepareOnOpen()
				}
			},
		},
	},
}
