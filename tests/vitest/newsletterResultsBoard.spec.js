/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The A/B arithmetic behind the newsletter results page (boards
 * PqNewsletterABTest); the page itself is a declared dashboard.
 *
 * @spec openspec/specs/marketing/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	abTemplateIds,
	chiSquarePValue,
	higherVariant,
	variantSplit,
	variantStats,
	wholePercent,
} from '../../src/services/abTest.js'

describe('A/B arithmetic', () => {
	it("reads delivered, clicked, click rate and the subject of the variant's template", () => {
		expect(
			variantStats(
				{ templateId: 't1', totals: { delivered: 200, clicked: 50 } },
				{ t1: 'S' },
			),
		).toEqual({ delivered: 200, clicked: 50, clickRate: 0.25, subject: 'S' })
		expect(variantStats({}).clickRate).toBe(0)
		expect(variantStats({ templateId: 'unknown' }, { t1: 'S' }).subject).toBe('')
	})

	it('collects the template ids of every blast in an A/B pair, once each', () => {
		const blasts = [
			{ id: 'a', templateId: 't1' },
			{ id: 'b', templateId: 't2', abVariantOf: 'a' },
			{ id: 'c', templateId: 't1', abVariantOf: 'a' },
			{ id: 'd', templateId: 't9' },
		]
		expect(abTemplateIds(blasts).sort()).toEqual(['t1', 't2'])
		expect(abTemplateIds([])).toEqual([])
	})

	it('gives a small p-value for clearly different click rates and null for a degenerate table', () => {
		expect(chiSquarePValue(60, 600, 12, 600)).toBeLessThan(0.001)
		expect(chiSquarePValue(30, 500, 31, 500)).toBeGreaterThan(0.5)
		expect(chiSquarePValue(0, 500, 0, 500)).toBeNull()
		expect(chiSquarePValue(1, 0, 1, 10)).toBeNull()
	})

	it('names the variant with the higher click rate', () => {
		expect(higherVariant({ clickRate: 0.15 }, { clickRate: 0.26 })).toBe('b')
		expect(higherVariant({ clickRate: 0.3 }, { clickRate: 0.2 })).toBe('a')
		expect(higherVariant({ clickRate: 0.2 }, { clickRate: 0.2 })).toBeNull()
	})

	it('splits the delivered mail into whole shares that add up to 100', () => {
		expect(variantSplit({ delivered: 203 }, { delivered: 201 })).toEqual({
			a: 50,
			b: 50,
		})
		expect(variantSplit({ delivered: 0 }, { delivered: 0 })).toEqual({
			a: 50,
			b: 50,
		})
		expect(variantSplit({ delivered: 1 }, { delivered: 2 })).toEqual({
			a: 33,
			b: 67,
		})
	})

	it('prints rates as whole percentages, as the board does', () => {
		expect(wholePercent(0.5812)).toBe('58%')
		expect(wholePercent(Number.NaN)).toBe('—')
	})
})
