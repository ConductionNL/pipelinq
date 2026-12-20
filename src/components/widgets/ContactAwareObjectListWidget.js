/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The library's object-list widget, with a create that provisions the
 * Nextcloud contact first.
 *
 * The `client` and `contact` schemas mark `contactsUid` required: the
 * addressbook card is the identity and the object mirrors it. The library's
 * CnObjectListWidget saves a new row with a plain POST to OpenRegister, so
 * "Add contact person" on a client's Contacts tab came back 400 "The required
 * property (contactsUid) is missing" (round-4 cloud check, item 1). This
 * widget keeps everything the library widget draws and only changes where a
 * create goes: through POST /api/contacts-sync/create, the same path the
 * Clients and Contacts index pages already use. Other schemas fall through
 * to the library's own create.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-a-contact-person-added-on-a-client-page-is-created
 */

import { CnObjectListWidget } from '@conduction/nextcloud-vue'
import { createWithContact } from '../../services/contactSyncApi.js'
import { OBJECT_CREATED_EVENT } from '../../services/pageRefreshOnCreate.js'
import { createPortalAccountActions } from '../../services/portalAccountActions.js'
import {
	gatedRowActions,
	hasPortalAccountGate,
	portalAccountOpen,
} from '../../services/portalAccountGate.js'

/** Schemas whose objects need a provisioned addressbook contact. */
export const CONTACT_BACKED_SCHEMAS = ['client', 'contact']

/**
 * The create payload: the form values, with the list's scalar filter values
 * as defaults. The same merge the library widget does, so a contact person
 * added on a client page arrives linked to that client.
 *
 * @param {object} formData The confirmed form values.
 * @param {object} filter The list's resolved filter.
 * @return {object} The payload.
 * @spec openspec/specs/client-management/spec.md#requirement-a-contact-person-added-on-a-client-page-is-created
 */
export function createPayload(formData, filter) {
	return prefillFromFilter({ ...(formData || {}) }, filter)
}

/**
 * @param {object} payload The form data; filled in place.
 * @param {object} [filter] The list's resolved filter.
 * @return {object} The payload, with each unset field given the filter's scalar value.
 */
function prefillFromFilter(payload, filter) {
	for (const [key, value] of Object.entries(filter || {})) {
		if (isPlainValue(value) && isUnset(payload[key])) {
			payload[key] = value
		}
	}
	return payload
}

/**
 * @param {unknown} value A filter value.
 * @return {boolean} Whether it is a truthy scalar, fit to prefill a field.
 */
function isPlainValue(value) {
	return Boolean(value) && typeof value !== 'object'
}

/**
 * @param {unknown} value A form value.
 * @return {boolean} Whether it is unset: undefined, null or ''.
 */
function isUnset(value) {
	return value === undefined || value === null || value === ''
}

/**
 * The message a failed create shows: the backend's own sentence when it sent
 * one, so the dialog names the cause instead of "Request failed with status
 * code 400".
 *
 * @param {Error} error The thrown error.
 * @return {string} The message.
 * @spec openspec/specs/client-management/spec.md#requirement-a-contact-person-added-on-a-client-page-is-created
 */
export function createErrorMessage(error) {
	const data = error?.response?.data
	return data?.error || data?.message || error?.message || 'error'
}

/**
 * Announce a new object on the window, as the library's own create does.
 *
 * The contact-first create bypasses the library, so without this nothing on
 * the page heard about the new contact: the client's Messages card kept
 * saying no contacts were linked, and the Related card kept saying "No
 * relations yet" (round-5 cloud check, items 2 and 5).
 *
 * @param {string} schema The schema slug.
 * @param {object} created The created object, or the payload when the API returned none.
 * @param {Window} [target] The window to dispatch on (injectable for tests); nothing happens without one.
 * @return {void}
 * @spec openspec/specs/client-management/spec.md#requirement-cards-on-the-client-page-follow-a-contact-added-on-that-page
 */
export function announceCreated(schema, created, target = globalThis.window) {
	if (!target || typeof target.dispatchEvent !== 'function') {
		return
	}
	const object = created || {}
	target.dispatchEvent(
		new CustomEvent(OBJECT_CREATED_EVENT, {
			detail: { ...object, register: 'pipelinq', schema, object },
		}),
	)
}

export default {
	name: 'ContactAwareObjectListWidget',
	extends: CnObjectListWidget,

	data() {
		return {
			// Whether the client's portal is open to this clerk (client-portal-account).
			portalAccountOpen: false,
		}
	},

	computed: {
		/**
		 * The library's row actions, without a `gate: "portal-account"` one
		 * until portaliq answers that the client's portal is open.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
		 */
		mappedRowActions() {
			const content = this.content || {}
			if (!hasPortalAccountGate(content.rowActions)) {
				return CnObjectListWidget.computed.mappedRowActions.call(this)
			}
			const shown = {
				...content,
				rowActions: gatedRowActions(
					content.rowActions,
					this.portalAccountOpen,
				),
			}
			return CnObjectListWidget.computed.mappedRowActions.call(
				Object.create(this, { content: { value: shown } }),
			)
		},
	},

	async mounted() {
		if (!hasPortalAccountGate(this.content?.rowActions)) {
			return
		}
		// Loaded here so a list without the gate (and node tests) never pull them in.
		const [{ default: axios }, { generateUrl }, { translate }] =
			await Promise.all([
				import('@nextcloud/axios'),
				import('@nextcloud/router'),
				import('@nextcloud/l10n'),
			])
		this.portalAccountOpen = await portalAccountOpen(
			{
				get: (url) => axios.get(url),
				generateUrl,
				actions: createPortalAccountActions({
					get: (url, config) => axios.get(url, config),
					post: (url, body) => axios.post(url, body),
					generateUrl,
					translate: (text, vars) => translate('pipelinq', text, vars),
				}),
			},
			String(this.resolvedFilter?.client || ''),
		)
	},

	methods: {
		/**
		 * Persist the create dialog. A client or contact goes through the
		 * contact-first create; anything else keeps the library's create.
		 *
		 * @param {object} formData The confirmed form values.
		 * @return {Promise<void>}
		 * @spec openspec/specs/client-management/spec.md#requirement-a-contact-person-added-on-a-client-page-is-created
		 * @spec openspec/specs/client-management/spec.md#requirement-cards-on-the-client-page-follow-a-contact-added-on-that-page
		 */
		async onCreateConfirm(formData) {
			const schema = this.content?.schema
			if (!CONTACT_BACKED_SCHEMAS.includes(schema)) {
				return CnObjectListWidget.methods.onCreateConfirm.call(
					this,
					formData,
				)
			}
			const payload = createPayload(formData, this.resolvedFilter)
			const dialog = this.$refs.createDialog
			let created
			try {
				created = await createWithContact(schema, payload)
			} catch (e) {
				if (dialog) {
					dialog.setResult({ error: createErrorMessage(e) })
				}
				return
			}
			if (dialog) {
				dialog.setResult({ success: true })
			}
			this.$emit('created', payload)
			announceCreated(schema, created || payload)
			this.fetchRows()
		},
	},
}
