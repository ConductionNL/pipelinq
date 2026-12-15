/**
 * The settings store takes the page's `settings` initial state on its first
 * read and asks `GET /api/settings` on every later read (DONE-5 speed rule:
 * the shell's mount no longer waits on a settings round trip).
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const state = { settings: null }
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => (key in state ? state[key] : fallback),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => p }))

const fetched = {
	config: { register: 'from-endpoint' },
	openRegisters: true,
	isAdmin: true,
}

beforeEach(() => {
	vi.resetModules()
	setActivePinia(createPinia())
	globalThis.OC = { requestToken: 't' }
	globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => fetched }))
})

describe('settings store page answer', () => {
	it('reads the page answer first, without a request, then asks the endpoint', async () => {
		state.settings = {
			success: true,
			config: { register: 'from-page' },
			openRegisters: true,
			isAdmin: false,
		}
		const { useSettingsStore } =
			await import('../../src/store/modules/settings.js')
		const store = useSettingsStore()

		await store.fetchSettings()
		expect(globalThis.fetch).not.toHaveBeenCalled()
		expect(store.config).toEqual({ register: 'from-page' })
		expect(store.isAdmin).toBe(false)
		expect(store.initialized).toBe(true)

		await store.fetchSettings()
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		expect(store.config).toEqual({ register: 'from-endpoint' })
	})

	it('asks the endpoint when the page carries no answer', async () => {
		state.settings = null
		const { useSettingsStore } =
			await import('../../src/store/modules/settings.js')
		const store = useSettingsStore()

		await store.fetchSettings()
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		expect(store.config).toEqual({ register: 'from-endpoint' })
	})
})
