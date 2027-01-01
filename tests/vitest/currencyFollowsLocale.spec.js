/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-i18n/spec.md#scenario-currency-values-follow-locale
 *
 * A lead's pipeline value reads in the reader's own locale: the euro sign,
 * the thousands separator and the decimal mark all follow it.
 */

import { describe, expect, it } from 'vitest'
import { objectCurrency } from '../../src/services/cellFormatters.js'

const lead = { currency: 'EUR' }

describe('currency values follow the locale', () => {
	it('writes 12500.50 EUR with a period for thousands and a comma for decimals in Dutch', () => {
		expect(
			objectCurrency(12500.5, lead, null, { locale: 'nl-NL' }).replace(
				/\u00a0/g,
				' ',
			),
		).toBe('€ 12.500,50')
	})

	it('writes the same value with a comma for thousands and a period for decimals in English', () => {
		expect(objectCurrency(12500.5, lead, null, { locale: 'en-US' })).toBe(
			'€12,500.50',
		)
	})

	it('keeps the row currency, so a dollar lead is not shown as euros', () => {
		expect(
			objectCurrency(12500.5, { currency: 'USD' }, null, { locale: 'en-US' }),
		).toBe('$12,500.50')
	})
})
