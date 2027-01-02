// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { showError } from '@nextcloud/dialogs'

/**
 * What the create dialogs (client, lead, request) share: the form's
 * validity and the saving flag, submitting the form, saving the new record
 * and opening it.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
 */
export default {
	data() {
		return {
			valid: false,
			saving: false,
		}
	},

	methods: {
		/**
		 * Trigger the form's own validate-then-emit flow; `@save` fires onSave.
		 *
		 * @return {void}
		 */
		submit() {
			this.$refs.form.onSave()
		},

		/**
		 * Save a new record through the host's `objectStore` and say
		 * `created` with its id. On a refusal the store's error, else
		 * `failMessage`, is shown and nothing is emitted. `saving` is set for
		 * the duration.
		 *
		 * @param {string} type The object type, e.g. `lead`.
		 * @param {object} data The record to save.
		 * @param {string} failMessage What to show when the store gives no error.
		 * @return {Promise<object|null>} The saved record, or null when refused.
		 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
		 */
		async saveCreated(type, data, failMessage) {
			this.saving = true
			try {
				const result = await this.objectStore.saveObject(type, data)
				if (!result) {
					const error = this.objectStore.getError(type)
					showError(error?.message || failMessage)
					return null
				}
				this.$emit('created', result.id)
				return result
			} finally {
				this.saving = false
			}
		},

		/**
		 * Navigate to the created record and close.
		 *
		 * A registry modal is mounted by CnAppRoot, which forwards only
		 * `close` — there is no parent to route on the dialog's behalf the way
		 * the old bespoke header-actions component did.
		 *
		 * @param {string} route The detail route name.
		 * @param {string} id The created object's id.
		 * @return {void}
		 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
		 */
		goToDetail(route, id) {
			this.$emit('close')
			if (id && this.$router) {
				this.$router.push({ name: route, params: { id } }).catch(() => {})
			}
		},
	},
}
