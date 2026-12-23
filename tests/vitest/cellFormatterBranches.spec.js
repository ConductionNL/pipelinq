/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The branches of the cell formatters that a locale or a rounding decides:
 * the dot an abbreviated month carries, the seconds of a call timer and the
 * capital of a language's name.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getLanguage: () => 'fr',
}))

const { isoDurationClock, languageName, longDateTime, momentInYear, shortDateTime } =
	await import('../../src/services/cellFormatters.js')

describe('abbreviated months', () => {
	it('lose their dot in a short date and time', () => {
		expect(
			shortDateTime('2026-10-07T11:42:00', null, null, { locale: 'fr' }),
		).toBe('7 oct 2026, 11:42')
	})

	it('lose their dot in a moment of the year', () => {
		expect(
			momentInYear('2026-10-07T11:42:00', null, null, {
				locale: 'fr',
				now: new Date(2026, 0, 1),
			}),
		).toBe('7 oct, 11:42')
	})

	it('keep a written-out month as it is', () => {
		expect(
			longDateTime('2026-10-07T11:42:00', null, null, { locale: 'fr' }),
		).toBe('7 octobre 2026, 11:42')
	})
})

describe('isoDurationClock', () => {
	it('rounds the seconds to whole seconds', () => {
		expect(isoDurationClock('PT1M4.6S')).toBe('01:05')
	})
})

describe('languageName', () => {
	it('starts the name with a capital', () => {
		expect(languageName('nl')).toBe('Néerlandais')
	})
})
