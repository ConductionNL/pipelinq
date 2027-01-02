import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'

/**
 * The requests the settings tag lists (lead sources, request channels)
 * share: the list at `/apps/pipelinq/api/settings/<path>`, and an add,
 * rename or remove of one tag, each of which must answer `success`.
 */

/**
 * @param {string} path The settings list, such as `lead-sources`.
 * @return {string} The list URL.
 */
export function settingsTagsUrl(path) {
	return generateUrl('/apps/pipelinq/api/settings/' + path)
}

/**
 * @return {object} The headers of a settings list request.
 */
function headers() {
	return {
		'Content-Type': 'application/json',
		requesttoken: OC.requestToken,
		'OCS-APIREQUEST': 'true',
	}
}

/**
 * Load a settings list into a store: its `tags`, with `loading` on, and a
 * failure kept in `error` and logged.
 *
 * @param {object} store The store.
 * @param {{url: string, what: string}} list The list URL and what it holds, such as "lead sources".
 * @return {Promise<void>}
 */
export async function loadSettingsTags(store, list) {
	store.loading = true
	store.error = null

	try {
		const response = await fetch(list.url, { headers: headers() })
		if (!response.ok) {
			throw new Error(`Failed to fetch ${list.what} (${response.status})`)
		}
		const data = await response.json()
		store.tags = data.tags || []
	} catch (error) {
		store.error = error.message
		console.error(`Error fetching ${list.what}:`, error)
	} finally {
		store.loading = false
	}
}

/**
 * Send one change to a settings list. A refused request or an answer
 * without `success` throws, with the failure (and the status) as message.
 *
 * @param {string} url The list or tag URL.
 * @param {{method: string, body: (object|undefined), failure: string}} change The method, the body and what a failure says.
 * @return {Promise<object>} The answer.
 */
export async function sendSettingsTagChange(url, change) {
	const init = { method: change.method, headers: headers() }
	if (change.body !== undefined) {
		init.body = JSON.stringify(change.body)
	}
	const response = await fetch(url, init)
	if (!response.ok) {
		throw new Error(`${change.failure} (${response.status})`)
	}
	const data = await response.json()

	if (!data.success) {
		throw new Error(data.message || change.failure)
	}
	return data
}

/**
 * Run a change, keeping the message of a failure in the store's `error`
 * before passing the failure on.
 *
 * @param {object} store The store.
 * @param {() => Promise<(object|undefined)>} change The change.
 * @return {Promise<(object|undefined)>} What the change answers.
 */
export async function keepingError(store, change) {
	try {
		return await change()
	} catch (error) {
		store.error = error.message
		throw error
	}
}

/**
 * Put a renamed tag in place of the old one, when the list has it.
 *
 * @param {object} store The store.
 * @param {{id: string, tag: object}} renamed The id that was renamed, and the tag the server answered.
 * @return {void}
 */
export function replaceTag(store, renamed) {
	const index = store.tags.findIndex((t) => t.id === renamed.id)
	if (index !== -1) {
		store.tags[index] = renamed.tag
	}
}

/**
 * Add a tag to a settings list and to the store's `tags`, keeping a failure in `error`.
 *
 * @param {object} store The store.
 * @param {string} url The list URL.
 * @param {{name: string, noun: string}} added The tag name, and what the list holds in the singular, such as "source".
 * @return {Promise<object>} The tag the server answered.
 */
export function addSettingsTag(store, url, added) {
	return keepingError(store, async () => {
		const data = await sendSettingsTagChange(url, {
			method: 'POST',
			body: { name: added.name },
			failure: `Failed to add ${added.noun}`,
		})
		store.tags.push(data.tag)
		return data.tag
	})
}

/**
 * Remove a tag from a settings list and from the store's `tags`, keeping a failure in `error`.
 *
 * @param {object} store The store.
 * @param {string} url The list URL.
 * @param {{id: string, noun: string}} removed The tag id, and what the list holds in the singular.
 * @return {Promise<void>}
 */
export async function removeSettingsTag(store, url, removed) {
	await keepingError(store, async () => {
		await sendSettingsTagChange(`${url}/${removed.id}`, {
			method: 'DELETE',
			failure: `Failed to remove ${removed.noun}`,
		})
		store.tags = store.tags.filter((t) => t.id !== removed.id)
	})
}

/**
 * Rename a tag of a settings list and in the store's `tags`, keeping a failure in `error`.
 *
 * @param {object} store The store.
 * @param {string} url The list URL.
 * @param {{id: string, name: string, noun: string}} renamed The tag id, its new name, and what the list holds in the singular.
 * @return {Promise<object>} The tag the server answered.
 */
export function renameSettingsTag(store, url, renamed) {
	return keepingError(store, async () => {
		const data = await sendSettingsTagChange(`${url}/${renamed.id}`, {
			method: 'PUT',
			body: { name: renamed.name },
			failure: `Failed to rename ${renamed.noun}`,
		})
		replaceTag(store, { id: renamed.id, tag: data.tag })
		return data.tag
	})
}

/**
 * Define the Pinia store of one settings tag list (lead sources, request channels).
 *
 * @param {{id: string, path: string, what: string, noun: string, names: string, actions: {fetch: string, add: string, remove: string, rename: string}}} list
 *   The store id, the settings list path, what the list holds in the plural and the singular,
 *   the name of the getter that lists the tag names, and the names of the four actions.
 * @return {() => object} The `useXStore` function.
 */
export function defineSettingsTagsStore(list) {
	const url = settingsTagsUrl(list.path)
	const { noun, actions: names } = list

	return defineStore(list.id, {
		state: () => ({
			tags: [],
			loading: false,
			error: null,
		}),
		getters: {
			[list.names]: (state) => state.tags.map((t) => t.name),
		},
		actions: {
			async [names.fetch]() {
				await loadSettingsTags(this, { url, what: list.what })
			},

			async [names.add](name) {
				return addSettingsTag(this, url, { name, noun })
			},

			async [names.remove](id) {
				await removeSettingsTag(this, url, { id, noun })
			},

			async [names.rename](id, name) {
				return renameSettingsTag(this, url, { id, name, noun })
			},
		},
	})
}
