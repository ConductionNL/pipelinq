/**
 * @vitest-environment jsdom
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Branches that sit behind the small helpers the services were split into:
 * what a list filter may prefill, which empty figures stay 0 or become null,
 * how a slipped deal's dates are cut, and the number format's one-each rule.
 */

import { describe, expect, it } from 'vitest'
import { createPayload } from '../../src/components/widgets/ContactAwareObjectListWidget.js'
import { summaryTiles } from '../../src/services/campaignReport.js'
import { slippedDealRows } from '../../src/services/forecastSlips.js'
import { formatProblem } from '../../src/services/quoteSettings.js'

describe('createPayload', () => {
	it('prefills an unset field from a scalar filter value, empty string included', () => {
		expect(createPayload({ a: '' }, { a: 'x', b: 'y' })).toEqual({
			a: 'x',
			b: 'y',
		})
	})

	it('leaves a field the user filled, and a filter value that is empty or an object', () => {
		expect(
			createPayload({ a: 'mine' }, { a: 'x', b: 0, c: { id: 1 }, d: '' }),
		).toEqual({ a: 'mine' })
	})
})

describe('summaryTiles', () => {
	it('keeps a cost of 0 and a budget of 0, and gives null only for a missing one', () => {
		expect(summaryTiles({ cost: { totalEur: 0, budgetEur: 0 } })).toMatchObject({
			cost: 0,
			budget: 0,
		})
		expect(summaryTiles({})).toMatchObject({ cost: null, budget: null })
	})
})

describe('slippedDealRows', () => {
	it('cuts the slip and close dates to the day', () => {
		const [row] = slippedDealRows(
			[
				{
					id: 'l1',
					slipped_from: '2026-11-03T10:00:00Z',
					expectedCloseDate: '2026-12-01T00:00:00Z',
					slip_reason: ' later ',
					slipped_at: '2026-11-03T10:00:00Z',
				},
			],
			'Q4-2026',
		)
		expect(row).toMatchObject({
			slippedFrom: '2026-11-03',
			closeDate: '2026-12-01',
			reason: 'later',
		})
	})
})

describe('formatProblem', () => {
	it('refuses a year or a number given twice', () => {
		const refused = 'The number format holds {jaar} and {volgnummer} once each'
		expect(formatProblem('{jaar}-{jaar}-{volgnummer}')).toBe(refused)
		expect(formatProblem('{jaar}-{volgnummer}-{volgnummer}')).toBe(refused)
		expect(formatProblem('{jaar}-{volgnummer}')).toBe('')
	})
})
