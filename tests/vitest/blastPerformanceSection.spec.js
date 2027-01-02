/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The tabs of the declared Blast performance page: one shared read of
 * GET /api/blasts/performance, the server's A/B verdict drawn as labels, and
 * the sortable overview.
 *
 * @spec openspec/changes/declarative-pages-g3-1-blast-performance/specs/marketing-analytics/spec.md
 */

import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/vue', () => ({ NcButton: {}, NcLoadingIcon: {} }))
vi.mock('@conduction/nextcloud-vue', () => ({ CnStatusBadge: {} }))

import axios from '@nextcloud/axios'
import {
	forgetBlastPerformance,
	readBlastPerformance,
} from '../../src/services/blastPerformanceRead.js'

let section

beforeAll(async () => {
	section = (await import('../../src/views/blasts/BlastPerformanceSection.vue')).default
}, 60000)

afterEach(() => {
	axios.get.mockReset()
	forgetBlastPerformance()
})

/**
 * A section context with its computed values as getters and its methods bound.
 *
 * @param {object} state The state.
 * @return {object} The context.
 */
function bind(state) {
	const ctx = { t: (app, text) => text, ...state }
	for (const [name, fn] of Object.entries(section.computed)) {
		Object.defineProperty(ctx, name, { get: () => fn.call(ctx) })
	}
	for (const [name, fn] of Object.entries(section.methods)) {
		ctx[name] = fn.bind(ctx)
	}
	return ctx
}

describe('the shared read', () => {
	it('asks once for the tabs of one period and asks again for another', async () => {
		axios.get.mockResolvedValue({ data: { overview: [{ id: 'a' }], abTests: [], attribution: { blasts: [] } } })

		const first = await readBlastPerformance(30)
		await readBlastPerformance(30)
		await readBlastPerformance(0)

		expect(first.overview).toEqual([{ id: 'a' }])
		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(axios.get.mock.calls[0]).toEqual(['/apps/pipelinq/api/blasts/performance', { params: { days: 30 } }])
		expect(axios.get.mock.calls[1][1]).toEqual({ params: { days: 0 } })
	})

	it('asks again once the shared answer is older than half a minute', async () => {
		axios.get.mockResolvedValue({ data: {} })
		const now = vi.spyOn(Date, 'now')

		now.mockReturnValue(1000)
		await readBlastPerformance(5)
		now.mockReturnValue(1000 + 29000)
		await readBlastPerformance(5)
		now.mockReturnValue(1000 + 31000)
		await readBlastPerformance(5)
		now.mockRestore()

		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('fills the parts the answer lacks, and forgets a failed read', async () => {
		axios.get.mockRejectedValueOnce(new Error('down'))
		await expect(readBlastPerformance(7)).rejects.toThrow('down')

		axios.get.mockResolvedValueOnce({ data: {} })
		const answer = await readBlastPerformance(7)

		expect(answer).toEqual({
			overview: [],
			abTests: [],
			attribution: { blasts: [], dealCount: 0, attributedValue: 0, currency: 'EUR' },
		})
	})
})

describe('the overview', () => {
	const rows = [
		{ id: '1', name: 'B', sent: 10 },
		{ id: '2', name: 'A', sent: 30 },
		{ id: '3', name: 'C', sent: 20 },
	]

	it('sorts by sent, highest first, and flips the order on a second click', () => {
		const ctx = bind({ data: { overview: rows }, sortKey: 'sent', sortOrder: 'desc' })

		expect(ctx.sortedRows.map((r) => r.id)).toEqual(['2', '3', '1'])
		ctx.onSort('sent')
		expect(ctx.sortOrder).toBe('asc')
		expect(ctx.sortedRows.map((r) => r.id)).toEqual(['1', '3', '2'])
		ctx.onSort('name')
		expect(ctx.sortKey).toBe('name')
		expect(ctx.sortOrder).toBe('desc')
		expect(ctx.ariaSort('name')).toBe('descending')
		expect(ctx.ariaSort('sent')).toBe('none')
	})

	it('labels a status and falls back to the status itself', () => {
		const ctx = bind({ data: { overview: [] } })

		expect(ctx.statusLabel('sent')).toBe('Sent')
		expect(ctx.statusLabel('odd')).toBe('odd')
	})
})

describe('the A/B verdict the server worked out', () => {
	const pair = (over) => ({
		id: 'p',
		variantA: { delivered: 600, clicked: 30, clickRate: 0.05 },
		variantB: { delivered: 600, clicked: 60, clickRate: 0.1 },
		pValue: 0.01,
		higherVariant: 'b',
		significant: true,
		final: true,
		...over,
	})

	it('marks the higher variant only when the verdict is final', () => {
		const ctx = bind({ data: { overview: [] } })

		expect(ctx.variants(pair()).map((v) => v.winner)).toEqual([false, true])
		expect(ctx.variants(pair({ final: false })).map((v) => v.winner)).toEqual([false, false])
	})

	it('says which variant is significantly higher, or that it is not', () => {
		const ctx = bind({ data: { overview: [] } })

		expect(ctx.verdictLabel(pair())).toBe('Variant B significantly higher (p<0.05).')
		expect(ctx.verdictLabel(pair({ higherVariant: 'a' }))).toBe('Variant A significantly higher (p<0.05).')
		expect(ctx.verdictLabel(pair({ significant: false, pValue: 0.4 }))).toBe('Not significant (p>0.05).')
		expect(ctx.verdictLabel(pair({ pValue: null }))).toBe('Results not yet available.')
		expect(ctx.pValueLabel(pair({ pValue: 0.0456 }))).toBe('0.05')
		expect(ctx.pValueLabel(pair({ pValue: null }))).toBe('—')
	})
})

describe('the attribution value', () => {
	it('formats EUR and shows a dash for a missing value', () => {
		const ctx = bind({ data: { overview: [] } })

		expect(ctx.formatEur(1500)).toContain('1.500')
		expect(ctx.formatEur(undefined)).toBe('—')
	})
})
