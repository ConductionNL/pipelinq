// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
import { describe, expect, it, vi } from 'vitest'

const language = vi.hoisted(() => ({ value: 'nl' }))

vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => language.value,
	translate: (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))

const { relativeMoment } = await import('../../src/utils/relativeMoment.js')

describe('relativeMoment (board PqAdminMarketing "Laatste import: gisteren 06:10")', () => {
	const now = new Date(2026, 11, 7, 9, 0)

	it('reads today and yesterday with the time', () => {
		expect(relativeMoment(new Date(2026, 11, 7, 6, 10).toISOString(), now)).toBe(
			'today 06:10',
		)
		expect(relativeMoment(new Date(2026, 11, 6, 6, 10).toISOString(), now)).toBe(
			'yesterday 06:10',
		)
	})

	it('reads an older moment as a short date with the time', () => {
		expect(relativeMoment(new Date(2026, 9, 3, 6, 10).toISOString(), now)).toBe(
			'3 okt 2026, 06:10',
		)
	})

	it('drops the first full stop of the date, as in German', () => {
		language.value = 'de'
		try {
			expect(
				relativeMoment(new Date(2026, 9, 3, 6, 10).toISOString(), now),
			).toBe('3 Okt. 2026, 06:10')
		} finally {
			language.value = 'nl'
		}
	})

	it('keeps an empty value empty and a non-date as stored', () => {
		expect(relativeMoment('', now)).toBe('')
		expect(relativeMoment('soon', now)).toBe('soon')
	})
})
