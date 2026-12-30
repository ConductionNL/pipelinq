// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * getUserLocale() answers the Dutch default when Nextcloud cannot tell the
 * user's locale, whether OC.getLocale() throws or answers nothing, and it
 * converts a Nextcloud locale to a BCP 47 tag otherwise.
 *
 * @spec openspec/specs/register-i18n-locale-formatting/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ currency: 'eur' }),
}))

const { getUserLocale } = await import('../../src/services/localeUtils.js')

describe('getUserLocale', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('falls back to nl-NL and does not throw when OC.getLocale() throws', () => {
		vi.stubGlobal('OC', {
			getLocale: () => {
				throw new Error('locale unavailable')
			},
		})

		expect(() => getUserLocale()).not.toThrow()
		expect(getUserLocale()).toBe('nl-NL')
	})

	it('falls back to nl-NL when OC is not defined', () => {
		expect(getUserLocale()).toBe('nl-NL')
	})

	it.each([[''], [null], [undefined]])(
		'falls back to nl-NL when OC.getLocale() answers %j',
		(answer) => {
			vi.stubGlobal('OC', { getLocale: () => answer })

			expect(getUserLocale()).toBe('nl-NL')
		},
	)

	it('turns a Nextcloud locale into a BCP 47 tag', () => {
		vi.stubGlobal('OC', { getLocale: () => 'en_GB' })
		expect(getUserLocale()).toBe('en-GB')

		vi.stubGlobal('OC', { getLocale: () => 'nl' })
		expect(getUserLocale()).toBe('nl')
	})
})
