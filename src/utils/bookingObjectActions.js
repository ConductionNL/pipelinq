// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the service and resource detail pages both do with their object: load
 * the schema before the edit dialog opens, save the dialog's data and report
 * back to it, and save a new object from the create form.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { showError, showSuccess } from '@nextcloud/dialogs'

/**
 * Fetch the schema of an object type and tell whether the edit dialog can open on it.
 *
 * @param {object} options The lookup.
 * @param {object} options.objectStore The object store.
 * @param {string} options.objectType The object type to fetch the schema of.
 * @param {() => object|null} options.schema Reads the fetched schema.
 * @param {string} options.failure The translated message shown when there is none.
 * @return {Promise<boolean>} Whether the dialog can open.
 */
export async function loadEditSchema({ objectStore, objectType, schema, failure }) {
	await objectStore.fetchSchema(objectType)
	if (!schema()) {
		showError(failure)
		return false
	}

	return true
}

/**
 * Save the edit dialog's data, report the outcome back to the dialog and
 * refresh the object after a save.
 *
 * @param {object} options The save.
 * @param {object} options.objectStore The object store.
 * @param {string} options.objectType The object type.
 * @param {string} options.id The identifier of the edited object.
 * @param {object} options.data The data to save, without the id.
 * @param {object|undefined} options.dialog The edit dialog, when it is mounted.
 * @param {string} options.failure The translated message shown when the store names no error.
 * @return {Promise<void>}
 */
export async function saveEditedObject({ objectStore, objectType, id, data, dialog, failure }) {
	const saved = await objectStore.saveObject(objectType, { ...data, id })
	if (!saved) {
		const error = objectStore.getError?.(objectType)
		dialog?.setResult({ error: error?.message || failure })
		return
	}

	dialog?.setResult({ success: true })
	await objectStore.fetchObject(objectType, id)
}

/**
 * Save a new object from the create form and say how it went.
 *
 * @param {object} options The save.
 * @param {object} options.objectStore The object store.
 * @param {string} options.objectType The object type.
 * @param {object} options.data The form data.
 * @param {string} options.failure The translated message shown when the store names no error.
 * @param {string} options.success The translated message shown after the save.
 * @return {Promise<object|null>} The saved object, or null when it failed.
 */
export async function saveNewObject({ objectStore, objectType, data, failure, success }) {
	const saved = await objectStore.saveObject(objectType, data)
	if (!saved) {
		const error = objectStore.getError?.(objectType)
		showError(error?.message || failure)
		return null
	}

	showSuccess(success)
	return saved
}
