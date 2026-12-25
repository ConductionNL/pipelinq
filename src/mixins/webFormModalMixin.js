/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * webFormModalMixin — what the website form's binding and publish dialogs
 * share: the form they are opened on, reading it on mount (and whatever the
 * dialog reads next, in `readFormDetails(form)`), a refusal as the error line,
 * and closing plus reloading the page after a successful write.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 */

import { readWebForm, refusalText } from '../utils/webFormPublish.js'

export default {
	props: {
		/** The webForm the dialog is opened on. */
		formId: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			form: null,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check */
		formTitle() {
			return String(this.form?.title || '')
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the form, then the dialog's own details of it.
		 *
		 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			this.form = await readWebForm(this.formId)
			try {
				if (this.form) {
					await this.readFormDetails(this.form)
				}
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Run a write with its busy flag up; on success close and reload the
		 * page, on a refusal show it.
		 *
		 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
		 * @param {string} busyKey The data key that is true while it runs.
		 * @param {() => Promise<unknown>} write The write.
		 * @return {Promise<void>}
		 */
		async writeAndReload(busyKey, write) {
			this.error = ''
			this[busyKey] = true
			try {
				await write()
				this.$emit('close')
				window.location.reload()
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this[busyKey] = false
			}
		},
	},
}
