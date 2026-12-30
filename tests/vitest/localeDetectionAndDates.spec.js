/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The locale detection and date formatting scenarios of the shared locale
 * helpers: a Nextcloud locale becomes a BCP 47 tag, a missing one falls back
 * to Dutch, an empty date reads as an empty string, and Intl options reach
 * the output in the user's language.
 *
 * @spec openspec/specs/register-i18n-locale-formatting/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ currency: 'eur' }),
}))

const { getUserLocale, formatDate } = await import(
	'../../src/services/localeUtils.js'
)

afterEach(() => {
	vi.unstubAllGlobals()
})

/**
 * Stand in for Nextcloud's OC global with one locale.
 *
 * @param {string|null} value What OC.getLocale() answers.
 * @return {void}
 */
function userLocaleIs(value) {
	vi.stubGlobal('OC', { getLocale: () => value })
}

describe('locale detection', () => {
	it('turns the Nextcloud locale nl_NL into the language tag nl-NL', () => {
		userLocaleIs('nl_NL')
		expect(getUserLocale()).toBe('nl-NL')
	})

	it('turns en_GB into en-GB for a non-Dutch user', () => {
		userLocaleIs('en_GB')
		expect(getUserLocale()).toBe('en-GB')
	})

	it('falls back to nl-NL when the locale is empty or null', () => {
		userLocaleIs('')
		expect(getUserLocale()).toBe('nl-NL')
		userLocaleIs(null)
		expect(getUserLocale()).toBe('nl-NL')
	})

	it('falls back to nl-NL when the OC global is not there', () => {
		vi.stubGlobal('OC', undefined)
		expect(getUserLocale()).toBe('nl-NL')
	})
})

describe('date formatting', () => {
	it('reads no date as an empty string and does not throw', () => {
		userLocaleIs('nl_NL')
		expect(formatDate(null)).toBe('')
		expect(formatDate('')).toBe('')
		expect(formatDate(undefined)).toBe('')
	})

	it('applies the Intl options in the user language', () => {
		userLocaleIs('nl_NL')
		expect(formatDate('2026-03-20', { month: 'long', year: 'numeric' })).toBe(
			'maart 2026',
		)
		userLocaleIs('en_GB')
		expect(formatDate('2026-03-20', { month: 'long', year: 'numeric' })).toBe(
			'March 2026',
		)
	})
})
