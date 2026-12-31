/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the booking pages write a moment, an amount and a booking status, what
 * a detail section reads from the host's injected context, and the sandboxed
 * document a mail preview shows.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'

const state = vi.hoisted(() => ({ config: {} }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: () => state.config }))

const { BOOKING_STATUS_LABELS, bookingCurrency, bookingDateTime, bookingPrice } =
	await import('../../src/components/bookings/bookingFormat.js')
const { sectionObjectId, sectionValues } =
	await import('../../src/utils/sectionContext.js')
const { mailPreviewDocument } = await import('../../src/services/mailPreview.js')

const plain = (text) => text.replace(/\s/g, ' ')

describe('bookingDateTime', () => {
	it('writes the moment in Dutch, and a dash without one', () => {
		expect(bookingDateTime('2026-12-27T12:00:00')).toMatch(/^27-12-2026/)
		expect(bookingDateTime('')).toBe('-')
		expect(bookingDateTime(null)).toBe('-')
	})
})

describe('bookingCurrency and bookingPrice', () => {
	it('writes an amount in the given currency in Dutch notation', () => {
		expect(plain(bookingCurrency(1234.5, 'EUR'))).toBe('€ 1.234,50')
		expect(plain(bookingCurrency('12', 'USD'))).toContain('12,00')
		expect(plain(bookingCurrency('12', 'USD'))).toContain('US$')
	})

	it('reads a missing or non-numeric amount as zero and a missing currency as the reporting currency', () => {
		expect(plain(bookingCurrency('abc', 'EUR'))).toBe('€ 0,00')
		expect(plain(bookingCurrency(5))).toBe('€ 5,00')

		state.config = { currency: 'usd' }
		expect(plain(bookingCurrency(5))).toContain('US$')
		expect(plain(bookingCurrency(5, 'not a code'))).toContain('US$')
		state.config = {}
	})

	it('writes the price of a record in its own currency, and zero for none', () => {
		expect(bookingPrice({ price: '25', currency: 'eur' })).toContain('25')
		expect(bookingPrice({ price: '25', currency: 'eur' })).toContain('€')
		expect(bookingPrice(null)).toContain('0')
	})
})

describe('BOOKING_STATUS_LABELS', () => {
	it('names every status a booking moves through', () => {
		expect(Object.keys(BOOKING_STATUS_LABELS)).toEqual([
			'pending-deposit',
			'confirmed',
			'completed',
			'no-show',
			'cancelled-by-customer',
			'cancelled-by-business',
			'rescheduled',
		])
		expect(BOOKING_STATUS_LABELS['no-show']).toBe('No-show')
	})
})

describe('sectionValues and sectionObjectId', () => {
	it('unwraps a ref and passes a plain object through', () => {
		expect(sectionValues(ref({ objectId: 'o-1' }))).toEqual({ objectId: 'o-1' })
		expect(sectionValues({ objectId: 'o-2' })).toEqual({ objectId: 'o-2' })
		expect(sectionValues(null)).toBeNull()
		expect(sectionValues('text')).toBe('text')
	})

	it('answers the object id the host resolved, else an empty string', () => {
		expect(sectionObjectId(ref({ objectId: 'o-1' }))).toBe('o-1')
		expect(sectionObjectId({ objectId: 'o-2' })).toBe('o-2')
		expect(sectionObjectId({})).toBe('')
		expect(sectionObjectId(ref(null))).toBe('')
		expect(sectionObjectId(undefined)).toBe('')
	})
})

describe('mailPreviewDocument', () => {
	it('puts the body on a white page under a policy that loads no script and no remote style', () => {
		const html = mailPreviewDocument('<p>Hello</p>')

		expect(html.startsWith('<!DOCTYPE html>')).toBe(true)
		expect(html).toContain('<body><p>Hello</p></body>')
		expect(html).toContain("default-src 'none'")
		expect(html).not.toMatch(/script-src/)
		expect(html).toContain("style-src 'unsafe-inline'")
		expect(html).toContain('background:#fff')
	})
})
