// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Money follows the reporting currency chosen in setup
 * (openspec/changes/review-finish). Expected strings are built with the same
 * Intl call, so the assertions hold on any ICU build.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

let state = {}
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (_app, _key, fallback) => state ?? fallback,
}))

const { currencyOr, reportingCurrency } =
	await import('../../src/services/reportingCurrency.js')
const { objectCurrency } = await import('../../src/services/cellFormatters.js')
const { formatEur, formatEurCompact } =
	await import('../../src/services/commercialFormat.js')
const { formatCurrency, formatMoney } =
	await import('../../src/services/localeUtils.js')

function intl(value, currency, digits) {
	return new Intl.NumberFormat(undefined, {
		style: 'currency',
		currency,
		minimumFractionDigits: digits,
		maximumFractionDigits: digits,
	}).format(value)
}

describe('reportingCurrency', () => {
	beforeEach(() => {
		state = { currency: 'usd' }
	})

	it('reads the setup choice, upper-cased', () => {
		expect(reportingCurrency()).toBe('USD')
	})

	it('falls back to EUR when unset or malformed', () => {
		state = {}
		expect(reportingCurrency()).toBe('EUR')
		state = { currency: 'dollars' }
		expect(reportingCurrency()).toBe('EUR')
	})

	it('prefers an object currency over the reporting one', () => {
		expect(currencyOr('gbp')).toBe('GBP')
		expect(currencyOr('')).toBe('USD')
		expect(currencyOr(null)).toBe('USD')
	})
})

describe('formatters follow the reporting currency', () => {
	beforeEach(() => {
		state = { currency: 'USD' }
	})

	it('formatEur uses the reporting currency, not EUR', () => {
		expect(formatEur(1234)).toBe(intl(1234, 'USD', 0))
		expect(formatEur(1234)).not.toBe(intl(1234, 'EUR', 0))
	})

	it('formatEurCompact uses the reporting currency', () => {
		const expected = new Intl.NumberFormat(undefined, {
			style: 'currency',
			currency: 'USD',
			notation: 'compact',
			maximumFractionDigits: 1,
		}).format(1500000)
		expect(formatEurCompact(1500000)).toBe(expected)
	})

	it('formatCurrency prefixes the reporting currency code', () => {
		expect(formatCurrency(10)).toMatch(/^USD /)
		expect(formatCurrency(10, 'GBP')).toMatch(/^GBP /)
	})

	it('objectCurrency uses the row currency, else the reporting currency', () => {
		expect(objectCurrency(25, { currency: 'GBP' }, null, { decimals: 2 })).toBe(
			intl(25, 'GBP', 2),
		)
		expect(objectCurrency(25, {}, null, {})).toBe(intl(25, 'USD', 2))
		expect(objectCurrency('', {}, null, {})).toBe('')
		expect(objectCurrency('n/a', {}, null, {})).toBe('n/a')
	})
})

describe('price columns in the manifest', () => {
	it('format product and service prices as money, not bare numbers', async () => {
		const { default: manifest } = await import('../../src/manifest.json')
		const { default: bookings } =
			await import('../../src/manifest.d/80-appointment-booking-admin.json')
		const column = (pages, pageRoute, key) =>
			pages
				.find((p) => p.route === pageRoute)
				.config.columns.find((c) => c.key === key)
		expect(column(manifest.pages, '/products', 'unitPrice').formatter).toBe(
			'objectCurrency',
		)
		expect(column(bookings.pages, '/services', 'price').formatter).toBe(
			'objectCurrency',
		)
	})
})

describe('the currency a figure reads in', () => {
	it('writes euros for an EUR-configured instance', () => {
		state = { currency: 'EUR' }
		expect(formatEur(1234)).toBe(intl(1234, 'EUR', 0))
		expect(formatEur(1234)).not.toBe(intl(1234, 'USD', 0))
	})

	it('falls back to euros when unset and never prints the config placeholder', () => {
		for (const unset of [{}, { currency: '@config.currency' }]) {
			state = unset
			expect(formatEur(1234)).toBe(intl(1234, 'EUR', 0))
			expect(formatEur(1234)).not.toContain('@config')
		}
	})

	it('shows a lead without a currency of its own in the chosen currency', () => {
		state = { currency: 'USD' }
		const expected = new Intl.NumberFormat('nl-NL', {
			style: 'currency',
			currency: 'USD',
			maximumFractionDigits: 0,
		}).format(1000)
		expect(formatMoney(1000, undefined)).toBe(expected)
	})
})
