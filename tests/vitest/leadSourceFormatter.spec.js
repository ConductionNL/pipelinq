// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A lead's source reads as a word on the lead page (board PqLead): the data
 * holds the same origins as Dutch and English codes, free text that is no
 * known code shows as typed.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text) => `T:${text}`,
	translatePlural: (_app, one) => one,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))

const { CELL_FORMATTERS, leadSource } =
	await import('../../src/services/cellFormatters.js')

describe('leadSource', () => {
	it('words the Dutch and the English code of one origin the same', () => {
		expect(leadSource('telefoon')).toBe('T:Phone')
		expect(leadSource('phone')).toBe('T:Phone')
		expect(leadSource('doorverwijzing')).toBe('T:Referral')
		expect(leadSource('Doorverwijzing')).toBe('T:Referral')
		expect(leadSource('referral')).toBe('T:Referral')
		expect(leadSource('e-mail')).toBe('T:Email')
		expect(leadSource('email')).toBe('T:Email')
	})

	it('words the other known codes', () => {
		expect(leadSource('webformulier')).toBe('T:Web form')
		expect(leadSource('landing-page')).toBe('T:Landing page')
		expect(leadSource('landing page')).toBe('T:Landing page')
		expect(leadSource('balie')).toBe('T:Front desk')
		expect(leadSource('cold-call')).toBe('T:Cold call')
		expect(leadSource('beurs')).toBe('T:Trade fair or event')
		expect(leadSource('event')).toBe('T:Trade fair or event')
		expect(leadSource('tender')).toBe('T:Public tender')
		expect(leadSource('contract')).toBe('T:Existing contract')
	})

	it('shows other text as typed and empty as empty', () => {
		expect(leadSource('Netwerkborrel bij de KvK')).toBe(
			'Netwerkborrel bij de KvK',
		)
		expect(leadSource('')).toBe('')
		expect(leadSource(null)).toBe('')
		expect(leadSource(undefined)).toBe('')
	})

	it('is registered for the manifest', () => {
		expect(CELL_FORMATTERS.leadSource).toBe(leadSource)
	})
})
