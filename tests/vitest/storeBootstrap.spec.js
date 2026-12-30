/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The store bootstrap: every object type is registered against the shared
 * object store by slug, and the settings are loaded once and shared.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-60
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const hoisted = vi.hoisted(() => ({
	objectStore: { registerObjectType: vi.fn() },
	settingsStore: { isInitialized: true, fetchSettings: vi.fn() },
}))

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => hoisted.objectStore,
}))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => hoisted.settingsStore,
}))

describe('registerObjectTypes', () => {
	beforeEach(() => {
		vi.resetModules()
		hoisted.objectStore.registerObjectType.mockClear()
	})

	it('registers every object type by its slug against its group register slug', async () => {
		const { objectTypes, objectTypeGroupsByKey } =
			await import('../../src/config/objectTypes.js')
		const { registerObjectTypes } = await import('../../src/store/store.js')

		registerObjectTypes()

		const groups = objectTypeGroupsByKey()
		const expected = objectTypes().filter(({ group }) => groups[group])
		expect(expected.length).toBeGreaterThan(20)
		expect(hoisted.objectStore.registerObjectType).toHaveBeenCalledTimes(
			expected.length,
		)
		for (const { slug, group } of expected) {
			expect(hoisted.objectStore.registerObjectType).toHaveBeenCalledWith(
				slug,
				slug,
				groups[group].registerSlug,
			)
		}
		expect(hoisted.objectStore.registerObjectType).toHaveBeenCalledWith(
			'exportJob',
			'exportJob',
			'pipelinq',
		)
	})
})

describe('initializeStores', () => {
	beforeEach(() => {
		vi.resetModules()
		hoisted.objectStore.registerObjectType.mockClear()
		hoisted.settingsStore.fetchSettings.mockReset()
		hoisted.settingsStore.isInitialized = true
	})

	it('loads the settings once and hands every caller the same promise', async () => {
		hoisted.settingsStore.fetchSettings.mockResolvedValue()
		const { initializeStores } = await import('../../src/store/store.js')

		const first = initializeStores()
		const second = initializeStores()
		const result = await first

		expect(second).toBe(first)
		expect(hoisted.settingsStore.fetchSettings).toHaveBeenCalledTimes(1)
		expect(result.settingsStore).toBe(hoisted.settingsStore)
		expect(result.objectStore).toBe(hoisted.objectStore)
		expect(hoisted.objectStore.registerObjectType).toHaveBeenCalled()
		expect(initializeStores()).toBe(first)
	})

	it('retries after the settings failed to load without an error', async () => {
		hoisted.settingsStore.fetchSettings.mockResolvedValue()
		hoisted.settingsStore.isInitialized = false
		const { initializeStores } = await import('../../src/store/store.js')

		await initializeStores()
		await initializeStores()

		expect(hoisted.settingsStore.fetchSettings).toHaveBeenCalledTimes(2)
	})

	it('retries after a rejected load and passes the error on', async () => {
		hoisted.settingsStore.fetchSettings
			.mockRejectedValueOnce(new Error('offline'))
			.mockResolvedValue()
		const { initializeStores } = await import('../../src/store/store.js')

		await expect(initializeStores()).rejects.toThrow('offline')
		await expect(initializeStores()).resolves.toBeTruthy()

		expect(hoisted.settingsStore.fetchSettings).toHaveBeenCalledTimes(2)
	})
})
