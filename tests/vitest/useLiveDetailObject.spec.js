/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The live subscription a detail page opens: the object type it names, the
 * id it follows (none for "new" or a missing id), and that it waits until
 * the page's own registry key is registered.
 *
 * @spec openspec/specs/realtime-updates-ui/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const subscription = vi.hoisted(() => ({ useObjectSubscription: vi.fn() }))
const objectStore = vi.hoisted(() => ({ store: {} }))

vi.mock('@conduction/nextcloud-vue', () => ({
	useObjectSubscription: (...args) => subscription.useObjectSubscription(...args),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore.store,
}))

const { useLiveDetailObject } =
	await import('../../src/composables/useLiveDetailObject.js')

const RESOURCE = { objectType: 'appointmentResource', registryKey: 'resource' }

/**
 * @param {object} props The page props.
 * @return {Array} The arguments useObjectSubscription got.
 */
function subscribe(props) {
	expect(useLiveDetailObject(props, RESOURCE)).toEqual({})
	return subscription.useObjectSubscription.mock.calls.at(-1)
}

beforeEach(() => {
	subscription.useObjectSubscription.mockReset()
	objectStore.store = { objectTypeRegistry: { resource: { register: 'r' } } }
})

describe('useLiveDetailObject', () => {
	it('follows the shown object once its registry key is registered', () => {
		const [store, type, liveId, options] = subscribe({ id: 'r-1' })
		expect(store).toBe(objectStore.store)
		expect(type).toBe('appointmentResource')
		expect(liveId.value).toBe('r-1')
		expect(options.enabled.value).toBe(true)
	})

	it('follows nothing for a new or missing id', () => {
		for (const id of ['new', null, '']) {
			const [, , liveId, options] = subscribe({ id })
			expect(liveId.value).toBeNull()
			expect(options.enabled.value).toBe(false)
		}
	})

	it('waits for its own registry key, not another one', () => {
		objectStore.store = { objectTypeRegistry: { service: { register: 'r' } } }
		const [, , liveId, options] = subscribe({ id: 'r-1' })
		expect(liveId.value).toBe('r-1')
		expect(options.enabled.value).toBe(false)

		objectStore.store = {}
		expect(subscribe({ id: 'r-1' })[3].enabled.value).toBe(false)
	})
})
