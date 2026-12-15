// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mobile timer's optional location (REQ-004): a switch per device in the
 * user settings, the position read once when the timer starts, and the
 * coordinates in the capture's note, never in a schema field.
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import {
	isLocationOn,
	locate,
	noteWithLocation,
	setLocationOn,
} from '../../src/services/timerLocation.js'

vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text) => text,
}))
vi.mock('@nextcloud/vue', () => ({
	NcAppSettingsSection: {
		name: 'NcAppSettingsSection',
		props: ['id', 'name'],
		render() {
			return h('section', this.$slots.default?.())
		},
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'type'],
		emits: ['update:modelValue'],
		render() {
			return h('div', this.$slots.default?.())
		},
	},
}))

const { default: TimerSettingsSection } =
	await import('../../src/components/settings/TimerSettingsSection.vue')

afterEach(() => {
	window.localStorage.clear()
	vi.restoreAllMocks()
})

describe('the timer location', () => {
	it('is off until switched on, per device', () => {
		expect(isLocationOn()).toBe(false)
		expect(setLocationOn(true)).toBe(true)
		expect(isLocationOn()).toBe(true)
		setLocationOn(false)
		expect(isLocationOn()).toBe(false)
	})

	it('reads the position, and none without geolocation or when refused', async () => {
		const granted = {
			getCurrentPosition: (ok) =>
				ok({ coords: { latitude: 52.0907374, longitude: 5.1214201 } }),
		}
		const refused = {
			getCurrentPosition: (ok, fail) => fail(new Error('denied')),
		}
		await expect(locate(granted)).resolves.toEqual({
			latitude: 52.0907374,
			longitude: 5.1214201,
		})
		await expect(locate(refused)).resolves.toBeNull()
		await expect(locate(undefined)).resolves.toBeNull()
	})

	it('puts the coordinates on a line of their own in the note', () => {
		const at = { latitude: 52.0907374, longitude: 5.1214201 }
		expect(noteWithLocation(' Site visit ', at, 'Location')).toBe(
			'Site visit\nLocation: 52.09074, 5.12142',
		)
		expect(noteWithLocation('', at, 'Location')).toBe(
			'Location: 52.09074, 5.12142',
		)
		expect(noteWithLocation('Call', null, 'Location')).toBe('Call')
	})

	it('is switched in the user settings, and says so when the browser keeps nothing', async () => {
		const w = mount(TimerSettingsSection)
		const toggle = w.findComponent({ name: 'NcCheckboxRadioSwitch' })
		expect(toggle.props('modelValue')).toBe(false)
		toggle.vm.$emit('update:modelValue', true)
		await w.vm.$nextTick()
		expect(isLocationOn()).toBe(true)
		expect(toggle.props('modelValue')).toBe(true)
		vi.spyOn(Storage.prototype, 'removeItem').mockImplementation(() => {
			throw new Error('refused')
		})
		toggle.vm.$emit('update:modelValue', false)
		await w.vm.$nextTick()
		expect(w.find('[data-testid="timer-location-not-kept"]').exists()).toBe(true)
	})
})
