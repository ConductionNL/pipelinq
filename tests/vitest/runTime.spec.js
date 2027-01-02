// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * formatRunTime shows a run time in the user's language and leaves a value
 * that is not a date as it came.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'en' }))

const { formatRunTime } = await import('../../src/utils/runTime.js')

describe('formatRunTime', () => {
	it('formats an ISO time with a date and a time part', () => {
		const shown = formatRunTime('2027-01-02T10:30:00Z')
		expect(shown).toContain('2027')
		expect(shown).toMatch(/\d{1,2}:\d{2}/)
	})

	it('returns a value that is not a date unchanged', () => {
		expect(formatRunTime('last night')).toBe('last night')
	})
})
