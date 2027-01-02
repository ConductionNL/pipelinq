// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the admin list sections share when they save their list into one app
 * setting: busy and error state, the `saved` event and the after-save hook.
 *
 * @spec exclude save plumbing shared by the admin list sections, no behaviour of its own.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const store = { saveSettings: vi.fn(), error: '' }

vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => store,
}))

const { default: settingsListSaveMixin } =
	await import('../../src/mixins/settingsListSaveMixin.js')

/**
 * A stand-in section with the state the mixin expects.
 *
 * @return {object} The host.
 */
function host() {
	return {
		saving: false,
		error: 'an earlier error',
		$emit: vi.fn(),
		persistListSetting: settingsListSaveMixin.methods.persistListSetting,
	}
}

/**
 * What a section hands to `persistListSetting`.
 *
 * @param {Function} onSaved The after-save hook.
 * @return {object} The save.
 */
function save(onSaved) {
	return {
		key: 'types',
		value: '[1]',
		failedText: 'Could not be saved.',
		onSaved,
	}
}

describe('settingsListSaveMixin', () => {
	beforeEach(() => {
		store.saveSettings.mockReset()
		store.error = ''
	})

	it('saves the value, runs the hook, then emits saved', async () => {
		store.saveSettings.mockResolvedValue({ types: '[1]' })
		const section = host()
		const order = []
		section.$emit.mockImplementation(() => order.push('emit'))

		const saved = await section.persistListSetting(
			save(() => order.push('hook')),
		)

		expect(saved).toBe(true)
		expect(store.saveSettings).toHaveBeenCalledWith({ types: '[1]' })
		expect(order).toEqual(['hook', 'emit'])
		expect(section.$emit).toHaveBeenCalledWith('saved', { types: '[1]' })
		expect(section.error).toBe('')
		expect(section.saving).toBe(false)
	})

	it('shows the failure line when the store returns nothing', async () => {
		store.saveSettings.mockResolvedValue(null)
		const section = host()
		const onSaved = vi.fn()

		const saved = await section.persistListSetting(save(onSaved))

		expect(saved).toBe(false)
		expect(section.error).toBe('Could not be saved.')
		expect(onSaved).not.toHaveBeenCalled()
		expect(section.$emit).not.toHaveBeenCalled()
		expect(section.saving).toBe(false)
	})

	it('shows the failure line when the request throws', async () => {
		store.saveSettings.mockRejectedValue(new Error('offline'))
		const section = host()

		const saved = await section.persistListSetting(save(vi.fn()))

		expect(saved).toBe(false)
		expect(section.error).toBe('Could not be saved.')
		expect(section.saving).toBe(false)
	})

	it('is busy while the request is in flight', async () => {
		let release
		store.saveSettings.mockReturnValue(new Promise((r) => (release = r)))
		const section = host()

		const pending = section.persistListSetting(save(vi.fn()))
		expect(section.saving).toBe(true)
		expect(section.error).toBe('')

		release({ types: '[1]' })
		await pending
		expect(section.saving).toBe(false)
	})
})
